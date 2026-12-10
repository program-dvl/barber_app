<?php

namespace App\Domain\Communications\Services;

use App\Domain\Billing\Models\AppSumoLicense;
use App\Domain\Communications\Models\CommunicationMessage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class ClientEmailAllowance
{
    /** Call in the delivery transaction while the message is locked. */
    public function reserve(AppSumoLicense $license, CommunicationMessage $message): bool
    {
        $license = AppSumoLicense::query()->where('business_id', $message->business_id)
            ->lockForUpdate()->find($license->id);
        if (! $license?->isActive() || $license->monthly_email_limit < 1) {
            return false;
        }

        $usage = DB::table('appsumo_client_email_usage')->where('appsumo_license_id', $license->id);
        if ((clone $usage)->where('communication_message_id', $message->id)->lockForUpdate()->first(['id'])) {
            return true;
        }

        $month = $this->monthStart()->toDateString();
        // Read the committed limit boundary after locking the license. A normal
        // count could still use an older MySQL repeatable-read snapshot.
        if ($usage->where('month_started_on', $month)->orderBy('id')->offset($license->monthly_email_limit - 1)->lockForUpdate()->first(['id'])) {
            return false;
        }

        DB::table('appsumo_client_email_usage')->insert([
            'appsumo_license_id' => $license->id,
            'communication_message_id' => $message->id,
            'month_started_on' => $month,
            'created_at' => now(),
        ]);

        return true;
    }

    /** @return array{used: int, limit: int, resets_at: string} */
    public function summary(AppSumoLicense $license): array
    {
        $month = $this->monthStart();

        return [
            'used' => DB::table('appsumo_client_email_usage')->where('appsumo_license_id', $license->id)
                ->where('month_started_on', $month->toDateString())->count(),
            'limit' => $license->monthly_email_limit,
            'resets_at' => $month->addMonth()->toIso8601String(),
        ];
    }

    public function hasSpaceFor(AppSumoLicense $license, ?CommunicationMessage $message = null): bool
    {
        if ($message && DB::table('appsumo_client_email_usage')->where('appsumo_license_id', $license->id)
            ->where('communication_message_id', $message->id)->exists()) {
            return true;
        }

        return $this->summary($license)['used'] < $license->monthly_email_limit;
    }

    private function monthStart(): CarbonImmutable
    {
        return now('UTC')->toImmutable()->startOfMonth();
    }
}
