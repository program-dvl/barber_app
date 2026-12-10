<?php

namespace Tests\Feature\Billing;

use App\Domain\Billing\Enums\RestrictionLevel;
use App\Domain\Billing\Enums\SubscriptionStatus;
use App\Domain\Billing\Models\AppSumoLicense;
use App\Domain\Billing\Models\BillingPlanPrice;
use App\Domain\Billing\Models\BusinessSubscription;
use App\Domain\Billing\Models\OwnerRegistrationIntent;
use App\Domain\Billing\Services\AppSumoRedemption;
use App\Domain\PlatformAccess\Enums\StarterRole;
use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use App\Notifications\WelcomeNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class AppSumoRedemptionJourneyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['billing.appsumo.redemption_enabled' => true]);
        Notification::fake();
    }

    public function test_dedicated_route_is_private_and_switch_defaults_to_hidden_when_off(): void
    {
        $this->get(route('appsumo.redeem'))
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertInertia(fn (Assert $page) => $page->component('Auth/AppSumoRedemption')->where('mode', 'register')->where('activated', null));

        config(['billing.appsumo.redemption_enabled' => false]);
        $this->get(route('appsumo.redeem'))->assertNotFound();
        $this->postJson(route('appsumo.redeem.store'), $this->details('anything'))->assertNotFound();
        $this->assertDatabaseCount('appsumo_licenses', 0);
    }

    public function test_purchase_creates_one_solo_workspace_only_after_the_signed_email_link(): void
    {
        [$code, $license] = $this->issued();

        $this->postJson(route('appsumo.redeem.store'), $this->details(strtolower($code)))
            ->assertCreated()->assertExactJson(['redirect' => route('appsumo.redeem')]);

        $user = User::query()->where('email', 'solo@example.test')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertNull($license->fresh()->claimed_at);
        $this->assertDatabaseCount('businesses', 0);
        Notification::assertSentTo($user, VerifyEmailNotification::class, function ($notification) use ($user) {
            $this->assertStringContainsString('activate ClipperDesk with your AppSumo code', implode(' ', $notification->toMail($user)->introLines));

            return true;
        });
        $this->get(route('appsumo.redeem'))->assertInertia(fn (Assert $page) => $page->where('mode', 'verify')->where('delivery', 'sent')->where('activated', null));
        $this->get($this->verificationLink($user, false))->assertRedirect(route('appsumo.redeem'));
        $this->get(route('appsumo.redeem'))->assertInertia(fn (Assert $page) => $page->where('mode', 'verify')->where('delivery', 'unusable'));
        $this->assertDatabaseCount('businesses', 0);

        $url = $this->verificationLink($user);
        $this->get($url)->assertRedirect(route('appsumo.redeem'));
        $this->get($url)->assertRedirect(route('appsumo.redeem'));
        $business = $license->fresh()->business;
        $subscription = $business->subscription()->firstOrFail();
        $this->assertSame($user->id, $license->fresh()->claimed_by_user_id);
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->assertDatabaseCount('businesses', 1);
        $this->assertDatabaseCount('memberships', 1);
        $this->assertDatabaseCount('locations', 1);
        $this->assertSame(SubscriptionStatus::Restricted, $subscription->status);
        $this->assertSame(RestrictionLevel::ReadOnly, $subscription->restriction_level);
        $this->assertNull($subscription->trial_started_at);
        $this->assertNull($subscription->trial_ends_at);
        $this->assertNull($subscription->provider_subscription_id);
        $this->assertDatabaseCount('billing_invoices', 0);
        $this->assertDatabaseMissing('audit_events', ['action' => 'subscription.trial.started']);
        Notification::assertNotSentTo($user, WelcomeNotification::class);

        $this->get(route('appsumo.redeem'))->assertInertia(fn (Assert $page) => $page->where('mode', 'active')
            ->where('activated.business', $business->name)
            ->where('activated.newWorkspace', true)
            ->where('activated.setupUrl', route('business.configuration.show', $business))
            ->where('activated.reference', $license->public_id));
        $this->get(route('business.configuration.show', $business))->assertOk();

        $license->fresh()->forceFill(['revoked_at' => now()])->save();
        $this->get(route('appsumo.redeem'))->assertInertia(fn (Assert $page) => $page->where('mode', 'revoked')->where('activated.reference', $license->public_id));
    }

    public function test_refund_before_verification_preserves_account_without_grant_or_trial_and_can_accept_replacement(): void
    {
        [$code, $refundedLicense] = $this->issued();
        [$replacementCode, $replacement] = $this->issued();
        $this->postJson(route('appsumo.redeem.store'), $this->details($code))->assertCreated();
        $user = User::query()->firstOrFail();
        $refundedLicense->forceFill(['revoked_at' => now()])->save();

        $this->get($this->verificationLink($user))->assertRedirect(route('appsumo.redeem'));
        $this->assertDatabaseCount('businesses', 0);
        $this->assertDatabaseCount('business_subscriptions', 0);
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->get(route('dashboard'))->assertRedirect(route('appsumo.redeem'));
        $this->get(route('appsumo.redeem'))->assertInertia(fn (Assert $page) => $page->where('mode', 'recover')->where('savedCodeAvailable', false)->where('activated', null));

        $this->postJson(route('appsumo.redeem.store'), ['appsumo_code' => $code])->assertUnprocessable()->assertJsonValidationErrors('appsumo_code');
        $this->postJson(route('appsumo.redeem.store'), ['appsumo_code' => $replacementCode])->assertOk();
        $this->assertSame($user->id, $replacement->fresh()->claimed_by_user_id);
        $this->assertNull($refundedLicense->fresh()->claimed_at);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('businesses', 1);
    }

    public function test_malformed_code_and_regular_registration_cannot_claim_a_license(): void
    {
        [$code, $license] = $this->issued();
        $this->from(route('appsumo.redeem'))->post(route('appsumo.redeem.store'), $this->details('fake-invalid-credential'))
            ->assertSessionHasErrors('appsumo_code')->assertSessionMissing('_old_input.appsumo_code');
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);

        $this->post('/register', $this->details($code))->assertRedirect(route('verification.notice'));
        $user = User::query()->firstOrFail();
        $this->get($this->verificationLink($user))->assertRedirect();
        $this->assertNull($license->fresh()->claimed_at);
        $this->assertFalse(OwnerRegistrationIntent::query()->firstOrFail()->isAppSumo());
        $this->assertSame(SubscriptionStatus::Trialing, BusinessSubscription::query()->firstOrFail()->status);
    }

    public function test_one_code_cannot_create_a_second_workspace_if_two_buyers_start_before_verification(): void
    {
        [$code, $license] = $this->issued();
        $this->postJson(route('appsumo.redeem.store'), $this->details($code))->assertCreated();
        $first = User::query()->firstOrFail();
        $this->post('/logout');

        $this->postJson(route('appsumo.redeem.store'), array_replace($this->details($code), ['email' => 'other-buyer@example.test']))->assertCreated();
        $second = User::query()->where('email', 'other-buyer@example.test')->firstOrFail();
        $this->get($this->verificationLink($first))->assertForbidden();

        $this->actingAs($first)->get($this->verificationLink($first))->assertRedirect(route('appsumo.redeem'));
        $this->actingAs($second)->get($this->verificationLink($second))->assertRedirect(route('appsumo.redeem'));
        $this->get(route('appsumo.redeem'))->assertInertia(fn (Assert $page) => $page->where('mode', 'recover')->where('activated', null));
        $this->assertSame($first->id, $license->fresh()->claimed_by_user_id);
        $this->assertDatabaseCount('businesses', 1);
        $this->assertDatabaseCount('business_subscriptions', 1);
    }

    public function test_existing_owner_selects_their_business_and_duplicate_posts_do_not_change_paid_billing(): void
    {
        [$owner, $business] = createTenantMembership(StarterRole::Owner);
        [, $other] = createTenantMembership(StarterRole::Owner);
        [$staff] = createTenantMembership(StarterRole::Receptionist);
        $subscription = activateTestSubscription($business);
        $price = BillingPlanPrice::query()->create([
            'billing_plan_id' => $subscription->billing_plan_id, 'currency' => 'USD', 'billing_interval' => 'monthly',
            'provider' => 'stripe', 'provider_price_id' => 'price_appsumo_compatibility', 'amount_minor' => 2900,
            'effective_from' => now()->subDay(), 'is_active' => true,
        ]);
        $subscription->update(['billing_plan_price_id' => $price->id]);
        $subscriptionBefore = $subscription->refresh()->getAttributes();
        [$code, $license] = $this->issued();

        $this->actingAs($staff)->postJson(route('appsumo.redeem.store'), ['appsumo_code' => $code, 'business' => $business->public_id])
            ->assertUnprocessable()->assertJsonValidationErrors('business');
        $this->actingAs($owner)->postJson(route('appsumo.redeem.store'), ['appsumo_code' => $code, 'business' => $other->public_id])
            ->assertUnprocessable()->assertJsonValidationErrors('business');
        $this->get(route('appsumo.redeem'))->assertInertia(fn (Assert $page) => $page->where('mode', 'existing')
            ->has('workspaces', 1)->where('workspaces.0.publicId', $business->public_id));

        $payload = ['appsumo_code' => $code, 'business' => $business->public_id];
        $this->postJson(route('appsumo.redeem.store'), $payload)->assertOk();
        $this->postJson(route('appsumo.redeem.store'), $payload)->assertOk();
        $this->assertSame($business->id, $license->fresh()->business_id);
        $this->assertSame($subscriptionBefore, $business->subscription()->firstOrFail()->getAttributes());
        $this->assertDatabaseCount('businesses', 3);
        $this->assertDatabaseHas('audit_events', ['action' => 'billing.appsumo.claimed', 'business_id' => $business->id]);
        $this->assertDatabaseCount('appsumo_licenses', 1);
    }

    public function test_sign_in_and_existing_verification_return_to_the_dedicated_redemption_journey(): void
    {
        $this->post('/register', array_diff_key($this->details('unused'), ['appsumo_code' => true]))->assertRedirect(route('verification.notice'));
        $user = User::query()->firstOrFail();
        $this->post('/logout');

        $this->get(route('appsumo.sign-in'))->assertRedirect(route('login'));
        $this->post('/login', ['email' => $user->email, 'password' => 'test-password'])->assertRedirect(route('appsumo.redeem'));
        $this->get(route('appsumo.redeem'))->assertInertia(fn (Assert $page) => $page->where('mode', 'verify'));
        $this->get($this->verificationLink($user))->assertRedirect(route('appsumo.redeem'));
        $this->get(route('appsumo.redeem'))->assertInertia(fn (Assert $page) => $page->where('mode', 'existing')->has('workspaces', 1));
        $this->assertDatabaseCount('businesses', 1);
    }

    public function test_email_outage_preserves_account_and_resend_obeys_server_wait(): void
    {
        Notification::shouldReceive('send')->once()->andThrow(new TransportException('Internal mail service problem'));
        [$code, $license] = $this->issued();
        $this->postJson(route('appsumo.redeem.store'), $this->details($code))->assertCreated();
        $this->assertAuthenticated();
        $this->assertNull($license->fresh()->claimed_at);
        $this->get(route('appsumo.redeem'))->assertInertia(fn (Assert $page) => $page->where('mode', 'verify')->where('delivery', 'failed'));
        $this->postJson(route('appsumo.resend'))->assertTooManyRequests()->assertHeader('Retry-After');
        $this->travel(61)->seconds();
        Notification::fake();
        $this->postJson(route('appsumo.resend'))->assertOk()->assertJson(['sent' => true]);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('businesses', 0);
    }

    private function issued(): array
    {
        $code = 'CDSOLO-'.strtoupper(bin2hex(random_bytes(16)));
        $license = AppSumoLicense::query()->create([
            'code_digest' => app(AppSumoRedemption::class)->codeFingerprint($code),
            'batch_reference' => (string) Str::ulid(),
            'monthly_email_limit' => 1000,
        ]);

        return [$code, $license];
    }

    private function details(string $code): array
    {
        return [
            'appsumo_code' => $code, 'name' => 'Solo Owner', 'business_name' => 'Solo Studio',
            'email' => 'solo@example.test', 'password' => 'test-password', 'password_confirmation' => 'test-password', 'terms' => true,
        ];
    }

    private function verificationLink(User $user, bool $legitimate = true): string
    {
        return URL::temporarySignedRoute('verification.verify', now()->addMinutes($legitimate ? 60 : -5), ['id' => $user->id, 'hash' => sha1($user->email)]);
    }
}
