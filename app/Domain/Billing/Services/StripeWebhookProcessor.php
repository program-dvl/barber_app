<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Models\BillingCapacityChange;
use App\Domain\Billing\Models\BillingCheckoutAttempt;
use App\Domain\Billing\Models\BillingInvoice;
use App\Domain\Billing\Models\BillingPayment;
use App\Domain\Billing\Models\BillingPlanPrice;
use App\Domain\Billing\Models\BillingProviderEvent;
use App\Domain\Billing\Models\BusinessSubscription;
use App\Domain\PlatformAccess\Models\Business;
use App\Support\Audit\AuditWriter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

class StripeWebhookProcessor
{
    public function __construct(private readonly SubscriptionLifecycleManager $lifecycle) {}

    /**
     * Project a Checkout snapshot retrieved directly through authenticated Stripe API access.
     * Signed webhooks remain the primary event stream; this closes redirect/delivery gaps safely.
     *
     * @param  array<string, mixed>  $object
     */
    public function synchronizeCheckoutSnapshot(array $object, Carbon $observedAt): bool
    {
        return $this->checkoutCompleted($object, $observedAt);
    }

    /** Project expiry only from an authenticated provider snapshot. */
    public function synchronizeCheckoutExpirationSnapshot(array $object): bool
    {
        return ($object['status'] ?? null) === 'expired'
            && $this->checkoutFailed($object, 'checkout.session.expired');
    }

    /** @param array<string, mixed> $object */
    public function synchronizeSubscriptionSnapshot(array $object, Carbon $observedAt): bool
    {
        return DB::transaction(fn () => $this->subscriptionUpdated($object, $observedAt->copy()->startOfSecond(), snapshot: true), 3);
    }

    /** @param array<string, mixed> $object */
    public function synchronizeInvoiceSnapshot(array $object, string $eventType, Carbon $observedAt): bool
    {
        return $this->invoiceUpdated($object, $eventType, $observedAt);
    }

    /** @param array<string, mixed> $payload */
    public function receiveVerified(array $payload): BillingProviderEvent
    {
        $providerEventId = (string) ($payload['id'] ?? '');
        abort_if($providerEventId === '', 400, 'Provider event ID is required.');
        $encoded = json_encode($payload, JSON_THROW_ON_ERROR);

        $event = BillingProviderEvent::query()->firstOrCreate(
            ['provider' => 'stripe', 'provider_event_id' => $providerEventId],
            [
                'provider' => 'stripe',
                'event_type' => (string) ($payload['type'] ?? 'unknown'),
                'status' => 'pending',
                'signature_verified' => true,
                'provider_created_at' => Carbon::createFromTimestampUTC((int) ($payload['created'] ?? now()->timestamp)),
                'payload_hash' => hash('sha256', $encoded),
                'payload' => $payload,
            ]
        );

        if ($event->provider !== 'stripe' || ! hash_equals($event->payload_hash, hash('sha256', $encoded))) {
            abort(409, 'Provider event ID was reused with different content.');
        }

        if (in_array($event->status, ['processed', 'ignored'], true)) {
            return $event;
        }

        try {
            DB::transaction(function () use ($event): void {
                $locked = BillingProviderEvent::query()->lockForUpdate()->findOrFail($event->getKey());
                if (in_array($locked->status, ['processed', 'ignored'], true)) {
                    return;
                }
                $locked->increment('attempts');
                $handled = $this->dispatch($locked->payload, $locked->provider_created_at);
                $object = (array) data_get($locked->payload, 'data.object', []);
                $businessId = ($this->findSubscription($object) ?? $this->findRetiredSubscription($object))?->business_id;
                $locked->update(['business_id' => $businessId ?? $locked->business_id, 'status' => $handled ? 'processed' : 'ignored', 'processed_at' => now(), 'last_error' => null]);
            });
        } catch (Throwable $exception) {
            BillingProviderEvent::query()->whereKey($event->getKey())->update([
                'status' => 'failed',
                'attempts' => DB::raw('attempts + 1'),
                'last_error' => str($exception->getMessage())->limit(4000),
            ]);
            throw $exception;
        }

        return $event->fresh();
    }

    /** @param array<string, mixed> $payload */
    private function dispatch(array $payload, Carbon $occurredAt): bool
    {
        $type = (string) ($payload['type'] ?? '');
        $object = $payload['data']['object'] ?? [];
        $application = $this->metadata($object, 'application');
        if ($application !== null && $application !== 'clipperdesk') {
            return false;
        }

        return match ($type) {
            'checkout.session.completed', 'checkout.session.async_payment_succeeded' => $this->checkoutCompleted($object, $occurredAt),
            'checkout.session.expired', 'checkout.session.async_payment_failed' => $this->checkoutFailed($object, $type),
            'subscription_schedule.updated', 'subscription_schedule.released', 'subscription_schedule.canceled', 'subscription_schedule.completed' => $this->scheduleUpdated($object, $occurredAt),
            'customer.subscription.created', 'customer.subscription.updated' => $this->subscriptionUpdated($object, $occurredAt),
            'customer.subscription.pending_update_expired' => $this->pendingUpdateExpired($object, $occurredAt),
            'customer.subscription.deleted' => $this->subscriptionDeleted($object, $occurredAt),
            'invoice.created', 'invoice.finalized', 'invoice.updated', 'invoice.paid', 'invoice.payment_succeeded', 'invoice.payment_failed' => $this->invoiceUpdated($object, $type, $occurredAt),
            default => false,
        };
    }

    /** A provider schedule never grants access before its phase begins. */
    public function synchronizeScheduleSnapshot(array $object, Carbon $occurredAt): bool
    {
        return $this->scheduleUpdated($object, $occurredAt->copy()->startOfSecond(), snapshot: true);
    }

    private function scheduleUpdated(array $object, Carbon $occurredAt, bool $snapshot = false): bool
    {
        $subscription = $this->findSubscription($object);
        if (! $subscription) {
            return false;
        }

        return DB::transaction(function () use ($subscription, $object, $occurredAt, $snapshot): bool {
            $locked = BusinessSubscription::query()->lockForUpdate()->findOrFail($subscription->id);
            // Current authenticated reads may observe an update within the same
            // timestamp second. Event replays retain the stricter tie guard.
            if ($locked->scheduled_provider_state_at && ($snapshot
                ? $occurredAt->lt($locked->scheduled_provider_state_at)
                : $occurredAt->lte($locked->scheduled_provider_state_at))) {
                return true;
            }
            $future = collect($object['phases'] ?? [])->filter(fn ($phase) => ($phase['start_date'] ?? 0) > now()->timestamp)->sortBy('start_date')->first();
            $priceId = data_get($future, 'items.0.price');
            $priceId = is_array($priceId) ? ($priceId['id'] ?? null) : $priceId;
            $price = $priceId ? BillingPlanPrice::query()->where('provider', 'stripe')->where('provider_price_id', $priceId)->first() : null;
            $scheduled = in_array($object['status'] ?? '', ['active', 'not_started'], true) && $price;
            $locked->update([
                'scheduled_billing_plan_price_id' => $scheduled ? $price->id : null,
                'scheduled_change_at' => $scheduled ? Carbon::createFromTimestampUTC((int) $future['start_date']) : null,
                'scheduled_provider_state_at' => $occurredAt,
            ]);
            app(CapacitySubscriptionProjector::class)->schedule($locked, $object, $occurredAt);

            return true;
        }, 3);
    }

    /** @param array<string, mixed> $object */
    private function checkoutCompleted(array $object, Carbon $occurredAt): bool
    {
        if (data_get($object, 'metadata.sms_purchase_id')) {
            return app(SmsCreditWallet::class)->confirmPurchase($object);
        }
        if (($object['mode'] ?? null) !== 'subscription') {
            return false;
        }
        $subscription = $this->findSubscription($object, allowUnboundCheckout: true);
        if (! $subscription) {
            return false;
        }
        Business::whereKey($subscription->business_id)->lockForUpdate()->firstOrFail();
        $subscription = BusinessSubscription::query()->lockForUpdate()->findOrFail($subscription->id);
        if ($this->findSubscription($object, allowUnboundCheckout: true)?->id !== $subscription->id) {
            return false;
        }
        $attempt = $this->checkoutAttempt($object);
        if (! $attempt
            || $attempt->business_id !== $subscription->business_id
            || (string) $attempt->billing_plan_price_id !== (string) $this->metadata($object, 'plan_price_id')
            || ($object['client_reference_id'] ?? null) !== $subscription->business->public_id) {
            return false;
        }
        if (! in_array($attempt->status, ['pending', 'processing', 'confirmed'], true)) {
            $attempt->update([
                'last_checked_at' => now(),
                'last_error' => 'completed_after_checkout_was_closed',
            ]);

            return false;
        }
        if (($attempt->capacity_quote['discount_minor'] ?? 0) > 0) {
            $quote = $attempt->capacity_quote;
            $tax = data_get($object, 'total_details.amount_tax');
            if (strtoupper($object['currency'] ?? '') !== $quote['currency']
                || ($object['amount_subtotal'] ?? null) !== $quote['total_minor']
                || data_get($object, 'total_details.amount_discount') !== $quote['discount_minor']
                || ! is_int($tax) || $tax < 0
                || ($object['amount_total'] ?? null) !== $quote['first_payment_minor'] + $tax) {
                return false;
            }
        }
        $providerSubscriptionId = $object['subscription'] ?? $subscription->provider_subscription_id;
        $subscription->update([
            'provider_customer_id' => $object['customer'] ?? $subscription->provider_customer_id,
            'provider_subscription_id' => $providerSubscriptionId,
        ]);
        $alreadyActivated = filled($providerSubscriptionId)
            && $subscription->provider_subscription_id === $providerSubscriptionId
            && in_array($subscription->status->value, ['active', 'cancel_scheduled'], true);
        $attempt->update([
            'provider_subscription_id' => $providerSubscriptionId,
            'status' => $attempt->status === 'confirmed' || $alreadyActivated ? 'confirmed' : 'processing',
            'confirmed_at' => $attempt->status === 'confirmed' || $alreadyActivated
                ? ($attempt->confirmed_at ?? now())
                : null,
            'last_checked_at' => now(),
            'last_error' => null,
        ]);

        return true;
    }

    /** @param array<string, mixed> $object */
    private function checkoutFailed(array $object, string $eventType): bool
    {
        if (data_get($object, 'metadata.sms_purchase_id')) {
            return app(SmsCreditWallet::class)->confirmPurchase($object);
        }
        $attempt = $this->checkoutAttempt($object);
        if (! $attempt) {
            return false;
        }

        if (! in_array($attempt->status, ['pending', 'processing'], true)) {
            return true;
        }
        if ($eventType === 'checkout.session.async_payment_failed') {
            // A delayed-method failure can leave an existing invoice payable.
            // Verify that invoice/subscription before offering a fresh purchase.
            $subscription = $this->findSubscription($object, allowUnboundCheckout: true);
            if (! $subscription || $subscription->business_id !== $attempt->business_id
                || ($object['client_reference_id'] ?? null) !== $subscription->business->public_id
                || (string) $this->metadata($object, 'plan_price_id') !== (string) $attempt->billing_plan_price_id) {
                return false;
            }
            $attempt->update(['status' => 'processing', 'last_error' => 'async_payment_failed', 'provider_checkout_url' => null,
                'provider_subscription_id' => $object['subscription'] ?? $attempt->provider_subscription_id, 'last_checked_at' => now()]);

            return true;
        }
        if ($attempt->capacity_quote) {
            $changes = BillingCapacityChange::where('business_subscription_id', $attempt->business_subscription_id)
                ->where('kind', 'checkout')->where('status', 'submitted');
            if ($id = $attempt->capacity_quote['capacity_change_id'] ?? null) {
                $changes->where('public_id', $id);
            } else {
                $changes->where('quote->fingerprint', $attempt->capacity_quote['fingerprint'])
                    ->where('quote->locations', $attempt->capacity_quote['locations'])
                    ->where('quote->staff', $attempt->capacity_quote['staff'])
                    ->where('submitted_at', '<=', $attempt->created_at);
            }
            $changes->update(['status' => 'expired']);
        }
        $attempt->update([
            'status' => $eventType === 'checkout.session.expired' ? 'expired' : 'failed',
            'expires_at' => now(),
            'last_checked_at' => now(),
            'last_error' => $eventType === 'checkout.session.expired' ? 'checkout_expired' : 'payment_failed',
        ]);

        return true;
    }

    /** @param array<string, mixed> $object */
    private function subscriptionUpdated(array $object, Carbon $occurredAt, bool $snapshot = false): bool
    {
        $subscription = $this->findSubscription($object);
        if (! $subscription) {
            return false;
        }
        // Activation and purchased capacity must commit under the same lock.
        // Laravel's stored provider timestamps have whole-second precision.
        Business::whereKey($subscription->business_id)->lockForUpdate()->firstOrFail();
        $subscription = BusinessSubscription::whereKey($subscription->id)->lockForUpdate()->firstOrFail();
        if (($subscription->provider_subscription_id && $subscription->provider_subscription_id !== ($object['id'] ?? null))
            || ($subscription->provider_customer_id && $subscription->provider_customer_id !== ($object['customer'] ?? null))) {
            return false;
        }
        // Stripe cannot reopen a canceled subscription ID. Later reads or
        // reordered pre-cancellation snapshots must not restore its access.
        if ($subscription->status->value === 'terminated') {
            return true;
        }
        $status = (string) ($object['status'] ?? '');
        if ($status === 'past_due') {
            $attempt = in_array($subscription->status->value, ['past_due', 'grace'], true) ? 2 : 1;
            $this->lifecycle->renewalFailed($subscription, $attempt, $occurredAt);

            return true;
        }
        if (in_array($status, ['unpaid', 'paused'], true)) {
            $this->lifecycle->providerRestricted($subscription, $occurredAt, $status);

            return true;
        }
        if ($status === 'incomplete_expired' && $this->releaseExpiredInitialCheckout($subscription, $object, $occurredAt)) {
            return true;
        }
        if (in_array($status, ['incomplete', 'incomplete_expired'], true)) {
            BillingCheckoutAttempt::query()
                ->where('business_subscription_id', $subscription->getKey())
                ->where('provider', 'stripe')
                ->where('provider_subscription_id', $object['id'] ?? null)
                ->whereIn('status', ['pending', 'processing'])
                ->update([
                    'status' => $status === 'incomplete_expired' ? 'failed' : 'processing',
                    'last_checked_at' => now(),
                    'last_error' => $status === 'incomplete_expired' ? 'incomplete_expired' : null,
                ]);

            return true;
        }
        if ($status === 'canceled') {
            $this->lifecycle->terminate($subscription, $occurredAt);
            if ($subscription->fresh()->status->value === 'terminated') {
                BillingCapacityChange::where('business_subscription_id', $subscription->id)
                    ->whereIn('status', ['submitted', 'scheduled'])->where('submitted_at', '<=', $occurredAt)
                    ->update(['status' => 'cancelled', 'last_checked_at' => now()]);
            }

            return true;
        }
        if (! in_array($status, ['active', 'trialing'], true)) {
            return true;
        }

        $items = data_get($object, 'items.data', []);
        $capacity = app(CapacitySubscriptionProjector::class)->resolve($items);
        if (count($items) > 1 && ! $capacity) {
            return false;
        }
        $providerPriceId = $capacity ? $capacity['price']->provider_price_id : data_get($object, 'items.data.0.price.id');
        $price = BillingPlanPrice::query()->where('provider', 'stripe')->where('provider_price_id', $providerPriceId)->first();
        if (! $price || ($price->plan->code === 'capacity' && ! $capacity)) {
            return false;
        }
        $baseItem = $capacity ? collect($items)->first(fn ($item) => data_get($item, 'price.id') === $providerPriceId) : ($items[0] ?? []);
        $object['items']['data'] = [$baseItem, ...array_values(array_filter($items, fn ($item) => $item !== $baseItem))];
        $periodStart = Carbon::createFromTimestampUTC((int) data_get($object, 'items.data.0.current_period_start', $object['current_period_start'] ?? $occurredAt->timestamp));
        $periodEnd = Carbon::createFromTimestampUTC((int) data_get($object, 'items.data.0.current_period_end', $object['current_period_end'] ?? $occurredAt->copy()->addMonth()->timestamp));
        $cancelAtTimestamp = ($object['cancel_at_period_end'] ?? false)
            ? ($object['cancel_at'] ?? $periodEnd->timestamp)
            : ($object['cancel_at'] ?? null);
        $cancelAt = $cancelAtTimestamp ? Carbon::createFromTimestampUTC((int) $cancelAtTimestamp) : null;
        $previousVersion = $subscription->version;
        $updated = $this->lifecycle->activate(
            $subscription, $price, $periodStart, $periodEnd, $occurredAt,
            $object['customer'] ?? null, $object['id'] ?? null,
            null, null, $cancelAt, allowSameTimestamp: $snapshot,
        );
        if ($updated->version === $previousVersion) {
            return true;
        }
        if ($capacity) {
            app(CapacitySubscriptionProjector::class)->apply($updated, $capacity['quote'], $occurredAt);
        }
        if (filled($object['id'] ?? null)) {
            $attempt = $this->checkoutAttempt($object);
            if ($attempt
                && $attempt->business_subscription_id === $updated->getKey()
                && $attempt->billing_plan_price_id === $price->getKey()
                && in_array($attempt->status, ['pending', 'processing', 'confirmed'], true)) {
                $attempt->update([
                    'provider_subscription_id' => $object['id'],
                    'status' => 'confirmed',
                    'confirmed_at' => $attempt->confirmed_at ?? now(),
                    'last_checked_at' => now(),
                    'last_error' => null,
                ]);
            }

            BillingCheckoutAttempt::query()
                ->where('business_subscription_id', $updated->getKey())
                ->where('provider', 'stripe')
                ->where('provider_subscription_id', $object['id'])
                ->whereIn('status', ['pending', 'processing'])
                ->update(['status' => 'confirmed', 'confirmed_at' => now(), 'last_checked_at' => now(), 'last_error' => null]);
        }

        return true;
    }

    /** Only Stripe's terminal unpaid state permits a fresh first subscription. */
    private function releaseExpiredInitialCheckout(BusinessSubscription $subscription, array $object, Carbon $occurredAt): bool
    {
        return DB::transaction(function () use ($subscription, $object, $occurredAt): bool {
            Business::whereKey($subscription->business_id)->lockForUpdate()->firstOrFail();
            $locked = BusinessSubscription::whereKey($subscription->id)->lockForUpdate()->firstOrFail();
            $providerId = $object['id'] ?? null;
            $hasRetiredBinding = DB::table('retired_stripe_subscriptions')->where('business_subscription_id', $locked->id)->exists();
            if (! $providerId || ($locked->provider_subscription_id && $locked->provider_subscription_id !== $providerId)
                || ! in_array($locked->status->value, ['trialing', 'restricted'], true)
                || $locked->billing_plan_price_id || $locked->capacity_snapshot
                || ($locked->provider_state_at && $occurredAt->lt($locked->provider_state_at))
                || (! $hasRetiredBinding && $locked->invoices()->where('status', 'paid')->exists())
                || $locked->checkoutAttempts()->where('status', 'confirmed')
                    ->when($hasRetiredBinding, fn ($attempts) => $attempts->where('provider_subscription_id', $providerId))->exists()) {
                return false;
            }
            $metadataAttempt = $this->checkoutAttempt($object);
            $attempts = $locked->checkoutAttempts()->where('provider', 'stripe')->whereIn('status', ['pending', 'processing'])
                ->where(function ($query) use ($providerId, $metadataAttempt, $locked) {
                    $query->where('provider_subscription_id', $providerId);
                    if ($metadataAttempt && $metadataAttempt->business_subscription_id === $locked->id) {
                        $query->orWhere(fn ($row) => $row->whereKey($metadataAttempt->id)->whereNull('provider_subscription_id'));
                    }
                })->lockForUpdate()->get();
            if ($attempts->isEmpty()) {
                return false;
            }
            foreach ($attempts as $attempt) {
                $attempt->update(['provider_subscription_id' => $providerId, 'status' => 'failed', 'provider_checkout_url' => null,
                    'last_error' => 'incomplete_expired', 'last_checked_at' => now(), 'expires_at' => now()]);
                $changes = BillingCapacityChange::where('business_subscription_id', $locked->id)->where('kind', 'checkout')->where('status', 'submitted');
                if ($reference = $attempt->capacity_quote['capacity_change_id'] ?? null) {
                    $changes->where('public_id', $reference);
                } else {
                    $changes->where('quote->fingerprint', $attempt->capacity_quote['fingerprint'] ?? '__unmatched__')
                        ->where('quote->locations', $attempt->capacity_quote['locations'] ?? 0)->where('quote->staff', $attempt->capacity_quote['staff'] ?? 0)
                        ->where('submitted_at', '<=', $attempt->created_at);
                }
                $changes->update(['status' => 'expired', 'last_checked_at' => now()]);
            }
            $locked->update(['provider_subscription_id' => null, 'provider_state_at' => $occurredAt, 'version' => $locked->version + 1]);
            app(AuditWriter::class)->write('subscription.checkout.unpaid_expired', $locked->business, target: $locked,
                reason: 'Stripe confirmed the unpaid first subscription expired; retained checkout and invoice history and released only its provider subscription binding.',
                after: ['checkout_attempts' => $attempts->pluck('public_id')->all()], source: 'provider');

            return true;
        }, 3);
    }

    /** @param array<string, mixed> $object */
    private function subscriptionDeleted(array $object, Carbon $occurredAt): bool
    {
        $subscription = $this->findSubscription($object);
        if ($subscription) {
            Business::whereKey($subscription->business_id)->lockForUpdate()->firstOrFail();
            $subscription = BusinessSubscription::query()->lockForUpdate()->findOrFail($subscription->id);
            if ($subscription->provider_subscription_id !== ($object['id'] ?? null)) {
                return false;
            }
            $this->lifecycle->terminate($subscription, $occurredAt);
            if ($subscription->fresh()->status->value === 'terminated') {
                BillingCapacityChange::where('business_subscription_id', $subscription->id)
                    ->whereIn('status', ['submitted', 'scheduled'])->where('submitted_at', '<=', $occurredAt)
                    ->update(['status' => 'cancelled', 'last_checked_at' => now()]);
            }
        }

        return (bool) $subscription;
    }

    /** @param array<string, mixed> $object */
    private function pendingUpdateExpired(array $object, Carbon $occurredAt): bool
    {
        $subscription = $this->findSubscription($object);
        if (! $subscription) {
            return false;
        }

        $this->lifecycle->expirePendingProviderPlanChanges($subscription, $occurredAt);
        if (! $subscription->fresh()->provider_state_at || $occurredAt->gte($subscription->fresh()->provider_state_at)) {
            BillingCapacityChange::where('business_subscription_id', $subscription->id)
                ->where('kind', 'immediate')->where('status', 'submitted')->where('submitted_at', '<=', $occurredAt)
                ->update(['status' => 'expired', 'last_checked_at' => now()]);
        }

        return true;
    }

    /** @param array<string, mixed> $object */
    private function invoiceUpdated(array $object, string $eventType, Carbon $occurredAt): bool
    {
        return DB::transaction(fn () => $this->projectInvoice($object, $eventType, $occurredAt), 3);
    }

    private function projectInvoice(array $object, string $eventType, Carbon $occurredAt): bool
    {
        $retired = $this->findRetiredSubscription($object);
        $subscription = $retired ?? $this->findSubscription($object);
        if (! $subscription || empty($object['id'])) {
            return false;
        }
        // Serialize competing invoice deliveries on the owning subscription.
        $subscription = BusinessSubscription::query()->whereKey($subscription->id)->lockForUpdate()->firstOrFail();
        $providerId = $object['subscription'] ?? data_get($object, 'parent.subscription_details.subscription');
        if (filled($subscription->provider_subscription_id) && $providerId && $subscription->provider_subscription_id !== $providerId && ! $retired) {
            $retired = $this->findRetiredSubscription($object);
            if (! $retired || $retired->id !== $subscription->id) {
                return false;
            }
        } elseif ($providerId && ! $subscription->provider_subscription_id && ! $retired) {
            $retired = $this->findRetiredSubscription($object);
        }
        $existing = BillingInvoice::query()->where('provider_invoice_id', $object['id'])->first();
        if ($existing && ($existing->business_id !== $subscription->business_id || $existing->provider !== 'stripe')) {
            return false;
        }
        if ($existing && (($existing->provider_state_at && $occurredAt->lt($existing->provider_state_at))
            || ($existing->status === 'paid' && ($object['status'] ?? null) !== 'paid')
            || ($existing->provider_state_at && $occurredAt->eq($existing->provider_state_at)
                && ! in_array($eventType, ['invoice.paid', 'invoice.payment_succeeded'], true)))) {
            return true;
        }
        $invoice = BillingInvoice::query()->updateOrCreate(
            ['provider_invoice_id' => $object['id']],
            [
                'business_id' => $subscription->business_id,
                'business_subscription_id' => $subscription->getKey(),
                'provider' => 'stripe',
                'number' => $object['number'] ?? null,
                'status' => $object['status'] ?? ($eventType === 'invoice.payment_failed' ? 'open' : 'draft'),
                'currency' => strtoupper((string) ($object['currency'] ?? 'USD')),
                'subtotal_minor' => (int) ($object['subtotal'] ?? 0),
                'discount_minor' => (int) collect($object['total_discount_amounts'] ?? [])->sum('amount'),
                'tax_minor' => (int) ($object['tax'] ?? collect($object['total_taxes'] ?? $object['total_tax_amounts'] ?? [])->sum('amount')),
                'total_minor' => (int) ($object['total'] ?? 0),
                'amount_due_minor' => (int) ($object['amount_due'] ?? 0),
                'amount_paid_minor' => (int) ($object['amount_paid'] ?? 0),
                'issued_at' => isset($object['created']) ? Carbon::createFromTimestampUTC((int) $object['created']) : $occurredAt,
                'due_at' => isset($object['due_date']) ? Carbon::createFromTimestampUTC((int) $object['due_date']) : null,
                'paid_at' => data_get($object, 'status_transitions.paid_at') ? Carbon::createFromTimestampUTC((int) data_get($object, 'status_transitions.paid_at')) : null,
                'hosted_url' => $object['hosted_invoice_url'] ?? null,
                'pdf_url' => $object['invoice_pdf'] ?? null,
                'line_items' => $object['lines']['data'] ?? [],
                'provider_state_at' => $occurredAt,
                'amount_remaining_minor' => max(0, (int) ($object['amount_remaining'] ?? (($object['amount_due'] ?? 0) - ($object['amount_paid'] ?? 0)))),
                'last_payment_failed_at' => $eventType === 'invoice.payment_failed' ? $occurredAt : $existing?->last_payment_failed_at,
                'next_payment_attempt_at' => ! empty($object['next_payment_attempt']) ? Carbon::createFromTimestampUTC((int) $object['next_payment_attempt']) : null,
            ]
        );

        $paymentId = data_get($object, 'payments.data.0.payment.payment_intent')
            ?? data_get($object, 'payment_intent')
            ?? data_get($object, 'parent.subscription_details.latest_invoice_payment.payment_intent');
        $paymentSucceeded = ($object['status'] ?? null) === 'paid' || in_array($eventType, ['invoice.paid', 'invoice.payment_succeeded'], true);
        if ($paymentId) {
            $existingPayment = BillingPayment::query()->where('provider_payment_id', $paymentId)->first();
            if ($existingPayment && ($existingPayment->business_id !== $subscription->business_id || $existingPayment->billing_invoice_id !== $invoice->id)) {
                abort(409, 'Payment evidence belongs to another billing account.');
            }
            BillingPayment::query()->updateOrCreate(
                ['provider_payment_id' => $paymentId],
                [
                    'business_id' => $subscription->business_id,
                    'billing_invoice_id' => $invoice->getKey(),
                    'provider' => 'stripe',
                    'status' => $paymentSucceeded ? 'succeeded' : ($eventType === 'invoice.payment_failed' ? 'failed' : 'pending'),
                    'currency' => strtoupper((string) ($object['currency'] ?? 'USD')),
                    'amount_minor' => (int) (($object['amount_paid'] ?? 0) ?: ($object['amount_due'] ?? 0)),
                    'failure_code' => data_get($object, 'last_finalization_error.code'),
                    'failure_message' => $eventType === 'invoice.payment_failed' ? 'Stripe could not complete this subscription payment.' : null,
                    'attempted_at' => $occurredAt,
                    'paid_at' => $paymentSucceeded ? $occurredAt : null,
                ]
            );
        }

        // Outstanding invoices remain collectible after cancellation. Preserve
        // their financial history without reopening the canceled subscription.
        if ($retired || $subscription->status->value === 'terminated') {
            return true;
        }

        if ($eventType === 'invoice.payment_failed') {
            $initialPayment = ($object['billing_reason'] ?? null) === 'subscription_create'
                && ($subscription->status->value === 'trialing'
                    || (! $subscription->billing_plan_price_id && app(AppSumoRedemption::class)->issuedFor($subscription->business)));
            if ($initialPayment) {
                $attempt = $this->checkoutAttempt($object);
                $attempts = BillingCheckoutAttempt::query()->where('business_subscription_id', $subscription->id)
                    ->where('provider', 'stripe')->whereIn('status', ['pending', 'processing']);
                if ($attempt && $attempt->business_subscription_id === $subscription->id) {
                    $attempts->whereKey($attempt->id);
                } else {
                    $providerId = $object['subscription'] ?? data_get($object, 'parent.subscription_details.subscription');
                    $attempts->where('provider_subscription_id', $providerId ?: '__unmatched__');
                }
                $attempts->update(['last_error' => 'initial_payment_failed', 'last_checked_at' => now()]);
            } else {
                $this->lifecycle->renewalFailed($subscription, (int) ($object['attempt_count'] ?? 1), $occurredAt);
            }
        } elseif ($paymentSucceeded && $this->metadata($object, 'billing_purpose') !== 'sms_topup' && in_array($subscription->status->value, ['past_due', 'grace', 'restricted'], true)
            && ($subscription->billing_plan_price_id || ! app(AppSumoRedemption::class)->issuedFor($subscription->business))) {
            $periodEnd = Carbon::createFromTimestampUTC((int) data_get($object, 'lines.data.0.period.end', $subscription->current_period_ends_at?->timestamp ?? now()->addMonth()->timestamp));
            $this->lifecycle->recover($subscription, $periodEnd, $occurredAt);
        }

        return true;
    }

    /** @param array<string, mixed> $object */
    private function findSubscription(array $object, bool $allowUnboundCheckout = false): ?BusinessSubscription
    {
        $providerSubscriptionId = is_string($object['subscription'] ?? null)
            ? $object['subscription']
            : data_get($object, 'parent.subscription_details.subscription');
        if (! $providerSubscriptionId && ($object['object'] ?? null) === 'subscription') {
            $providerSubscriptionId = $object['id'] ?? null;
        }
        $providerCustomerId = $object['customer'] ?? null;
        $businessPublicId = $this->metadata($object, 'business_public_id')
            ?? $object['client_reference_id']
            ?? null;

        if ((! $providerSubscriptionId && ! $providerCustomerId) || ($providerSubscriptionId && DB::table('retired_stripe_subscriptions')->where('provider_subscription_id', $providerSubscriptionId)->exists())) {
            return null;
        }

        $subscription = BusinessSubscription::query()
            ->where('provider', 'stripe')
            ->when($providerSubscriptionId, fn ($query) => $query->where('provider_subscription_id', $providerSubscriptionId))
            ->when(! $providerSubscriptionId && $providerCustomerId, fn ($query) => $query->where('provider_customer_id', $providerCustomerId))
            ->first();

        if ($subscription) {
            if (($providerCustomerId && $subscription->provider_customer_id && $subscription->provider_customer_id !== $providerCustomerId)
                || ($businessPublicId && $subscription->business->public_id !== $businessPublicId)) {
                return null;
            }

            return $subscription;
        }
        if (! $businessPublicId) {
            return null;
        }

        $candidate = Business::query()->where('public_id', $businessPublicId)->first()?->subscription;

        if (! $candidate || $candidate->provider !== 'stripe'
            || ($providerCustomerId && $candidate->provider_customer_id && $candidate->provider_customer_id !== $providerCustomerId)) {
            return null;
        }

        if ($candidate->provider_subscription_id) {
            return $candidate->provider_subscription_id === $providerSubscriptionId ? $candidate : null;
        }

        if ($allowUnboundCheckout) {
            return $candidate;
        }

        $attempt = $this->checkoutAttempt($object);

        return $providerSubscriptionId
            && $attempt
            && $attempt->business_subscription_id === $candidate->getKey()
            && in_array($attempt->status, ['pending', 'processing', 'confirmed'], true)
            && (! $attempt->provider_subscription_id || $attempt->provider_subscription_id === $providerSubscriptionId)
                ? $candidate
                : null;
    }

    private function findRetiredSubscription(array $object): ?BusinessSubscription
    {
        $id = $object['subscription'] ?? data_get($object, 'parent.subscription_details.subscription');
        $customer = $object['customer'] ?? null;
        if (! is_string($id) || ! is_string($customer)) {
            return null;
        }
        $binding = DB::table('retired_stripe_subscriptions')->where('provider_subscription_id', $id)->where('provider_customer_id', $customer)->first();
        $subscription = $binding ? BusinessSubscription::find($binding->business_subscription_id) : null;
        $business = $this->metadata($object, 'business_public_id') ?? $object['client_reference_id'] ?? null;

        return $subscription && (! $business || $subscription->business->public_id === $business) ? $subscription : null;
    }

    /** @param array<string, mixed> $object */
    private function checkoutAttempt(array $object): ?BillingCheckoutAttempt
    {
        $attemptId = $this->metadata($object, 'billing_checkout_attempt_id');
        if (! $attemptId && empty($object['id'])) {
            return null;
        }

        return BillingCheckoutAttempt::query()
            ->where('provider', 'stripe')
            ->when($attemptId, fn ($query) => $query->where('public_id', $attemptId))
            ->when(! $attemptId && isset($object['id']), fn ($query) => $query->where('provider_transaction_id', $object['id']))
            ->first();
    }

    private function metadata(array $object, string $key): mixed
    {
        return data_get($object, "metadata.{$key}")
            ?? data_get($object, "subscription_details.metadata.{$key}")
            ?? data_get($object, "parent.subscription_details.metadata.{$key}");
    }
}
