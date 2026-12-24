<?php

namespace Database\Seeders;

use App\Enums\Role as RoleName;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Built-in roles shared by every agency (tenant_id NULL). Safe to run again after adding permissions.
 * Runs on the platform connection because the web app role can only read roles.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    /** @var array<string, list<string>> */
    public const MATRIX = [
        'freelancers.view' => ['owner', 'admin', 'manager', 'staff', 'viewer'],
        'freelancers.manage' => ['owner', 'admin', 'manager', 'staff'],
        'clients.view' => ['owner', 'admin', 'manager', 'staff', 'viewer'],
        'clients.manage' => ['owner', 'admin', 'manager', 'staff'],
        'requests.view' => ['owner', 'admin', 'manager', 'staff', 'viewer'],
        'requests.manage' => ['owner', 'admin', 'manager', 'staff'],
        'assignments.manage' => ['owner', 'admin', 'manager', 'staff'],
        'timesheets.view' => ['owner', 'admin', 'manager', 'staff', 'viewer'],
        'timesheets.review' => ['owner', 'admin', 'manager'],
        'finance.view' => ['owner', 'admin', 'manager'],
        'finance.manage' => ['owner', 'admin'],
        'documents.view' => ['owner', 'admin', 'manager', 'staff'],
        'documents.manage' => ['owner', 'admin', 'manager', 'staff'],
        'documents.review' => ['owner', 'admin', 'manager', 'staff'],
        'notes.view' => ['owner', 'admin', 'manager', 'staff'],
        'notes.manage' => ['owner', 'admin', 'manager', 'staff'],
        'reports.view' => ['owner', 'admin', 'manager'],
        'users.manage' => ['owner', 'admin'],
        'settings.manage' => ['owner', 'admin'],
        'audit.view' => ['owner', 'admin'],
        'portal.use' => ['freelancer'],
    ];

    public function run(): void
    {
        $previous = DB::getDefaultConnection();
        DB::setDefaultConnection('pgsql_platform');

        try {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            setPermissionsTeamId(null);

            // Roles from the earlier seven-role set are folded into the standard ones.
            Role::query()->whereNull('tenant_id')->whereIn('name', ['recruiter', 'sales', 'finance'])->delete();

            foreach (RoleName::cases() as $role) {
                Role::query()->firstOrCreate(['name' => $role->value, 'guard_name' => 'web', 'tenant_id' => null]);
            }

            foreach (self::MATRIX as $permission => $roles) {
                Permission::query()->firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
            }

            foreach (RoleName::cases() as $roleName) {
                $role = Role::query()->whereNull('tenant_id')->where('name', $roleName->value)->firstOrFail();
                $role->syncPermissions(array_keys(array_filter(self::MATRIX, fn (array $roles) => in_array($roleName->value, $roles, true))));
            }

            app(PermissionRegistrar::class)->forgetCachedPermissions();
        } finally {
            DB::setDefaultConnection($previous);
        }
    }
}
