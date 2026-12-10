<?php

namespace Tests\Feature\Billing;

use App\Domain\Billing\Enums\RestrictionLevel;
use App\Domain\Billing\Enums\SubscriptionStatus;
use App\Domain\Billing\Models\AppSumoLicense;
use App\Domain\Billing\Services\AppSumoRedemption;
use App\Domain\BusinessConfiguration\Models\Service;
use App\Domain\ClientRecords\Models\Client;
use App\Domain\ClientRecords\Models\ClientNote;
use App\Domain\PlatformAccess\Enums\StarterRole;
use App\Domain\PlatformAccess\Models\Business;
use App\Domain\PlatformAccess\Models\Location;
use App\Domain\PlatformAccess\Models\Membership;
use App\Domain\PlatformAccess\Services\MembershipAccessManager;
use App\Domain\SchedulingOperations\Models\Appointment;
use App\Domain\SchedulingOperations\Models\AppointmentServiceLine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AppSumoRecordsExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['billing.appsumo.redemption_enabled' => true]);
    }

    public function test_owner_downloads_authorized_core_records_only_for_selected_workspace(): void
    {
        [$owner, $business] = createTenantMembership();
        $this->license($owner, $business);
        $business->update(['name' => 'North and Main', 'country_code' => 'CA', 'time_zone' => 'America/Toronto']);
        $location = Location::factory()->for($business)->create(['name' => 'Main Studio']);
        $client = Client::factory()->for($business)->create(['name' => 'Client Match', 'email' => 'fixture@example.test']);
        [$foreignOwner, $foreign] = createTenantMembership();
        $this->license($foreignOwner, $foreign);
        $foreignClient = Client::factory()->for($foreign)->create(['email' => 'foreign-client@example.test']);
        $anonymized = Client::factory()->for($business)->create(['anonymized_at' => now(), 'name' => 'Anonymized exclusion']);
        foreach ([[$client, 'Owner note secret', 'sensitive'], [$foreignClient, 'Foreign notes exclusion', 'standard'], [$anonymized, 'Anonymized note exclusion', 'standard']] as [$subject, $content, $visibility]) {
            ClientNote::query()->create(['business_id' => $subject->business_id, 'client_id' => $subject->id, 'kind' => 'general', 'content' => $content, 'visibility' => $visibility]);
        }
        $service = Service::query()->create(['business_id' => $business->id, 'name' => 'Haircut', 'duration_minutes' => 30, 'price_minor' => 4100, 'currency_code' => 'CAD']);
        $appointment = Appointment::query()->create([
            'business_id' => $business->id, 'location_id' => $location->id, 'client_id' => $client->id,
            'idempotency_key' => 'do-not-export-operation-key', 'request_hash' => 'do-not-export-request-hash',
            'status' => 'confirmed', 'source' => 'online',
            'starts_at_utc' => '2026-12-22 16:10:00', 'ends_at_utc' => '2026-12-22 16:40:00', 'time_zone' => 'America/Toronto',
            'local_starts_at' => '2026-12-22 11:10:00', 'local_ends_at' => '2026-12-22 11:40:00', 'currency_code' => 'CAD',
            'price_minor' => 4100, 'internal_notes' => 'Appointment notes exclusion',
        ]);
        AppointmentServiceLine::query()->create([
            'business_id' => $business->id, 'appointment_id' => $appointment->id, 'service_id' => $service->id,
            'sequence' => 1, 'name' => 'Old Haircut Name', 'price_minor' => 4100, 'currency_code' => 'CAD',
            'bookable_minutes' => 30, 'configuration_snapshot' => ['secret' => 'Service snapshot exclusion'],
        ]);

        config(['billing.appsumo.redemption_enabled' => false]);
        $result = $this->actingAs($owner)->get(route('business.billing.appsumo.export', $business));
        $result->assertOk()->assertDownload('clipperdesk-solo-records.json')
            ->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $raw = $result->streamedContent();
        $json = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('clipperdesk_solo_core_records_v1', $json['format']);
        $this->assertSame('North and Main', $json['business']['name']);
        $this->assertSame([$location->public_id], array_column($json['locations'], 'public_id'));
        $this->assertSame(['Haircut'], array_column($json['services'], 'name'));
        $this->assertSame(['fixture@example.test'], array_column($json['clients'], 'email'));
        $this->assertSame('Owner note secret', $json['client_notes'][0]['content']);
        $this->assertSame($client->public_id, $json['client_notes'][0]['client_public_id']);
        $this->assertSame($client->public_id, $json['appointments'][0]['client_public_id']);
        $this->assertSame('2026-12-22T16:10:00+00:00', $json['appointments'][0]['starts_at_utc']);
        $this->assertSame('Old Haircut Name', $json['appointment_services'][0]['name']);
        $this->assertSame($appointment->public_id, $json['appointment_services'][0]['appointment_public_id']);
        foreach (['foreign-client@example.test', 'do-not-export', 'configuration_snapshot', 'price_minor', 'Appointment notes exclusion', 'Service snapshot exclusion', 'Anonymized exclusion', 'Anonymized note exclusion'] as $excluded) {
            $this->assertStringNotContainsString($excluded, $raw);
        }
        $this->assertDatabaseHas('audit_events', ['business_id' => $business->id, 'action' => 'billing.appsumo.records_export_requested', 'actor_user_id' => $owner->id]);
        $this->get(route('business.billing.appsumo.export', $foreign))->assertForbidden();
    }

    public function test_download_requires_verified_workspace_owner_and_is_available_only_before_refund_window_ends(): void
    {
        [$owner, $business] = createTenantMembership();
        $license = $this->license($owner, $business);
        $manager = User::factory()->create();
        $membership = Membership::factory()->create(['user_id' => $manager->id, 'business_id' => $business->id]);
        app(MembershipAccessManager::class)->assignStarterRole($membership, StarterRole::Manager, $owner, 'Export test fixture');
        $url = route('business.billing.appsumo.export', $business);
        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs($manager)->get($url)->assertForbidden();
        $this->actingAs($owner)->withSession(['support_access_session_id' => 1])->get($url)->assertForbidden();
        session()->forget('support_access_session_id');

        $owner->forceFill(['email_verified_at' => null])->save();
        $this->actingAs($owner)->get($url)->assertRedirect(route('verification.notice'));
        $owner->forceFill(['email_verified_at' => now()])->save();

        $this->freezeSecond();
        $license->forceFill(['revoked_at' => now()])->save();
        $this->travel(config('billing.export_days_after_termination') - 1)->days();
        $this->actingAs($owner)->get($url)->assertOk()->assertDownload('clipperdesk-solo-records.json');
        $this->travel(1)->days();
        $this->get($url)->assertStatus(410);
        $this->assertDatabaseCount('billing_invoices', 0);
    }

    private function license(User $owner, Business $business): AppSumoLicense
    {
        $subscription = activateTestSubscription($business);
        $subscription->update([
            'status' => SubscriptionStatus::Restricted, 'restriction_level' => RestrictionLevel::ReadOnly,
            'provider_subscription_id' => null,
        ]);
        $digest = hash('sha256', random_bytes(16));
        AppSumoLicense::query()->create(['code_digest' => $digest, 'batch_reference' => (string) Str::ulid(), 'monthly_email_limit' => 1000]);

        return app(AppSumoRedemption::class)->claim($digest, $business, $owner);
    }
}
