<?php

namespace App\Console\Commands\Billing;

use App\Domain\Billing\Models\AppSumoLicense;
use App\Domain\Billing\Services\AppSumoRedemption;
use App\Models\User;
use DomainException;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class InspectAppSumoLicense extends Command
{
    protected $signature = 'billing:appsumo-inspect {reference : Safe license reference shown in ClipperDesk} {--operator= : Verified platform billing administrator email}';

    protected $description = 'Look up AppSumo license status by its safe support reference.';

    public function handle(AppSumoRedemption $redemption): int
    {
        $reference = strtoupper(trim((string) $this->argument('reference')));
        $operator = User::query()->where('email', (string) $this->option('operator'))->first();
        if (! Str::isUlid($reference) || ! $operator) {
            $this->error('Provide a ClipperDesk license reference and your platform billing administrator email.');

            return self::INVALID;
        }

        try {
            $redemption->authorizeOperator($operator);
        } catch (DomainException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $license = AppSumoLicense::query()->where('public_id', $reference)->first();
        if (! $license) {
            $this->error('License reference not found.');

            return self::FAILURE;
        }

        $this->table(['License', 'Status', 'Claimed (UTC)', 'Revoked (UTC)'], [[
            $license->public_id,
            $license->revoked_at ? 'Revoked' : ($license->isActive() ? 'Active' : 'Unclaimed'),
            $license->claimed_at?->utc()->toDateTimeString() ?? '—',
            $license->revoked_at?->utc()->toDateTimeString() ?? '—',
        ]]);

        return self::SUCCESS;
    }
}
