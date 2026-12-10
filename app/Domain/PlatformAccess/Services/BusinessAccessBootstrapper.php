<?php

namespace App\Domain\PlatformAccess\Services;

use App\Domain\PlatformAccess\Enums\PermissionName;
use App\Domain\PlatformAccess\Enums\StarterRole;
use App\Domain\PlatformAccess\Models\Business;
use App\Domain\PlatformAccess\Models\BusinessPermission;
use App\Domain\PlatformAccess\Models\BusinessRole;
use Spatie\Permission\PermissionRegistrar;

class BusinessAccessBootstrapper
{
    /** @return array<string, list<PermissionName>> */
    public static function matrix(): array
    {
        return [
            StarterRole::Owner->value => PermissionName::cases(),
            StarterRole::Manager->value => [
                PermissionName::CalendarViewAll,
                PermissionName::AppointmentsManageAll,
                PermissionName::WalkInsManage,
                PermissionName::ScheduleOverride,
                PermissionName::ClientContactView,
                PermissionName::ClientView,
                PermissionName::ClientManage,
                PermissionName::ClientNotesManage,
                PermissionName::ClientMerge,
                PermissionName::ClientFormsManage,
                PermissionName::ClientPrivacyManage,
                PermissionName::SensitiveNotesView,
                PermissionName::ClientAttachmentsView,
                PermissionName::AppointmentDelete,
                PermissionName::DiscountApply,
                PermissionName::CheckoutManage,
                PermissionName::RefundIssue,
                PermissionName::CashCloseManage,
                PermissionName::RevenueView,
                PermissionName::CommissionsViewAll,
                PermissionName::InventoryManage,
                PermissionName::SettingsManage,
                PermissionName::StaffManage,
                PermissionName::AuditView,
                PermissionName::ExportCreate,
            ],
            StarterRole::Receptionist->value => [
                PermissionName::CalendarViewAll,
                PermissionName::AppointmentsManageAll,
                PermissionName::WalkInsManage,
                PermissionName::ClientContactView,
                PermissionName::ClientView,
                PermissionName::ClientManage,
                PermissionName::ClientNotesManage,
                PermissionName::ClientFormsManage,
                PermissionName::ClientAttachmentsView,
                PermissionName::CheckoutManage,
            ],
            StarterRole::BarberStylist->value => [
                PermissionName::CalendarViewOwn,
                PermissionName::AppointmentsManageOwn,
                PermissionName::ClientContactView,
                PermissionName::ClientView,
                PermissionName::ClientNotesManage,
                PermissionName::ClientFormsManage,
                PermissionName::CommissionsViewOwn,
            ],
            StarterRole::Accountant->value => [
                PermissionName::RevenueView,
                PermissionName::CashCloseManage,
                PermissionName::CommissionsViewAll,
                PermissionName::AuditView,
                PermissionName::ExportCreate,
            ],
        ];
    }

    public function bootstrap(Business $business): void
    {
        $registrar = app(PermissionRegistrar::class);
        $previousBusinessId = $registrar->getPermissionsTeamId();
        $registrar->forgetCachedPermissions();
        setPermissionsTeamId($business->getKey());

        try {
            $names = array_column(PermissionName::cases(), 'value');
            $permissionQuery = BusinessPermission::query()->where('guard_name', 'web')->whereIn('name', $names);
            $permissions = (clone $permissionQuery)->get()->keyBy('name');
            $missing = array_diff($names, $permissions->keys()->all());
            if ($missing) {
                sort($missing);
                $now = now();
                BusinessPermission::query()->insertOrIgnore(array_map(static fn (string $name): array => [
                    'name' => $name, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now,
                ], $missing));
                // A concurrent first signup may have inserted the rows after
                // our snapshot. Use a current read before granting its roles.
                $permissions = $permissionQuery->sharedLock()->get()->keyBy('name');
            }

            foreach (self::matrix() as $roleName => $rolePermissions) {
                $role = BusinessRole::query()->firstOrCreate([
                    'business_id' => $business->getKey(),
                    'name' => $roleName,
                    'guard_name' => 'web',
                ]);

                $role->syncPermissions(array_map(
                    fn (PermissionName $permission) => $permissions->get($permission->value),
                    $rolePermissions
                ));
            }

            $connection = $business->getConnection();
            if ($connection->transactionLevel() > 0) {
                // Another request can rebuild the shared role graph before
                // these grants are visible on its database connection.
                $connection->afterCommit(static fn () => $registrar->forgetCachedPermissions());
            }
        } finally {
            setPermissionsTeamId($previousBusinessId);
            $registrar->forgetCachedPermissions();
        }
    }
}
