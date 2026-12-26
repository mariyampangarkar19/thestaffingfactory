<?php

use App\Support\Database\RowLevelSecurity as Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Three rules the database now enforces itself:
 *  1. A link between two agency-owned records only works inside one agency: foreign keys include tenant_id.
 *  2. Work history cannot disappear: a shift with people on it, or an assignment with hours, cannot be deleted.
 *  3. The web app sees only its own row in tenants. Finding an agency from the address goes through lookup functions.
 */
return new class extends Migration
{
    /** table => [column => [parent, on delete]] */
    private const LINKS = [
        'freelancer_profiles' => ['approved_by' => ['users', 'null'], 'user_id' => ['users', 'null']],
        'freelancer_job_role' => ['freelancer_profile_id' => ['freelancer_profiles', 'cascade'], 'job_role_id' => ['job_roles', 'cascade']],
        'quiz_results' => ['freelancer_profile_id' => ['freelancer_profiles', 'cascade']],
        'freelancer_unavailabilities' => ['freelancer_profile_id' => ['freelancer_profiles', 'cascade'], 'created_by' => ['users', 'null']],
        'freelancer_evaluations' => ['freelancer_profile_id' => ['freelancer_profiles', 'cascade'], 'assignment_id' => ['assignments', 'null'], 'created_by' => ['users', 'null']],
        'clients' => ['account_manager_id' => ['users', 'null']],
        'client_contacts' => ['client_id' => ['clients', 'cascade']],
        'staff_requests' => ['client_id' => ['clients', 'restrict'], 'client_contact_id' => ['client_contacts', 'null'], 'assigned_to' => ['users', 'null'], 'created_by' => ['users', 'null']],
        'staff_request_positions' => ['staff_request_id' => ['staff_requests', 'cascade'], 'job_role_id' => ['job_roles', 'restrict']],
        'shifts' => ['staff_request_id' => ['staff_requests', 'cascade'], 'staff_request_position_id' => ['staff_request_positions', 'cascade']],
        'assignments' => ['shift_id' => ['shifts', 'keep'], 'freelancer_profile_id' => ['freelancer_profiles', 'restrict'], 'assigned_by' => ['users', 'null']],
        'timesheets' => ['assignment_id' => ['assignments', 'keep'], 'freelancer_profile_id' => ['freelancer_profiles', 'restrict'], 'reviewed_by' => ['users', 'null']],
        'pay_rates' => ['job_role_id' => ['job_roles', 'cascade'], 'client_id' => ['clients', 'cascade']],
        'payments' => ['freelancer_profile_id' => ['freelancer_profiles', 'restrict'], 'recorded_by' => ['users', 'null']],
        'payment_items' => ['payment_id' => ['payments', 'cascade'], 'timesheet_id' => ['timesheets', 'restrict']],
        'documents' => ['reviewed_by' => ['users', 'null'], 'uploaded_by' => ['users', 'null']],
        'notes' => ['created_by' => ['users', 'null']],
        'announcements' => ['created_by' => ['users', 'null']],
        'intake_submissions' => ['integration_key_id' => ['integration_keys', 'null']],
        'subscription_payments' => ['subscription_id' => ['subscriptions', 'cascade']],
    ];

    private const LOOKUPS = [
        'tenant_by_id(p_id uuid)' => 't.id = p_id',
        'tenant_by_slug(p_slug text)' => 't.slug = p_slug',
        // A verified domain, or the agency's own sub-domain of the platform.
        'tenant_by_host(p_host text, p_base text)' => 'exists (select 1 from public.tenant_domains d where d.tenant_id = t.id and d.domain = p_host'
            ." and (d.verified_at is not null or right(d.domain, length(p_base) + 1) = '.' || p_base))",
    ];

    public function up(): void
    {
        foreach ($this->parents() as $parent) {
            DB::statement("ALTER TABLE {$parent} ADD CONSTRAINT {$parent}_tenant_id_id_unique UNIQUE (tenant_id, id)");
        }

        foreach (self::LINKS as $table => $links) {
            foreach ($links as $column => [$parent, $rule]) {
                // "keep" is checked at the end of the statement, so removing a whole agency still works.
                $onDelete = ['cascade' => 'CASCADE', 'restrict' => 'RESTRICT', 'keep' => 'NO ACTION', 'null' => "SET NULL ({$column})"][$rule];
                DB::statement("ALTER TABLE {$table} DROP CONSTRAINT {$table}_{$column}_foreign, ADD CONSTRAINT {$table}_{$column}_foreign"
                    ." FOREIGN KEY (tenant_id, {$column}) REFERENCES {$parent} (tenant_id, id) ON DELETE {$onDelete}");
            }
        }

        // Not FORCEd: the lookup functions below run as the table owner and must see every agency.
        foreach (['tenants' => 'id', 'tenant_domains' => 'tenant_id'] as $table => $key) {
            DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            DB::statement("CREATE POLICY own_agency ON {$table} USING ({$key} = ".Rls::CURRENT_TENANT.')');
        }

        foreach (self::LOOKUPS as $signature => $condition) {
            DB::statement("CREATE FUNCTION {$signature} RETURNS SETOF public.tenants LANGUAGE sql STABLE SECURITY DEFINER"
                ." SET search_path = pg_catalog, pg_temp AS \$\$ SELECT t.* FROM public.tenants t WHERE {$condition} LIMIT 1 \$\$");
            DB::statement("REVOKE ALL ON FUNCTION {$signature} FROM PUBLIC");
            Rls::grantExecute($signature);
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::LOOKUPS) as $signature) {
            DB::statement("DROP FUNCTION {$signature}");
        }

        foreach (['tenants', 'tenant_domains'] as $table) {
            DB::statement("DROP POLICY own_agency ON {$table}");
            DB::statement("ALTER TABLE {$table} DISABLE ROW LEVEL SECURITY");
        }

        foreach (self::LINKS as $table => $links) {
            foreach ($links as $column => [$parent, $rule]) {
                $onDelete = ['cascade' => 'CASCADE', 'restrict' => 'RESTRICT', 'keep' => 'CASCADE', 'null' => 'SET NULL'][$rule];
                DB::statement("ALTER TABLE {$table} DROP CONSTRAINT {$table}_{$column}_foreign, ADD CONSTRAINT {$table}_{$column}_foreign"
                    ." FOREIGN KEY ({$column}) REFERENCES {$parent} (id) ON DELETE {$onDelete}");
            }
        }

        foreach ($this->parents() as $parent) {
            DB::statement("ALTER TABLE {$parent} DROP CONSTRAINT {$parent}_tenant_id_id_unique");
        }
    }

    /** @return list<string> */
    private function parents(): array
    {
        return array_values(array_unique(array_merge(...array_map(fn (array $links) => array_column($links, 0), array_values(self::LINKS)))));
    }
};
