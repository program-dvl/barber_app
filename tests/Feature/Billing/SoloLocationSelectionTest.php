<?php

use App\Domain\Billing\Models\AppSumoLicense;
use App\Domain\Billing\Models\BillingPlanPrice;
use App\Domain\Billing\Services\AppSumoRedemption;
use App\Domain\Billing\Services\EffectiveBusinessAccess;
use App\Domain\Billing\Services\SoloLocationSelection;
use App\Domain\BusinessConfiguration\Models\Service;
use App\Domain\BusinessConfiguration\Services\BusinessActivationManager;
use App\Domain\PlatformAccess\Enums\StarterRole;
use App\Domain\PlatformAccess\Models\AuditEvent;
use App\Domain\PlatformAccess\Models\Location;
use App\Domain\PlatformAccess\Models\Membership;
use App\Domain\PlatformAccess\Models\StaffProfile;
use App\Domain\PlatformAccess\Services\MembershipAccessManager;
use App\Domain\PublicBooking\Models\WaitlistRequest;
use App\Domain\SchedulingOperations\Models\Appointment;
use App\Domain\SchedulingOperations\Models\CapacityHold;
use App\Domain\SchedulingOperations\Models\WalkInEntry;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function soloLocationSelectionFixture(): array
{
    config(['billing.appsumo.redemption_enabled' => true]);
    [$owner, $business, $membership] = createTenantMembership();
    $subscription = activateTestSubscription($business);
    $subscription->update(['status' => 'terminated', 'restriction_level' => 'closed']);
    $first = Location::factory()->for($business)->create(['is_primary' => true, 'address' => 'Old shop']);
    $second = Location::factory()->for($business)->create(['is_primary' => false, 'address' => 'Current shop']);
    $digest = hash('sha256', 'CDSOLO-'.strtoupper(bin2hex(random_bytes(16))));
    AppSumoLicense::query()->create(['code_digest' => $digest, 'batch_reference' => (string) Str::ulid(), 'monthly_email_limit' => 1000]);
    $license = app(AppSumoRedemption::class)->claim($digest, $business, $owner);

    return [$owner, $business, $first, $second, $membership, $subscription, $license];
}

function soloLocationAppointment(Location $location, string $status): Appointment
{
    return Appointment::query()->create([
        'business_id' => $location->business_id, 'location_id' => $location->id,
        'idempotency_key' => (string) Str::ulid(), 'request_hash' => str_repeat('a', 64),
        'status' => $status, 'source' => 'online', 'time_zone' => 'UTC',
        'starts_at_utc' => now()->addDay(), 'ends_at_utc' => now()->addDay()->addHour(),
        'local_starts_at' => now()->addDay()->toDateTimeString(),
        'local_ends_at' => now()->addDay()->addHour()->toDateTimeString(), 'currency_code' => 'CAD',
    ]);
}

it('retains the selected location, preserves records, replays safely and forbids reactivation over Solo capacity', function (): void {
    [$owner, $business, $first, $second, $membership] = soloLocationSelectionFixture();
    $past = soloLocationAppointment($first, 'completed');
    expect(app(SoloLocationSelection::class)->choices($business, $owner))->toHaveCount(2);
    $route = route('business.billing.appsumo.keep-location', $business);
    $this->actingAs($owner)->postJson($route, ['location' => $second->public_id])
        ->assertOk()->assertJsonPath('location', $second->public_id);
    $this->actingAs($owner)->postJson($route, ['location' => $second->public_id])->assertOk();
    $this->actingAs($owner)->postJson($route, ['location' => $first->public_id])->assertJsonValidationErrors('location');

    expect($business->fresh()->address)->toBe('Current shop');
    expect($first->fresh()->is_active)->toBeFalse()->and($first->fresh()->is_primary)->toBeFalse();
    expect($second->fresh()->is_active)->toBeTrue()->and($second->fresh()->is_primary)->toBeTrue();
    expect($past->fresh()->status)->toBe('completed')->and($past->fresh()->location_id)->toBe($first->id);
    expect(app(EffectiveBusinessAccess::class)->blocksNewBookings($business))->toBeFalse();
    expect(app(SoloLocationSelection::class)->choices($business, $owner))->toBe([]);
    $this->assertDatabaseCount('locations', 2);
    $this->assertDatabaseCount('appointments', 1);
    $this->assertDatabaseHas('audit_events', ['action' => 'billing.appsumo.location_retained', 'actor_user_id' => $owner->id, 'business_id' => $business->id]);
    expect(AuditEvent::query()->where('action', 'billing.appsumo.location_retained')->count())->toBe(1);
    expect(fn () => app(BusinessActivationManager::class)->saveLocation($business, $membership, ['location' => $first->public_id]))
        ->toThrow(AuthorizationException::class);
    expect($first->fresh()->is_active)->toBeFalse();

    StaffProfile::factory()->for($business)->create(['status' => 'active']);
    $inactive = StaffProfile::factory()->for($business)->create(['status' => 'inactive']);
    $provider = ['location_id' => $second->id, 'email' => $inactive->email, 'working_days' => [1], 'starts_at' => '09:00', 'ends_at' => '17:00'];
    expect(fn () => app(BusinessActivationManager::class)->saveProvider($business, $provider))->toThrow(AuthorizationException::class);
    expect(fn () => app(BusinessActivationManager::class)->saveProvider($business, [...$provider, 'location_id' => $first->id]))->toThrow(ModelNotFoundException::class);
    expect($inactive->fresh()->status)->toBe('inactive');
});

it('rejects other tenants and non-owners, and rejects stale requests after verified recurring access is restored', function (): void {
    [$owner, $business, $first, $second, , $subscription] = soloLocationSelectionFixture();
    $foreign = Location::factory()->create();
    $route = route('business.billing.appsumo.keep-location', $business);
    $this->actingAs($owner)->postJson($route, ['location' => $foreign->public_id])->assertJsonValidationErrors('location');

    $manager = User::factory()->create();
    $membership = Membership::factory()->for($business)->for($manager, 'user')->create();
    app(MembershipAccessManager::class)->assignStarterRole($membership, StarterRole::Manager);
    $this->actingAs($manager)->postJson($route, ['location' => $second->public_id])->assertForbidden();

    $price = BillingPlanPrice::query()->create([
        'billing_plan_id' => $subscription->billing_plan_id, 'provider' => 'stripe', 'provider_price_id' => 'price_solo_location_recovery',
        'billing_interval' => 'monthly', 'currency' => 'USD', 'amount_minor' => 4800, 'is_active' => true, 'effective_from' => '2024-01-01 00:00:00',
    ]);
    $subscription->update(['billing_plan_price_id' => $price->id, 'status' => 'active', 'restriction_level' => 'none']);
    expect(app(SoloLocationSelection::class)->choices($business, $owner))->toBe([]);
    $this->actingAs($owner)->postJson($route, ['location' => $second->public_id])->assertJsonValidationErrors('location');
    expect($first->fresh()->is_active)->toBeTrue()->and($second->fresh()->is_active)->toBeTrue();
    $this->assertDatabaseMissing('audit_events', ['action' => 'billing.appsumo.location_retained']);
});

it('pauses nothing while the surplus location has live client work', function (string $conflict): void {
    [$owner, $business, $first, $second] = soloLocationSelectionFixture();
    $service = Service::query()->create(['business_id' => $business->id, 'name' => 'Cut', 'duration_minutes' => 30, 'currency_code' => 'CAD', 'price_minor' => 3000]);
    $client = ['business_id' => $business->id, 'location_id' => $first->id, 'service_id' => $service->id, 'client_name' => 'Fictional client', 'client_mobile' => '+15145550100'];
    match ($conflict) {
        'appointment' => soloLocationAppointment($first, 'confirmed'),
        'hold' => CapacityHold::query()->create([
            'business_id' => $business->id, 'location_id' => $first->id, 'idempotency_key' => 'test-hold', 'request_hash' => str_repeat('a', 64),
            'status' => 'active', 'source' => 'online', 'owner_key' => 'test', 'starts_at_utc' => now()->addDay(),
            'ends_at_utc' => now()->addDay()->addHour(), 'expires_at' => now()->addMinutes(5),
        ]),
        'walk-in' => WalkInEntry::query()->create([...$client, 'status' => 'waiting', 'arrived_at' => now(), 'queue_position' => 1]),
        'waitlist' => WaitlistRequest::query()->create([
            ...$client, 'status' => 'active', 'notification_method' => 'email', 'acceptable_from' => '2026-12-10', 'acceptable_until' => '2026-12-11',
            'time_from' => '08:00', 'time_until' => '19:00', 'expires_at' => now()->addDay(),
        ]),
    };

    $this->actingAs($owner)->postJson(route('business.billing.appsumo.keep-location', $business), ['location' => $second->public_id])
        ->assertUnprocessable()->assertJsonValidationErrors('location')->assertJsonPath('errors.location.0', fn ($message) => str_contains($message, 'All locations are unchanged'));
    expect($first->fresh()->is_active)->toBeTrue()->and($second->fresh()->is_active)->toBeTrue();
    $this->assertDatabaseMissing('audit_events', ['action' => 'billing.appsumo.location_retained']);
})->with(['appointment', 'hold', 'walk-in', 'waitlist']);
