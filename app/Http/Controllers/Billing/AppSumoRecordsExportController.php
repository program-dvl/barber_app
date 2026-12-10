<?php

namespace App\Http\Controllers\Billing;

use App\Domain\Billing\Services\AppSumoRedemption;
use App\Domain\Billing\Services\EffectiveBusinessAccess;
use App\Domain\BusinessConfiguration\Models\Service;
use App\Domain\ClientRecords\Models\Client;
use App\Domain\ClientRecords\Models\ClientNote;
use App\Domain\PlatformAccess\Enums\PermissionName;
use App\Domain\PlatformAccess\Enums\StarterRole;
use App\Domain\PlatformAccess\Models\Business;
use App\Domain\PlatformAccess\Models\Membership;
use App\Domain\PlatformAccess\Services\MembershipAccessManager;
use App\Domain\SchedulingOperations\Models\Appointment;
use App\Domain\SchedulingOperations\Models\AppointmentServiceLine;
use App\Support\Audit\AuditWriter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AppSumoRecordsExportController
{
    public function __invoke(
        Request $request,
        Business $business,
        MembershipAccessManager $memberships,
        AppSumoRedemption $redemption,
        EffectiveBusinessAccess $access,
        AuditWriter $audit,
    ): StreamedResponse {
        $membership = $this->eligibleOwner($request, $business, $memberships);
        abort_unless($membership, 403);

        $license = $redemption->issuedFor($business);
        abort_unless($license, 404);
        $subscription = $business->subscription()->first();
        abort_unless($subscription && $access->exportAvailable($business, $subscription), 410);

        $includeSensitive = $memberships->allows($membership, PermissionName::SensitiveNotesView);
        $audit->write('billing.appsumo.records_export_requested', $business, actor: $request->user(), target: $license, metadata: [
            'format' => 'solo_core_records_v1',
            'sensitive_client_notes_allowed' => $includeSensitive,
        ]);

        return response()->streamDownload(function () use ($business, $includeSensitive): void {
            $clients = Client::query()->forBusiness($business)->whereNull('anonymized_at');
            $appointments = Appointment::query()->forBusiness($business);
            $clientIdentity = fn ($query) => $query->forBusiness($business)->whereNull('anonymized_at')->select('id', 'public_id');

            echo substr($this->json([
                'format' => 'clipperdesk_solo_core_records_v1',
                'exported_at' => now()->utc()->toIso8601String(),
                'business' => $business->only(['public_id', 'name', 'business_type', 'country_code', 'locale', 'currency_code', 'time_zone', 'booking_slug']),
            ]), 0, -1);

            $this->section('locations', $business->locations()->getQuery()->select('id', 'public_id', 'name', 'time_zone', 'status'),
                fn ($row): array => $row->only(['public_id', 'name', 'time_zone', 'status']));
            $this->section('services', Service::query()->forBusiness($business)->select('id', 'public_id', 'name', 'duration_minutes', 'is_active'),
                fn (Service $row): array => $row->only(['public_id', 'name', 'duration_minutes', 'is_active']));
            $this->section('clients', $clients->select('id', 'public_id', 'name', 'email', 'mobile', 'status'),
                fn (Client $row): array => $row->only(['public_id', 'name', 'email', 'mobile', 'status']));
            $this->section('client_notes', ClientNote::query()->forBusiness($business)
                ->whereIn('client_id', Client::query()->forBusiness($business)->whereNull('anonymized_at')->select('id'))
                ->whereIn('visibility', $includeSensitive ? ['standard', 'sensitive'] : ['standard'])
                ->with(['client' => $clientIdentity])->select('id', 'client_id', 'kind', 'visibility', 'content', 'is_important', 'created_at'),
                fn (ClientNote $row): array => [
                    'client_public_id' => $row->client?->public_id,
                    ...$row->only(['kind', 'visibility', 'content', 'is_important', 'created_at']),
                ]);
            $this->section('appointments', $appointments->with([
                'client' => $clientIdentity,
                'location' => fn ($query) => $query->forBusiness($business)->select('id', 'public_id'),
            ])->select('id', 'public_id', 'location_id', 'client_id', 'status', 'starts_at_utc', 'ends_at_utc', 'time_zone'),
                fn (Appointment $row): array => [
                    ...$row->only(['public_id', 'status', 'time_zone']),
                    'location_public_id' => $row->location?->public_id,
                    'client_public_id' => $row->client?->public_id,
                    'starts_at_utc' => $row->starts_at_utc->utc()->toIso8601String(),
                    'ends_at_utc' => $row->ends_at_utc->utc()->toIso8601String(),
                ]);
            $this->section('appointment_services', AppointmentServiceLine::query()->forBusiness($business)
                ->with(['appointment' => fn ($query) => $query->forBusiness($business)->select('id', 'public_id')])
                ->select('id', 'appointment_id', 'sequence', 'name', 'bookable_minutes'),
                fn (AppointmentServiceLine $row): array => [
                    'appointment_public_id' => $row->appointment?->public_id,
                    ...$row->only(['sequence', 'name', 'bookable_minutes']),
                ]);

            echo '}';
        }, 'clipperdesk-solo-records.json', ['Content-Type' => 'application/json; charset=utf-8', 'Cache-Control' => 'private, no-store']);
    }

    public function canDownload(Request $request, Business $business, MembershipAccessManager $memberships): bool
    {
        return $this->eligibleOwner($request, $business, $memberships) !== null;
    }

    private function eligibleOwner(Request $request, Business $business, MembershipAccessManager $memberships): ?Membership
    {
        $user = $request->user();
        if (! $user?->hasVerifiedEmail() || ! $request->hasSession()
            || $request->session()->has('support_access_session_id') || $request->session()->has('support_access_session_token')) {
            return null;
        }

        $membership = $user->memberships()->forBusiness($business)->active()->with('business')->first();
        if (! $membership?->isActive() || ! $memberships->hasRole($membership, StarterRole::Owner->value)) {
            return null;
        }

        foreach ([PermissionName::BillingManage, PermissionName::CalendarViewAll, PermissionName::ClientView, PermissionName::ClientContactView] as $permission) {
            if (! $memberships->allows($membership, $permission)) {
                return null;
            }
        }

        return $membership;
    }

    private function section(string $name, Builder $query, callable $map): void
    {
        echo ','.$this->json($name).':[';
        $upperId = (clone $query)->max('id');
        $first = true;
        foreach ($query->where('id', '<=', $upperId ?? 0)->lazyById(200) as $row) {
            echo ($first ? '' : ',').$this->json($map($row));
            $first = false;
        }
        echo ']';
    }

    private function json(mixed $data): string
    {
        return json_encode($data, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
