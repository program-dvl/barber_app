<?php

use App\Domain\Billing\Models\AppSumoLicense;
use App\Domain\Billing\Models\BillingPlanPrice;
use App\Domain\Billing\Services\SmsCreditWallet;
use App\Domain\ClientRecords\Models\Client;
use App\Domain\Communications\Contracts\EmailChannelProvider;
use App\Domain\Communications\Contracts\MobileChannelProvider;
use App\Domain\Communications\Data\CommunicationIntentData;
use App\Domain\Communications\Data\ProviderSendResult;
use App\Domain\Communications\Exceptions\CommunicationProviderException;
use App\Domain\Communications\Services\ClientEmailAllowance;
use App\Domain\Communications\Services\CommunicationConsentService;
use App\Domain\Communications\Services\CommunicationDeliveryService;
use App\Domain\Communications\Services\NotificationIntentService;
use App\Domain\PlatformAccess\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    Carbon::setTestNow(Carbon::parse('2026-12-31T23:55:00.123456Z'));
    [$this->owner, $this->business] = createTenantMembership();
    $this->subscription = activateTestSubscription($this->business);
    $this->client = Client::factory()->create(['business_id' => $this->business->id, 'email' => 'solo-client@example.test', 'mobile' => '+14165550123']);
});

afterEach(fn () => Carbon::setTestNow());

function lifetimeCommunicationLicense(Business $business, User $owner, int $limit): AppSumoLicense
{
    $license = AppSumoLicense::create(['code_digest' => hash('sha256', str()->random(32)), 'batch_reference' => 'synthetic', 'monthly_email_limit' => $limit]);
    $license->forceFill(['business_id' => $business->id, 'claimed_by_user_id' => $owner->id, 'claimed_at' => now()])->save();

    return $license;
}

function lifetimeCommunicationIntent(Business $business, Client $client, string $key, array $recipients)
{
    return app(NotificationIntentService::class)->create(new CommunicationIntentData(
        $business->id, $key, 'appointment.pending', 'booking_pending', 'transactional', 'contract_performance',
        'en-CA', 'America/Toronto', now()->toImmutable(), $recipients,
        ['client_name' => $client->name, 'business_name' => $business->name, 'booking_reference' => 'BK-1042', 'appointment_date' => '2 January', 'appointment_time' => '14:30'],
        $client->id,
    ), false);
}

it('meters each unique client email once over retries and resumes new emails at the UTC reset', function () {
    $license = lifetimeCommunicationLicense($this->business, $this->owner, 1);
    $this->mock(EmailChannelProvider::class, function ($provider) {
        $provider->shouldReceive('name')->andReturn('ses');
        $provider->shouldReceive('send')->once()->ordered()->andThrow(new CommunicationProviderException('ses_throttled', true));
        $provider->shouldReceive('send')->twice()->ordered()->andReturn(new ProviderSendResult('accepted-email'));
    });
    $delivery = app(CommunicationDeliveryService::class);
    $first = lifetimeCommunicationIntent($this->business, $this->client, 'first', ['email' => $this->client->email])->messages->sole();
    expect(fn () => $delivery->deliver($first))->toThrow(CommunicationProviderException::class);
    expect($first->fresh()->status)->toBe('retried');

    $second = lifetimeCommunicationIntent($this->business, $this->client, 'second', ['email' => $this->client->email])->messages->sole();
    $blocked = $delivery->deliver($second);
    expect($blocked->status)->toBe('suppressed')->and($blocked->suppression_reason)->toBe('client_email_allowance_used')->and($blocked->attempt_count)->toBe(0);

    Carbon::setTestNow(now()->addMinutes(2));
    expect($delivery->deliver($first)->status)->toBe('sent');
    expect($delivery->deliver($first)->attempt_count)->toBe(2);
    expect(app(ClientEmailAllowance::class)->summary($license))->toBe(['used' => 1, 'limit' => 1, 'resets_at' => '2027-01-01T00:00:00+00:00']);
    $this->actingAs($this->owner)->getJson(route('business.communications.index', $this->business))->assertOk()
        ->assertJsonPath('capabilities.text_included', false)->assertJsonPath('settings.sms_enabled', false)
        ->assertJsonPath('emailUsage.used', 1)->assertJsonPath('emailUsage.resets_at', '2027-01-01T00:00:00+00:00');

    Carbon::setTestNow(Carbon::parse('2027-01-01T00:00:00.000001Z'));
    $third = lifetimeCommunicationIntent($this->business, $this->client, 'third', ['email' => $this->client->email])->messages->sole();
    expect($delivery->deliver($third)->status)->toBe('sent');
    expect($delivery->deliver($second)->status)->toBe('suppressed');
    expect(DB::table('appsumo_client_email_usage')->orderBy('id')->pluck('month_started_on')->all())->toBe(['2026-12-01', '2027-01-01']);
});

it('does not send or debit queued paid-era texts after fallback and blocks new texts', function () {
    $price = BillingPlanPrice::create([
        'billing_plan_id' => $this->subscription->billing_plan_id, 'provider' => 'stripe', 'provider_price_id' => 'price_solo_comms_fixture',
        'billing_interval' => 'monthly', 'currency' => 'USD', 'amount_minor' => 2900, 'effective_from' => now()->subDay(),
    ]);
    $this->subscription->update(['billing_plan_price_id' => $price->id, 'capacity_snapshot' => ['locations' => 1, 'staff' => 1, 'sms_monthly_allowance' => 0, 'features' => []]]);
    lifetimeCommunicationLicense($this->business, $this->owner, 1000);
    app(CommunicationConsentService::class)->recordSmsOptIn($this->client, 'synthetic');
    $this->mock(MobileChannelProvider::class, fn ($provider) => $provider->shouldNotReceive('send'));
    DB::table('sms_credit_entries')->insert(['business_id' => $this->business->id, 'source_key' => 'synthetic-credit', 'kind' => 'purchase', 'quantity' => 2, 'created_at' => now()]);
    $message = lifetimeCommunicationIntent($this->business, $this->client, 'paid-sms', ['sms' => $this->client->mobile])->messages->sole();
    $wallet = app(SmsCreditWallet::class);
    expect($wallet->reserve($message, 1))->toBeTrue();
    $message->update(['status' => 'retried', 'entitlement_charged_at' => now()]);
    expect($wallet->balance($this->business->id))->toBe(1);
    $this->subscription->update(['status' => 'terminated', 'restriction_level' => 'closed']);

    expect($wallet->reserve($message, 1))->toBeFalse();
    $blocked = app(CommunicationDeliveryService::class)->deliver($message);
    expect($blocked->status)->toBe('suppressed')->and($blocked->suppression_reason)->toBe('text_not_included');
    expect($wallet->balance($this->business->id))->toBe(2);
    app(CommunicationDeliveryService::class)->deliver($message);
    expect($wallet->balance($this->business->id))->toBe(2);
    expect(lifetimeCommunicationIntent($this->business, $this->client, 'new-solo', ['sms' => $this->client->mobile])->messages)->toBeEmpty();
});

it('stops queued client messages after a Solo license refund', function () {
    $license = lifetimeCommunicationLicense($this->business, $this->owner, 1000);
    $this->mock(EmailChannelProvider::class, fn ($provider) => $provider->shouldNotReceive('send'));
    $email = lifetimeCommunicationIntent($this->business, $this->client, 'refund-email', ['email' => $this->client->email])->messages->sole();
    $license->forceFill(['revoked_at' => now()->addMicrosecond()])->save();

    $suppressed = app(CommunicationDeliveryService::class)->deliver($email);
    expect($suppressed->status)->toBe('suppressed')->and($suppressed->suppression_reason)->toBe('plan_access_ended');
    expect(app(ClientEmailAllowance::class)->summary($license)['used'])->toBe(0);
});
