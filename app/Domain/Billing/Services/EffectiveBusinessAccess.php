<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Enums\RestrictionLevel;
use App\Domain\Billing\Enums\SubscriptionStatus;
use App\Domain\Billing\Models\AppSumoLicense;
use App\Domain\Billing\Models\BusinessSubscription;
use App\Domain\PlatformAccess\Models\Business;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;

class EffectiveBusinessAccess
{
    public const SOLO_ENTITLEMENTS = [
        'locations.max' => 1,
        'staff.max' => 1,
        'messaging.monthly_allowance' => 0,
        'messaging.branded_sender' => false,
        'messaging.two_way' => false,
        'deposits.enabled' => false,
        'inventory.enabled' => false,
        'reporting.advanced' => false,
        'branding.custom' => false,
        'support.priority' => false,
        'exports.enabled' => true,
        'billing.manage' => true,
    ];

    private const PAID_STATUSES = ['active', 'past_due', 'grace', 'cancel_scheduled'];

    public function __construct(private readonly AppSumoRedemption $redemption) {}

    public function paid(?BusinessSubscription $subscription): bool
    {
        return $subscription?->provider === 'stripe'
            && filled($subscription->provider_subscription_id)
            && filled($subscription->billing_plan_price_id)
            && in_array($subscription->status->value, self::PAID_STATUSES, true)
            && in_array($subscription->restriction_level, [RestrictionLevel::None, RestrictionLevel::Warning], true)
            && ($subscription->status !== SubscriptionStatus::CancelScheduled
                || ($subscription->cancel_at ?? $subscription->current_period_ends_at)?->isFuture());
    }

    public function solo(Business $business, ?BusinessSubscription $subscription = null): ?AppSumoLicense
    {
        $license = $this->lifetimeOnly($business, $subscription);

        return $license && ! $license->revoked_at ? $license : null;
    }

    /** A previously claimed license still owns the non-Stripe access decision after refund. */
    public function lifetimeOnly(Business $business, ?BusinessSubscription $subscription = null): ?AppSumoLicense
    {
        return $this->paid($subscription ?? $business->subscription()->first()) ? null : $this->redemption->issuedFor($business);
    }

    public function blocksClientMessages(Business $business): bool
    {
        return $this->lifetimeOnly($business)?->revoked_at !== null;
    }

    public function overSoloLimit(Business $business): bool
    {
        return $business->locations()->where('is_active', true)->count() > self::SOLO_ENTITLEMENTS['locations.max']
            || $business->staffProfiles()->where('status', 'active')->count() > self::SOLO_ENTITLEMENTS['staff.max'];
    }

    public function blocksNewBookings(Business $business): bool
    {
        $license = $this->lifetimeOnly($business);

        return $license && ($license->revoked_at || $this->overSoloLimit($business));
    }

    public function exportAvailable(Business $business, BusinessSubscription $subscription): bool
    {
        $license = $this->lifetimeOnly($business, $subscription);

        return $license ? (! $license->revoked_at || $license->revoked_at->addDays(config('billing.export_days_after_termination'))->isFuture()) : $subscription->exportIsAvailable();
    }

    /** Apply the same gate to directory and cached-offer queries before pagination. */
    public function filterPublicBookings(Builder|EloquentBuilder $query, string $businessId): Builder|EloquentBuilder
    {
        return $query->whereNotExists(function (Builder $license) use ($businessId) {
            $license->selectRaw('1')->from('appsumo_licenses as ltd')
                ->whereColumn('ltd.business_id', $businessId)
                ->where(fn (Builder $blocked) => $blocked->whereNotNull('ltd.revoked_at')
                    ->orWhere(fn (Builder $locations) => $locations->selectRaw('count(*)')->from('locations as ltd_locations')
                        ->whereColumn('ltd_locations.business_id', 'ltd.business_id')->where('ltd_locations.is_active', true), '>', self::SOLO_ENTITLEMENTS['locations.max'])
                    ->orWhere(fn (Builder $staff) => $staff->selectRaw('count(*)')->from('staff_profiles as ltd_staff')
                        ->whereColumn('ltd_staff.business_id', 'ltd.business_id')->where('ltd_staff.status', 'active'), '>', self::SOLO_ENTITLEMENTS['staff.max']))
                ->whereNotExists(fn (Builder $paid) => $paid->selectRaw('1')->from('business_subscriptions as ltd_paid')
                    ->whereColumn('ltd_paid.business_id', 'ltd.business_id')->where('ltd_paid.provider', 'stripe')
                    ->whereNotNull('ltd_paid.provider_subscription_id')->where('ltd_paid.provider_subscription_id', '!=', '')
                    ->whereNotNull('ltd_paid.billing_plan_price_id')->whereIn('ltd_paid.status', self::PAID_STATUSES)
                    ->whereIn('ltd_paid.restriction_level', ['none', 'warning'])
                    ->where(fn (Builder $period) => $period->where('ltd_paid.status', '!=', 'cancel_scheduled')
                        ->orWhereRaw('COALESCE(ltd_paid.cancel_at, ltd_paid.current_period_ends_at) > ?', [now()])));
        });
    }
}
