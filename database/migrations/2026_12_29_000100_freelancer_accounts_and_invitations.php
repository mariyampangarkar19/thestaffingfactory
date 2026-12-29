<?php

use App\Support\Database\RowLevelSecurity as Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * One person, many workspaces.
 *  - accounts: a freelancer as a person: one email, one password, whatever number of agencies they work with.
 *  - users: a member of one workspace. For a freelancer it points at the account; workspace + member is their identity there.
 *  - Office staff keep their password on the member row, and an email can be active staff in one workspace only.
 *  - workspace_invitations: how a freelancer gets in. The email is confirmed with a one-time code.
 */
return new class extends Migration
{
    private const CURRENT_ACCOUNT = "NULLIF(current_setting('app.account_id', true), '')::uuid";

    private const FUNCTIONS = [
        // Only the id: used after the person has proved they own the email.
        'account_id_by_email(p_email text)' => ['uuid', 'SELECT a.id FROM public.accounts a WHERE a.email = lower(p_email)'],
        // The workspaces one account can switch between.
        'account_workspaces(p_account uuid)' => ['TABLE (slug varchar, name varchar)',
            "SELECT t.slug, t.name FROM public.users u JOIN public.tenants t ON t.id = u.tenant_id
             WHERE u.account_id = p_account AND u.deactivated_at IS NULL AND t.status = 'active' ORDER BY lower(t.name)", ],
        'staff_email_in_use(p_email text)' => ['boolean',
            "SELECT EXISTS (SELECT 1 FROM public.users u WHERE lower(u.email) = lower(p_email) AND u.member_type = 'staff' AND u.deactivated_at IS NULL)"],
    ];

    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('email')->unique();
            $table->string('first_name');
            $table->string('last_name')->default('');
            $table->string('phone', 32)->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->timestamp('email_verified_at')->nullable();
            $table->timestamps();
        });
        DB::statement('ALTER TABLE accounts ADD CONSTRAINT accounts_email_lowercase CHECK (email = lower(email))');

        Schema::table('users', function (Blueprint $table) {
            $table->string('member_type', 20)->default('staff');
            $table->foreignUuid('account_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamp('deactivated_at')->nullable();
            $table->string('password')->nullable()->change();
            $table->unique(['tenant_id', 'account_id']);
            $table->index('account_id');
        });

        $this->seeingEveryAgency($this->fillAccounts(...));

        Rls::allowOnly('users', 'member_type', ['staff', 'freelancer']);
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_login_check CHECK (CASE WHEN member_type = 'freelancer'"
            .' THEN account_id IS NOT NULL AND password IS NULL ELSE account_id IS NULL AND password IS NOT NULL END)');
        DB::statement("CREATE UNIQUE INDEX users_staff_email_one_workspace ON users (lower(email)) WHERE member_type = 'staff' AND deactivated_at IS NULL");

        // A workspace sees the accounts of its own members. Only the person themselves can create or change an account.
        DB::statement('ALTER TABLE accounts ENABLE ROW LEVEL SECURITY');
        DB::statement('CREATE POLICY account_read ON accounts FOR SELECT USING (id = '.self::CURRENT_ACCOUNT
            .' OR EXISTS (SELECT 1 FROM users u WHERE u.account_id = accounts.id))');
        DB::statement('CREATE POLICY account_insert ON accounts FOR INSERT WITH CHECK (id = '.self::CURRENT_ACCOUNT.')');
        DB::statement('CREATE POLICY account_update ON accounts FOR UPDATE USING (id = '.self::CURRENT_ACCOUNT.')');
        Rls::grantToApp('accounts', 'SELECT, INSERT, UPDATE');
        Rls::grantToPlatform('accounts');

        // The functions below run as the table owner, who is otherwise held to one agency like everyone else.
        DB::statement('CREATE POLICY owner_lookup ON users FOR SELECT TO CURRENT_USER USING (true)');

        // OR REPLACE: migrate:fresh drops tables but leaves functions behind.
        foreach (self::FUNCTIONS as $signature => [$returns, $body]) {
            DB::statement("CREATE OR REPLACE FUNCTION {$signature} RETURNS {$returns} LANGUAGE sql STABLE SECURITY DEFINER"
                ." SET search_path = pg_catalog, pg_temp AS \$\$ {$body} \$\$");
            DB::statement("REVOKE ALL ON FUNCTION {$signature} FROM PUBLIC");
            Rls::grantExecute($signature);
        }

        Schema::create('workspace_invitations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->uuid('freelancer_profile_id')->nullable(); // set when the person is already in the agency's list
            $table->uuid('invited_by')->nullable();
            $table->string('token_hash', 64)->unique();
            $table->timestamp('sent_at');
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->string('code_hash')->nullable();           // one-time code that proves the email
            $table->timestamp('code_sent_at')->nullable();
            $table->unsignedSmallInteger('code_attempts')->default(0);
            $table->timestamps();
        });
        DB::statement('ALTER TABLE workspace_invitations'
            .' ADD CONSTRAINT workspace_invitations_profile_foreign FOREIGN KEY (tenant_id, freelancer_profile_id) REFERENCES freelancer_profiles (tenant_id, id) ON DELETE CASCADE,'
            .' ADD CONSTRAINT workspace_invitations_invited_by_foreign FOREIGN KEY (tenant_id, invited_by) REFERENCES users (tenant_id, id) ON DELETE SET NULL (invited_by)');
        DB::statement('CREATE UNIQUE INDEX workspace_invitations_one_open ON workspace_invitations (tenant_id, email) WHERE accepted_at IS NULL');
        Rls::tenantTable('workspace_invitations');
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_invitations');

        foreach (array_keys(self::FUNCTIONS) as $signature) {
            DB::statement("DROP FUNCTION {$signature}");
        }

        DB::statement('DROP POLICY owner_lookup ON users');
        DB::statement('DROP POLICY account_read ON accounts'); // it refers to users.account_id
        DB::statement('DROP INDEX users_staff_email_one_workspace');
        DB::statement('ALTER TABLE users DROP CONSTRAINT users_login_check, DROP CONSTRAINT users_member_type_check');

        $this->seeingEveryAgency(fn () => DB::statement(
            'UPDATE users u SET password = a.password, remember_token = a.remember_token FROM accounts a WHERE a.id = u.account_id'
        ));

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['tenant_id', 'account_id']);
            $table->dropConstrainedForeignId('account_id');
            $table->dropColumn(['member_type', 'deactivated_at']);
            $table->string('password')->nullable(false)->change();
        });
        Schema::dropIfExists('accounts');
    }

    /** Existing freelancer logins become accounts. The same email in several agencies becomes one account. */
    private function fillAccounts(): void
    {
        $withRole = fn (string $condition) => DB::table('users')->whereExists(fn ($q) => $q->from('model_has_roles as m')
            ->join('roles as r', 'r.id', '=', 'm.role_id')->whereColumn('m.model_id', 'users.id')->where('m.model_type', 'user')->whereRaw($condition));

        // The password they used last is the one they keep.
        $logins = $withRole("r.name = 'freelancer'")->orderByRaw('last_login_at desc nulls last')->orderByDesc('updated_at')->get();

        foreach ($logins->groupBy(fn ($user) => Str::lower($user->email)) as $email => $members) {
            $latest = $members->first();
            [$first, $last] = array_pad(explode(' ', trim($latest->name), 2), 2, '');
            $id = (string) Str::uuid7();

            DB::table('accounts')->insert([
                'id' => $id, 'email' => $email, 'first_name' => $first, 'last_name' => $last, 'phone' => $latest->phone,
                'password' => $latest->password, 'remember_token' => $latest->remember_token,
                'email_verified_at' => $members->max('email_verified_at'), 'created_at' => $members->min('created_at'), 'updated_at' => now(),
            ]);
            DB::table('users')->whereIn('id', $members->pluck('id'))
                ->update(['member_type' => 'freelancer', 'account_id' => $id, 'password' => null, 'remember_token' => null]);
        }

        // Staff whose access was removed earlier have no role left.
        DB::table('users')->where('member_type', 'staff')
            ->whereNotIn('id', $withRole('true')->select('users.id'))->update(['deactivated_at' => now()]);

        // An email that is staff in several workspaces stays active in the one used last.
        DB::table('users')->where('member_type', 'staff')->whereNull('deactivated_at')
            ->orderByRaw('last_login_at desc nulls last')->orderByDesc('updated_at')->get()
            ->groupBy(fn ($user) => Str::lower($user->email))
            ->each(fn ($members) => DB::table('users')->whereIn('id', $members->skip(1)->pluck('id'))->update(['deactivated_at' => now()]));
    }

    /** Forced row-level security also hides rows from the migration itself; lift it only while the data is moved. */
    private function seeingEveryAgency(Closure $work): void
    {
        $tables = ['users', 'model_has_roles', 'roles'];

        foreach ($tables as $table) {
            DB::statement("ALTER TABLE {$table} NO FORCE ROW LEVEL SECURITY");
        }
        $work();
        foreach ($tables as $table) {
            DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
        }
    }
};
