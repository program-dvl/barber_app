<?php

use App\Mail\DemoVerificationMail;
use App\Mail\SalesEnquiryMail;
use App\Models\DemoVerification;
use App\Models\SalesEnquiry;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);
beforeEach(function () {
    Mail::fake();
    foreach (['ip:127.0.0.1', 'email:demo@example.test'] as $key) {
        RateLimiter::clear('demo-code:'.hash('sha256', $key));
    }
});
function demoDetails(): array
{
    return ['name' => 'Demo Owner', 'email' => 'demo@example.test', 'business' => 'Example Fitness', 'message' => 'Explore bookings', 'availability' => 'Afternoons, India time', 'website' => ''];
}
function demoCode(): string
{
    return Mail::sent(DemoVerificationMail::class)->last()->code;
}

it('renders an indexable demo page with private session headers and sitemap entry', function () {
    config(['inertia.ssr.enabled' => false]);
    $response = $this->get('/book-demo')->assertOk()->assertSee('Less juggling. More flow.');
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    $this->get('/sitemap.xml')->assertSee(route('marketing.live-demo'));
});
it('requires verification before creating a lead and delivers a verified request once', function () {
    $this->get('/book-demo');
    $this->postJson('/book-demo/code', demoDetails())->assertOk();
    expect(SalesEnquiry::count())->toBe(0);
    $challenge = DemoVerification::first();
    expect($challenge->getRawOriginal('payload'))->not->toContain('demo@example.test');
    expect(Hash::check(demoCode(), $challenge->code_hash))->toBeTrue();
    $this->postJson('/book-demo/verify', ['code' => demoCode()])->assertOk()->assertJson(['verified' => true]);
    $this->postJson('/book-demo/verify', ['code' => demoCode()])->assertOk();
    expect(SalesEnquiry::count())->toBe(1)->and($challenge->fresh()->payload)->toBeNull();
    Mail::assertSent(SalesEnquiryMail::class, fn ($mail) => $mail->hasTo('sales@clipperdesk.com') && $mail->hasBcc('dhaval.prajapati333@gmail.com') && str_contains($mail->enquiry->message, 'email verified'));
    expect(Mail::sent(SalesEnquiryMail::class)->count())->toBe(1);
});
it('rejects wrong codes and locks further verification after five attempts', function () {
    $this->get('/book-demo');
    $this->postJson('/book-demo/code', demoDetails());
    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/book-demo/verify', ['code' => '000000'])->assertUnprocessable();
    }
    $this->postJson('/book-demo/verify', ['code' => demoCode()])->assertUnprocessable()->assertJson(['restart' => true]);
    expect(SalesEnquiry::count())->toBe(0);
});
it('expires codes and invalidates old codes after a resend', function () {
    $this->get('/book-demo');
    $this->postJson('/book-demo/code', demoDetails());
    $old = demoCode();
    $this->travel(11)->minutes();
    $this->postJson('/book-demo/verify', ['code' => $old])->assertUnprocessable();
    $this->postJson('/book-demo/code', demoDetails())->assertOk();
    $this->postJson('/book-demo/verify', ['code' => $old])->assertUnprocessable();
    $this->postJson('/book-demo/verify', ['code' => demoCode()])->assertOk();
});
it('enforces resend cooldown and binds challenges to the original browser session', function () {
    $this->get('/book-demo');
    $this->postJson('/book-demo/code', demoDetails())->assertOk();
    $code = demoCode();
    $this->postJson('/book-demo/code', demoDetails())->assertStatus(429)->assertHeader('Retry-After');
    $this->withSession(['live_demo_id' => (string) Str::uuid()])->postJson('/book-demo/verify', ['code' => $code])->assertUnprocessable();
    expect(SalesEnquiry::count())->toBe(0);
});
it('retains verified requests after sales mail failure without resending', function () {
    $this->get('/book-demo');
    $this->postJson('/book-demo/code', demoDetails());
    $code = demoCode();
    Mail::swap(Mockery::mock(Mailer::class));
    Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('offline'));
    $this->postJson('/book-demo/verify', ['code' => $code])->assertOk()->assertJson(['delayed' => true]);
    $this->postJson('/book-demo/verify', ['code' => $code])->assertOk()->assertJson(['delayed' => true]);
    expect(SalesEnquiry::count())->toBe(1);
});
it('retains an existing code when sending its replacement fails', function () {
    $this->get('/book-demo');
    $this->postJson('/book-demo/code', demoDetails());
    $code = demoCode();
    $this->travel(61)->seconds();
    Mail::swap(Mockery::mock(Mailer::class));
    Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('offline'));
    $this->postJson('/book-demo/code', demoDetails())->assertStatus(503);
    expect(Hash::check($code, DemoVerification::first()->code_hash))->toBeTrue();
});
it('rejects bot and malformed requests without sending email', function () {
    $this->get('/book-demo');
    $this->postJson('/book-demo/code', [...demoDetails(), 'email' => 'invalid', 'website' => 'spam'])->assertUnprocessable();
    $this->postJson('/book-demo/verify', ['code' => '123'])->assertUnprocessable();
    Mail::assertNothingSent();
});

it('restores pending details and confirmed receipts after refresh', function () {
    config(['inertia.ssr.enabled' => false]);
    $this->get('/book-demo');
    $this->postJson('/book-demo/code', demoDetails())->assertHeader('Cache-Control', 'no-store, private');
    $this->get('/book-demo')->assertInertia(fn ($page) => $page->where('pending.details.email', 'demo@example.test'));
    $this->postJson('/book-demo/verify', ['code' => demoCode()])->assertOk();
    $this->get('/book-demo')->assertInertia(fn ($page) => $page->where('receipt.delayed', false)->where('pending', null));
});

it('prunes abandoned details without removing verified receipts or active codes', function () {
    $old = DemoVerification::create(['id' => (string) Str::uuid(), 'payload' => demoDetails()]);
    $old->forceFill(['updated_at' => now()->subDays(2)])->save();
    $active = DemoVerification::create(['id' => (string) Str::uuid(), 'payload' => demoDetails()]);
    $verified = DemoVerification::create(['id' => (string) Str::uuid(), 'verified_at' => now()->subDays(2)]);
    $verified->forceFill(['updated_at' => now()->subDays(2)])->save();
    $this->artisan('sales:prune-demo-codes')->assertSuccessful();
    expect($old->fresh())->toBeNull()->and($active->fresh())->not->toBeNull()->and($verified->fresh())->not->toBeNull();
});

it('clears pending details and invalidates its code without bypassing the resend cooldown', function () {
    $this->get('/book-demo');
    $this->postJson('/book-demo/code', demoDetails())->assertOk();
    $id = DemoVerification::first()->id;
    $oldCode = demoCode();
    $this->postJson('/book-demo/reset')->assertOk()->assertJson(['reset' => true])
        ->assertJsonPath('retry_after', fn ($wait) => $wait > 0 && $wait <= 60);
    $item = DemoVerification::findOrFail($id);
    expect($item->payload)->toBeNull()->and($item->code_hash)->toBeNull()->and($item->expires_at)->toBeNull();
    $this->postJson('/book-demo/verify', ['code' => $oldCode])->assertUnprocessable();
    $this->postJson('/book-demo/code', demoDetails())->assertStatus(429);
    $this->get('/book-demo')->assertInertia(fn ($page) => $page->where('pending', null)->where('receipt', null));
    expect(SalesEnquiry::count())->toBe(0);
});
it('starts a new request after completion while preserving the verified enquiry', function () {
    $this->get('/book-demo');
    $this->postJson('/book-demo/code', demoDetails())->assertOk();
    $id = DemoVerification::first()->id;
    $this->postJson('/book-demo/verify', ['code' => demoCode()])->assertOk();
    $this->postJson('/book-demo/reset')->assertOk()->assertJson(['reset' => true]);
    expect(SalesEnquiry::where('reference', $id)->count())->toBe(1)
        ->and(DemoVerification::findOrFail($id)->verified_at)->not->toBeNull();
    $this->get('/book-demo')->assertInertia(fn ($page) => $page->where('pending', null)->where('receipt', null));
    $this->postJson('/book-demo/code', demoDetails())->assertOk();
    expect(DemoVerification::count())->toBe(2)->and(SalesEnquiry::count())->toBe(1);
});
it('only clears the current browsers pending verification', function () {
    $this->get('/book-demo');
    $this->postJson('/book-demo/code', demoDetails())->assertOk();
    $original = DemoVerification::first();
    $this->withSession(['live_demo_id' => (string) Str::uuid()])->postJson('/book-demo/reset')->assertOk();
    expect($original->fresh()->code_hash)->not->toBeNull()->and($original->fresh()->payload['email'])->toBe('demo@example.test');
});
