<?php

namespace App\Domain\Billing\Services;

use App\Domain\Marketplace\LocalGrowth\Services\ProjectionWork;
use App\Domain\MoneyCommerce\Models\PaymentIntent;
use App\Domain\MoneyCommerce\Models\Sale;
use App\Domain\PlatformAccess\Enums\PermissionName;
use App\Domain\PlatformAccess\Enums\StarterRole;
use App\Domain\PlatformAccess\Models\Business;
use App\Domain\PlatformAccess\Models\Location;
use App\Domain\PlatformAccess\Models\Membership;
use App\Domain\PlatformAccess\Services\MembershipAccessManager;
use App\Domain\PublicBooking\Models\WaitlistMatch;
use App\Domain\PublicBooking\Models\WaitlistRequest;
use App\Domain\SchedulingOperations\Enums\AppointmentStatus;
use App\Domain\SchedulingOperations\Enums\WalkInStatus;
use App\Domain\SchedulingOperations\Models\Appointment;
use App\Domain\SchedulingOperations\Models\CapacityHold;
use App\Domain\SchedulingOperations\Models\WalkInEntry;
use App\Models\User;
use App\Support\Audit\AuditWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SoloLocationSelection
{
    public function __construct(
        private readonly EffectiveBusinessAccess $access,
        private readonly MembershipAccessManager $memberships,
        private readonly ProjectionWork $projection,
        private readonly AuditWriter $audit,
    ) {}

    /** @return list<array{public_id: string, name: string, is_primary: bool}> */
    public function choices(Business $business, User $owner): array
    {
        if (! $this->allows($business, $owner) || ! $this->access->solo($business)) {
            return [];
        }

        $locations = $business->locations()->where('is_active', true)->orderByDesc('is_primary')->orderBy('id')->get();

        return $locations->count() > 1 ? $locations->map(fn (Location $location): array => [
            'public_id' => $location->public_id,
            'name' => $location->name,
            'is_primary' => (bool) $location->is_primary,
        ])->values()->all() : [];
    }

    public function apply(Business $business, User $owner, string $publicId): Location
    {
        return DB::transaction(function () use ($business, $owner, $publicId): Location {
            $business = Business::query()->lockForUpdate()->findOrFail($business->getKey());
            abort_unless($this->allows($business, $owner), 403);
            $subscription = $business->subscription()->lockForUpdate()->first();
            if (! $this->access->solo($business, $subscription)) {
                throw ValidationException::withMessages(['location' => 'This workspace is no longer on Solo Lifetime. Review your current plan before changing locations.']);
            }

            $locations = $business->locations()->where('is_active', true)->orderBy('id')->lockForUpdate()->get();
            $selected = $locations->firstWhere('public_id', $publicId);
            if (! $selected) {
                throw ValidationException::withMessages(['location' => 'Choose an active location from this workspace.']);
            }

            if ($locations->count() < 2) {
                return $selected;
            }

            $surplus = $locations->where('id', '!=', $selected->id);
            $ids = $surplus->modelKeys();
            $this->assertCanPause($business, $ids);

            $business->locations()->where('is_primary', true)->whereKeyNot($selected->getKey())->update(['is_primary' => false]);
            $business->locations()->whereKey($ids)->update(['status' => 'inactive', 'is_active' => false]);
            $selected->forceFill(['is_primary' => true])->save();
            $business->update(['address' => $selected->address]);
            $this->projection->mark($business->id);
            $this->audit->write('billing.appsumo.location_retained', $business, $owner, $selected,
                reason: 'Owner selected the active location for Solo Lifetime.',
                before: ['active_locations' => $locations->pluck('public_id')->values()->all()],
                after: ['retained_location' => $selected->public_id, 'paused_locations' => $surplus->pluck('public_id')->values()->all()]);

            return $selected;
        }, 5);
    }

    private function allows(Business $business, User $owner): bool
    {
        $membership = Membership::query()->forBusiness($business)->active()->where('user_id', $owner->getKey())->first();

        return $owner->hasVerifiedEmail() && $business->isActive() && $membership
            && $this->memberships->hasRole($membership, StarterRole::Owner->value)
            && $this->memberships->allows($membership, PermissionName::SettingsManage)
            && $this->memberships->allows($membership, PermissionName::BillingManage);
    }

    /** @param list<int> $ids */
    private function assertCanPause(Business $business, array $ids): void
    {
        $now = now();
        $terminalAppointments = collect(AppointmentStatus::cases())->filter(fn (AppointmentStatus $status) => $status->isTerminal())->map->value->all();
        $blocked = Appointment::query()->forBusiness($business)->whereIn('location_id', $ids)
            ->whereNotIn('status', $terminalAppointments)
            ->where(fn ($query) => $query->where('ends_at_utc', '>', $now)
                ->orWhereIn('status', [AppointmentStatus::Arrived->value, AppointmentStatus::CheckedIn->value, AppointmentStatus::InService->value]))
            ->lockForUpdate()->first(['id'])
            || CapacityHold::query()->forBusiness($business)->whereIn('location_id', $ids)->where('status', 'active')
                ->where('expires_at', '>', $now)->lockForUpdate()->first(['id'])
            || WalkInEntry::query()->forBusiness($business)->whereIn('location_id', $ids)
                ->whereNotIn('status', [WalkInStatus::Completed->value, WalkInStatus::Left->value])->lockForUpdate()->first(['id'])
            || WaitlistRequest::query()->forBusiness($business)->whereIn('location_id', $ids)->whereIn('status', ['active', 'offered'])
                ->where('expires_at', '>', $now)->lockForUpdate()->first(['id'])
            || WaitlistMatch::query()->forBusiness($business)->where('status', 'offered')->where('expires_at', '>', $now)
                ->whereHas('request', fn ($request) => $request->whereIn('location_id', $ids))->lockForUpdate()->first(['id'])
            || Sale::query()->forBusiness($business)->whereIn('location_id', $ids)->where('status', 'open')->lockForUpdate()->first(['id'])
            || PaymentIntent::query()->forBusiness($business)->whereNull('appointment_id')->whereNotNull('provider_intent_id')
                ->whereIn('status', ['pending', 'succeeded'])->whereHas('hold', fn ($hold) => $hold->whereIn('location_id', $ids))
                ->lockForUpdate()->first(['id']);

        if ($blocked) {
            throw ValidationException::withMessages(['location' => 'The other locations still have appointments, waiting clients or unfinished payments. Resolve them, choose a different location or contact ClipperDesk support. All locations are unchanged.']);
        }
    }
}
