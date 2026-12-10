<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Enums\RestrictionLevel;
use App\Domain\Billing\Enums\SubscriptionStatus;
use App\Domain\Billing\Models\BillingCapacityChange;
use App\Domain\Billing\Models\BillingRateCard;
use App\Domain\Billing\Models\BusinessSubscription;
use App\Domain\PlatformAccess\Models\Business;
use App\Models\User;
use App\Support\Audit\AuditWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CapacityBillingManager
{
    public function __construct(private readonly CapacityPricingCatalog $catalog, private readonly CapacityStripeGateway $stripe, private readonly EntitlementEvaluator $entitlements, private readonly AuditWriter $audit, private readonly AppSumoRedemption $appsumo) {}

    public function review(Business $business, User $actor, string $market, string $interval, int $locations, int $staff, bool $useCurrentRates = false, ?string $couponCode = null): BillingCapacityChange
    {
        return DB::transaction(function () use ($business, $actor, $market, $interval, $locations, $staff, $useCurrentRates, $couponCode): BillingCapacityChange {
            Business::whereKey($business->id)->lockForUpdate()->firstOrFail();
            $subscription = $business->subscription()->with('price')->lockForUpdate()->firstOrFail();
            $this->assertIdle($subscription);
            abort_unless($this->catalog->marketFor($business) === strtoupper($market), 422, 'Choose the available subscription currency.');
            $retained = $subscription->billing_rate_card_id ? BillingRateCard::findOrFail($subscription->billing_rate_card_id) : null;
            abort_if($retained && $retained->market !== strtoupper($market), 422, 'Changing the billing country requires a separate migration.');
            if ($retained && ($useCurrentRates || $retained->billing_interval !== $interval)) {
                $retained = null;
            }
            $quote = $this->catalog->quote($market, $interval, $locations, $staff, $retained);
            abort_unless($quote['ready'], 503, 'Subscription checkout is temporarily unavailable. Please contact support.');
            $this->assertFits($business, $quote);
            $retired = $this->canReplace($business, $subscription);
            if ($retired) {
                $this->assertNoOutstandingInvoices($subscription);
            }
            $hasProvider = filled($subscription->provider_subscription_id) && ! $retired;
            $kind = $hasProvider ? 'immediate' : 'checkout';
            if ($hasProvider) {
                abort_unless($subscription->status->value === 'active' && $subscription->current_period_ends_at?->isFuture(), 409, 'Resolve the payment or cancellation shown in billing before changing your subscription.');
                abort_unless($subscription->price && $subscription->price->currency === $quote['currency'], 422, 'Currency changes require a separate migration.');
                $current = $subscription->capacity_snapshot;
                $sameRates = $current && $subscription->billing_rate_card_id === $quote['rate_card_id'];
                if ($current && $current['locations'] === $locations && $current['staff'] === $staff && $subscription->billing_interval->value === $interval && $sameRates) {
                    throw ValidationException::withMessages(['staff' => 'Your subscription already includes these locations and staff.']);
                }
                if (($current && ! $sameRates) || $subscription->billing_interval->value !== $interval || ($current && ($locations < $current['locations'] || $staff < $current['staff']))
                    || ($quote['total_minor'] < ($current['total_minor'] ?? $subscription->price->amount_minor))) {
                    $kind = 'renewal';
                }
                abort_if($subscription->invoices()->whereIn('status', ['open', 'uncollectible'])
                    ->whereRaw('COALESCE(amount_remaining_minor, amount_due_minor - amount_paid_minor) > 0')->exists(), 409, 'Pay outstanding invoices before changing the subscription.');
            }
            if (! $hasProvider) {
                $quote = app(SubscriptionPromotions::class)->apply($quote, $couponCode);
            } else {
                abort_if(filled($couponCode), 422, 'Welcome codes apply to a new subscription’s first payment.');
            }
            $at = now()->timestamp;
            $quote['proration_date'] = $at;
            $quote['due_today_minor'] = $kind === 'checkout' ? ($quote['first_payment_minor'] ?? $quote['total_minor']) : 0;
            $quote['tax_minor'] = null;
            if ($retired) {
                $quote['replaces_ended_subscription'] = true;
            }
            if ($hasProvider) {
                $quote = [...$quote, ...$this->stripe->preview($subscription, $quote, $kind, $at)];
            }

            return BillingCapacityChange::create([
                'business_id' => $business->id, 'business_subscription_id' => $subscription->id,
                'actor_user_id' => $actor->id, 'subscription_version' => $subscription->version,
                'kind' => $kind, 'quote' => $quote, 'status' => 'quoted',
                'expires_at' => now()->addMinutes(config('capacity-billing.quote_minutes')),
                'effective_at' => $kind === 'renewal' ? $subscription->current_period_ends_at : now(),
            ]);
        }, 3);
    }

    public function claim(Business $business, User $actor, BillingCapacityChange $change): array
    {
        return DB::transaction(function () use ($business, $actor, $change): array {
            Business::whereKey($business->id)->lockForUpdate()->firstOrFail();
            $subscription = $business->subscription()->lockForUpdate()->firstOrFail();
            $locked = BillingCapacityChange::where('business_id', $business->id)->lockForUpdate()->findOrFail($change->id);
            abort_unless($locked->actor_user_id === $actor->id, 403);
            if (app(CapacityCheckoutRecovery::class)->settleConfirmed($locked)) {
                $locked->refresh();
            }
            if (in_array($locked->status, ['submitted', 'scheduled', 'applied'], true)) {
                return ['change' => $locked, 'dispatch' => false];
            }
            abort_unless($locked->status === 'quoted' && $locked->expires_at->isFuture(), 409, 'This review expired. Review the current total again.');
            abort_unless($locked->subscription_version === $subscription->version, 409, 'Your subscription changed. Review again.');
            $this->assertIdle($subscription);
            $card = BillingRateCard::findOrFail($locked->quote['rate_card_id']);
            abort_unless(config('capacity-billing.enabled') && config('capacity-billing.markets.'.$card->market.'.approved'), 503, 'New billing changes are temporarily unavailable.');
            abort_unless($this->catalog->marketFor($business->fresh()) === $locked->quote['market'], 409, 'Subscription pricing changed. Review billing again.');
            if ($locked->quote['replaces_ended_subscription'] ?? false) {
                abort_unless($locked->kind === 'checkout' && $this->canReplace($business, $subscription), 409, 'Review your current plan before starting checkout.');
                $this->assertNoOutstandingInvoices($subscription);
                $this->retirePriorBinding($business, $subscription, $actor);
            } elseif (filled($subscription->provider_subscription_id)) {
                abort_unless($subscription->status->value === 'active' && $subscription->current_period_ends_at?->isFuture(), 409, 'Resolve the payment shown in billing before changing your subscription.');
                abort_if($subscription->invoices()->whereIn('status', ['open', 'uncollectible'])
                    ->whereRaw('COALESCE(amount_remaining_minor, amount_due_minor - amount_paid_minor) > 0')->exists(), 409, 'Pay outstanding invoices before changing the subscription.');
            }
            if ($locked->kind === 'checkout' && array_key_exists('promotions', $locked->quote)) {
                app(SubscriptionPromotions::class)->assertUnchanged($locked->quote);
            }
            $this->assertFits($business, $locked->quote);
            $locked->update(['status' => 'submitted', 'submitted_at' => now()]);
            $this->audit->write('subscription.capacity.requested', $business, $actor, $locked,
                'Owner confirmed the displayed locations and bookable staff.',
                before: $subscription->capacity_snapshot ?? ['legacy_plan' => $subscription->billing_plan_id],
                after: $locked->quote);

            return ['change' => $locked->fresh(), 'dispatch' => true];
        }, 3);
    }

    public function assertFits(Business $business, array $quote): void
    {
        foreach (['locations' => 'locations.max', 'staff' => 'staff.max'] as $field => $key) {
            if ($this->entitlements->usage($business, $key) > $quote[$field]) {
                throw ValidationException::withMessages([$field => 'Deactivate surplus '.($field === 'staff' ? 'bookable staff' : 'locations').' before reducing purchased capacity. Existing records are retained.']);
            }
        }
    }

    public function canReplace(Business $business, BusinessSubscription $subscription): bool
    {
        return $subscription->status === SubscriptionStatus::Terminated && $subscription->provider === 'stripe'
            && filled($subscription->provider_customer_id) && filled($subscription->provider_subscription_id)
            && $subscription->provider_state_at !== null && $this->appsumo->issuedFor($business) !== null;
    }

    private function assertNoOutstandingInvoices(BusinessSubscription $subscription): void
    {
        abort_if($subscription->invoices()->whereIn('status', ['open', 'uncollectible'])
            ->whereRaw('COALESCE(amount_remaining_minor, amount_due_minor - amount_paid_minor) > 0')->exists(), 409, 'Pay outstanding invoices before starting a new subscription.');
    }

    private function retirePriorBinding(Business $business, BusinessSubscription $subscription, User $actor): void
    {
        DB::table('retired_stripe_subscriptions')->insert([
            'provider_subscription_id' => $subscription->provider_subscription_id,
            'provider_customer_id' => $subscription->provider_customer_id,
            'business_subscription_id' => $subscription->id,
            'terms' => json_encode($subscription->only(['billing_plan_id', 'billing_plan_price_id', 'billing_rate_card_id', 'capacity_snapshot', 'current_period_started_at', 'current_period_ends_at', 'ended_at', 'provider_state_at']), JSON_THROW_ON_ERROR),
            'retired_at' => now(),
        ]);
        $this->audit->write('subscription.ended_binding_retained', $business, $actor, $subscription,
            'The owner confirmed a new checkout after their previous subscription ended.');
        $subscription->update([
            'provider_subscription_id' => null,
            'billing_plan_price_id' => null,
            'billing_rate_card_id' => null,
            'billing_interval' => null,
            'capacity_snapshot' => null,
            'status' => SubscriptionStatus::Restricted,
            'restriction_level' => RestrictionLevel::ReadOnly,
            'current_period_started_at' => null,
            'current_period_ends_at' => null,
            'grace_ends_at' => null,
            'cancel_at' => null,
            'canceled_at' => null,
            'ended_at' => null,
            'scheduled_billing_plan_price_id' => null,
            'scheduled_change_at' => null,
            'scheduled_provider_state_at' => null,
            'version' => $subscription->version + 1,
        ]);
    }

    private function assertIdle(BusinessSubscription $subscription): void
    {
        foreach (BillingCapacityChange::where('business_subscription_id', $subscription->id)->where('kind', 'checkout')->where('status', 'submitted')->get() as $change) {
            app(CapacityCheckoutRecovery::class)->settleConfirmed($change);
        }
        abort_if(BillingCapacityChange::where('business_subscription_id', $subscription->id)->whereIn('status', ['submitted', 'scheduled'])->exists()
            || $subscription->checkoutAttempts()->whereIn('status', ['pending', 'processing'])->where('expires_at', '>', now())->exists()
            || ($subscription->status !== SubscriptionStatus::Terminated && $subscription->scheduled_billing_plan_price_id), 409, 'A billing request is already pending. Refresh its status before making another change.');
    }
}
