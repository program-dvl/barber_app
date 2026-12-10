<?php

use App\Domain\Billing\Models\AppSumoLicense;
use App\Domain\Billing\Models\BillingPlan;
use App\Domain\Billing\Models\BusinessSubscription;
use App\Domain\Billing\Services\AppSumoRedemption;
use App\Domain\PlatformAccess\Enums\PlatformRole;
use App\Domain\PlatformAccess\Enums\StarterRole;
use App\Domain\PlatformAccess\Models\AuditEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config([
        'billing.appsumo.redemption_enabled' => true,
        'billing.appsumo.max_issued_codes' => 3,
        'billing.appsumo.monthly_client_emails' => 1000,
    ]);
    $path = realpath(sys_get_temp_dir()).'/appsumo-'.Str::ulid();
    mkdir($path, 0700);
    $this->originalStorage = $this->app->storagePath();
    $this->app->useStoragePath($path);
    $this->operator = User::factory()->create();
    $this->operator->platformRoleAssignments()->create(['role' => PlatformRole::Administrator, 'reason' => 'AppSumo test.']);
});

afterEach(function (): void {
    $path = $this->app->storagePath();
    $this->app->useStoragePath($this->originalStorage);
    File::deleteDirectory($path);
});

it('issues a unique, private AppSumo CSV and caps cumulative issuance without replacing existing exports', function (): void {
    $args = ['count' => 2, 'output' => 'first.csv', '--operator' => $this->operator->email];
    $this->artisan('billing:appsumo-issue', $args)->assertSuccessful();
    $file = storage_path('app/private/appsumo/first.csv');
    $codes = file($file, FILE_IGNORE_NEW_LINES);
    expect($codes)->toHaveCount(2);
    expect(array_unique($codes))->toBe($codes);
    expect(fileperms($file) & 0777)->toBe(0600);
    expect(AppSumoLicense::first()->monthly_email_limit)->toBe(1000);

    foreach ($codes as $code) {
        $license = AppSumoLicense::where('code_digest', hash('sha256', $code))->firstOrFail();
        expect($license->toJson())->not->toContain($code, $license->code_digest);
        expect(AuditEvent::all()->toJson())->not->toContain($code, $license->code_digest);
    }

    $this->artisan('billing:appsumo-issue', $args)->expectsOutputToContain('Existing export files are never overwritten')->assertFailed();
    $this->artisan('billing:appsumo-issue', [...$args, 'output' => 'too-many.csv'])
        ->expectsOutputToContain('approved total code inventory')->assertFailed();
    expect(file($file, FILE_IGNORE_NEW_LINES))->toBe($codes);
    expect(file_exists(storage_path('app/private/appsumo/too-many.csv')))->toBeFalse();
    expect(AppSumoLicense::count())->toBe(2);

    config(['billing.appsumo.monthly_client_emails' => 750]);
    $this->artisan('billing:appsumo-issue', [...$args, 'count' => 1, 'output' => 'final.csv'])->assertSuccessful();
    expect(AppSumoLicense::orderBy('id')->pluck('monthly_email_limit')->all())->toBe([1000, 1000, 750]);
});

it('only lets verified platform billing administrators operate, with an explicit production write flag', function (): void {
    [$owner] = createTenantMembership(StarterRole::Owner);
    $args = ['count' => 1, 'output' => 'restricted.csv', '--operator' => $owner->email];
    $this->artisan('billing:appsumo-issue', $args)->expectsOutputToContain('verified platform billing administrator')->assertFailed();
    $this->app['env'] = 'production';
    $this->artisan('billing:appsumo-issue', [...$args, '--operator' => $this->operator->email])
        ->expectsOutputToContain('Production issuance requires --force')->assertFailed();
    $this->artisan('billing:appsumo-refunds', ['csv' => 'unused.csv', '--operator' => $this->operator->email, '--apply' => true])
        ->expectsOutputToContain('Applying production refunds requires --force')->assertFailed();
    expect(AppSumoLicense::count())->toBe(0);
});

it('previews and reconciles official refunds idempotently before and after claims while preserving Stripe access', function (): void {
    [$owner, $business] = createTenantMembership(StarterRole::Owner);
    $subscription = BusinessSubscription::create([
        'business_id' => $business->id,
        'billing_plan_id' => BillingPlan::where('code', 'pro')->firstOrFail()->id,
        'provider' => 'stripe',
        'provider_customer_id' => 'cus_appsumo_ops',
        'provider_subscription_id' => 'sub_appsumo_ops',
        'status' => 'active',
        'restriction_level' => 'none',
    ])->refresh();
    $redemption = app(AppSumoRedemption::class);
    $redemption->issue(2, $this->operator, function (array $codes) use (&$issued): void {
        $issued = $codes;
    });
    [$unclaimed, $claimed] = $issued;
    $fingerprint = $redemption->codeFingerprint($claimed);
    $license = $redemption->claim($fingerprint, $business, $owner);
    expect($redemption->claim($fingerprint, $business, $owner)->id)->toBe($license->id);

    $report = storage_path('refunds.csv');
    file_put_contents($report, "\xEF\xBB\xBFRefund Reason,Redemption Code\n\"Buyer request, confirmed\",{$claimed}\nConfirmed,{$unclaimed}\nDuplicate,".strtolower($claimed)."\n");
    $args = ['csv' => $report, '--column' => 'Redemption Code', '--reference' => 'appsumo-test-2026-12-10', '--operator' => $this->operator->email];
    $this->artisan('billing:appsumo-refunds', $args)->expectsOutput('Would revoke 2 licenses. 0 already revoked.')->assertSuccessful();
    expect($redemption->activeFor($business)?->id)->toBe($license->id);
    config(['billing.appsumo.redemption_enabled' => false]);
    expect($redemption->activeFor($business)?->id)->toBe($license->id);

    $this->artisan('billing:appsumo-refunds', $args + ['--apply' => true])->expectsOutput('Revoked 2 licenses. 0 already revoked.')->assertSuccessful();
    $this->artisan('billing:appsumo-refunds', $args + ['--apply' => true])->expectsOutput('Revoked 0 licenses. 2 already revoked.')->assertSuccessful();
    config(['billing.appsumo.redemption_enabled' => true]);
    expect($redemption->activeFor($business))->toBeNull();
    expect($redemption->issuedFor($business)?->id)->toBe($license->id);
    expect($redemption->isAvailable($redemption->codeFingerprint($unclaimed)))->toBeFalse();
    expect(fn () => $redemption->claim($fingerprint, $business, $owner))->toThrow(ValidationException::class);
    expect($subscription->fresh()->getAttributes())->toBe($subscription->getAttributes());
    expect(AuditEvent::where('action', 'billing.appsumo.claimed')->count())->toBe(1);
    expect(AuditEvent::where('action', 'billing.appsumo.refunded')->count())->toBe(2);
    expect(AuditEvent::where('action', 'billing.appsumo.refunded')->where('business_id', $business->id)->firstOrFail()->after['report_reference'])->toBe('appsumo-test-2026-12-10');
    expect(AuditEvent::all()->toJson())->not->toContain($claimed, $unclaimed, $fingerprint);
    $this->artisan('billing:appsumo-inspect', ['reference' => $license->public_id, '--operator' => $this->operator->email])
        ->expectsOutputToContain('Revoked')->assertSuccessful();
});

it('never applies a partial refund report with malformed or unknown codes', function (): void {
    $redemption = app(AppSumoRedemption::class);
    $redemption->issue(1, $this->operator, function (array $codes) use (&$issued): void {
        $issued = $codes[0];
    });
    $report = storage_path('invalid.csv');
    $args = ['csv' => $report, '--reference' => 'appsumo-test-2026-12-10', '--operator' => $this->operator->email, '--apply' => true];

    file_put_contents($report, "Code\n{$issued}\ninvalid\n");
    $this->artisan('billing:appsumo-refunds', $args)->expectsOutputToContain('invalid row at row 3')->assertFailed();
    file_put_contents($report, "Code\n{$issued}\nCDSOLO-".str_repeat('F', 32)."\n");
    $this->artisan('billing:appsumo-refunds', $args)->expectsOutputToContain('do not belong to this installation')->assertFailed();
    expect(AppSumoLicense::firstOrFail()->revoked_at)->toBeNull();
    expect(AuditEvent::where('action', 'billing.appsumo.refunded')->exists())->toBeFalse();
});

it('rolls back issuance and audit evidence when the private export fails', function (): void {
    $redemption = app(AppSumoRedemption::class);
    expect(fn () => $redemption->issue(1, $this->operator, fn () => throw new DomainException('Export failed.')))
        ->toThrow(DomainException::class, 'Export failed.');
    expect(AppSumoLicense::count())->toBe(0);
    expect(AuditEvent::where('action', 'billing.appsumo.issued')->exists())->toBeFalse();
});
