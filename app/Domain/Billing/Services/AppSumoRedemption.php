<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Models\AppSumoLicense;
use App\Domain\PlatformAccess\Enums\PlatformCapability;
use App\Domain\PlatformAccess\Enums\StarterRole;
use App\Domain\PlatformAccess\Models\Business;
use App\Domain\PlatformAccess\Models\Membership;
use App\Domain\PlatformAccess\Services\MembershipAccessManager;
use App\Domain\PlatformAccess\Services\PlatformAuthorizer;
use App\Models\User;
use App\Support\Audit\AuditWriter;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AppSumoRedemption
{
    private const PREFIX = 'CDSOLO-';

    public function __construct(
        private readonly MembershipAccessManager $memberships,
        private readonly PlatformAuthorizer $platform,
        private readonly AuditWriter $audit,
    ) {}

    public function codeFingerprint(string $code): ?string
    {
        $code = strtoupper(trim($code));

        // The codes have 128 random bits; a digest can be compared without storing the bearer secret.
        return preg_match('/\A'.self::PREFIX.'[0-9A-F]{32}\z/', $code) ? hash('sha256', $code) : null;
    }

    public function isAvailable(string $fingerprint): bool
    {
        return config('billing.appsumo.redemption_enabled')
            && AppSumoLicense::query()->where('code_digest', $fingerprint)->whereNull('business_id')->whereNull('revoked_at')->exists();
    }

    public function issuedFor(Business $business): ?AppSumoLicense
    {
        return AppSumoLicense::query()->where('business_id', $business->getKey())->first();
    }

    public function activeFor(Business $business): ?AppSumoLicense
    {
        $license = $this->issuedFor($business);

        return $license?->isActive() ? $license : null;
    }

    public function claim(string $fingerprint, Business $business, User $verifiedOwner): AppSumoLicense
    {
        return DB::transaction(function () use ($fingerprint, $business, $verifiedOwner): AppSumoLicense {
            $lockedBusiness = Business::query()->lockForUpdate()->findOrFail($business->getKey());
            $owner = Membership::query()->forBusiness($lockedBusiness)->active()->where('user_id', $verifiedOwner->getKey())->first();

            if (! $verifiedOwner->hasVerifiedEmail() || ! $lockedBusiness->isActive()
                || ! $owner || ! $this->memberships->hasRole($owner, StarterRole::Owner->value)) {
                $this->cannotClaim();
            }

            $license = AppSumoLicense::query()->where('code_digest', $fingerprint)->lockForUpdate()->first();
            if (! $license || $license->revoked_at) {
                $this->cannotClaim();
            }

            if ($license->isActive() && (int) $license->business_id === (int) $lockedBusiness->getKey()
                && (int) $license->claimed_by_user_id === (int) $verifiedOwner->getKey()) {
                return $license;
            }

            if (! config('billing.appsumo.redemption_enabled') || $license->business_id !== null || $this->issuedFor($lockedBusiness)) {
                $this->cannotClaim();
            }

            $license->forceFill([
                'business_id' => $lockedBusiness->getKey(),
                'claimed_by_user_id' => $verifiedOwner->getKey(),
                'claimed_at' => now(),
            ])->save();

            $this->audit->write(
                action: 'billing.appsumo.claimed',
                business: $lockedBusiness,
                actor: $verifiedOwner,
                target: $license,
                after: ['license_reference' => $license->public_id],
            );

            return $license;
        }, 3);
    }

    /** @param callable(list<string>): void $writeCodes Writes the private export before the transaction commits. */
    public function issue(int $count, User $operator, callable $writeCodes): string
    {
        $this->authorizeOperator($operator);
        $cap = (int) config('billing.appsumo.max_issued_codes', 50);
        $emailLimit = (int) config('billing.appsumo.monthly_client_emails', 1000);
        if ($count < 1 || $count > 1000 || $cap < 1 || $emailLimit < 1) {
            throw new DomainException('Choose a valid batch size and check the approved total and email limits.');
        }

        return DB::transaction(function () use ($count, $cap, $emailLimit, $operator, $writeCodes): string {
            DB::table('appsumo_inventory')->where('id', 1)->lockForUpdate()->firstOrFail();
            if (AppSumoLicense::query()->count() + $count > $cap) {
                throw new DomainException('This batch would exceed the approved total code inventory.');
            }

            $batch = (string) Str::ulid();
            $codes = [];
            for ($i = 0; $i < $count; $i++) {
                $code = self::PREFIX.strtoupper(bin2hex(random_bytes(16)));
                AppSumoLicense::query()->create([
                    'code_digest' => $this->codeFingerprint($code),
                    'batch_reference' => $batch,
                    'monthly_email_limit' => $emailLimit,
                ]);
                $codes[] = $code;
            }

            $this->audit->write(
                action: 'billing.appsumo.issued',
                actor: $operator,
                after: ['batch_reference' => $batch, 'count' => $count, 'monthly_email_limit' => $emailLimit],
                source: 'appsumo_operations',
            );

            $writeCodes($codes);

            return $batch;
        });
    }

    /** @param list<string> $fingerprints @return array{new: int, already_revoked: int} */
    public function reconcileRefunds(array $fingerprints, string $reference, User $operator, bool $apply): array
    {
        $this->authorizeOperator($operator);
        if (! preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]{1,79}\z/', $reference) || $this->codeFingerprint($reference)) {
            throw new DomainException('Use an AppSumo report reference, without a customer code or contact details.');
        }

        $fingerprints = array_values(array_unique($fingerprints));
        if (count($fingerprints) > 1000) {
            throw new DomainException('Use a refund report containing at most 1,000 codes.');
        }

        return DB::transaction(function () use ($fingerprints, $operator, $reference, $apply): array {
            $query = AppSumoLicense::query()->whereIn('code_digest', $fingerprints)->orderBy('id');
            $bindings = (clone $query)->pluck('business_id', 'id');
            if ($bindings->count() !== count($fingerprints)) {
                throw new DomainException('The report includes codes that do not belong to this installation. No changes were made.');
            }

            // Claims and downstream business writes take the business lock first.
            $businesses = $apply
                ? Business::query()->whereKey($bindings->filter()->unique()->values()->all())->orderBy('id')->lockForUpdate()->get()->keyBy('id')
                : collect();
            $licenses = $query->when($apply, fn ($q) => $q->lockForUpdate())->get();
            if ($apply && $licenses->pluck('business_id', 'id')->all() !== $bindings->all()) {
                throw new DomainException('A code was claimed while the report was being applied. Run the same report again.');
            }

            $new = 0;
            foreach ($licenses as $license) {
                if ($license->revoked_at !== null) {
                    continue;
                }

                $new++;
                if ($apply) {
                    $license->forceFill(['revoked_at' => now()])->save();
                    $this->audit->write(
                        action: 'billing.appsumo.refunded',
                        business: $businesses->get($license->business_id),
                        actor: $operator,
                        target: $license,
                        reason: 'Confirmed AppSumo refund.',
                        after: ['license_reference' => $license->public_id, 'report_reference' => $reference],
                        source: 'appsumo_operations',
                    );
                }
            }

            return ['new' => $new, 'already_revoked' => $licenses->count() - $new];
        }, 3);
    }

    public function authorizeOperator(User $operator): void
    {
        if (! $operator->hasVerifiedEmail() || ! $this->platform->allows($operator, PlatformCapability::BillingManage)) {
            throw new DomainException('A verified platform billing administrator is required.');
        }
    }

    private function cannotClaim(): never
    {
        throw ValidationException::withMessages([
            'appsumo_code' => 'We couldn’t redeem this code. Copy it from your AppSumo purchase or contact ClipperDesk support.',
        ]);
    }
}
