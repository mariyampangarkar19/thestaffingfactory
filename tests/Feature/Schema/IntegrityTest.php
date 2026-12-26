<?php

namespace Tests\Feature\Schema;

use App\Actions\Scheduling\AssignFreelancerToShift;
use App\Actions\Scheduling\UpdateShift;
use App\Exceptions\DomainRuleViolation;
use App\Models\Assignment;
use App\Models\Client;
use App\Models\FreelancerProfile;
use App\Models\JobRole;
use App\Models\Shift;
use App\Models\StaffRequest;
use App\Models\Tenant;
use App\Models\User;
use App\Support\ReferenceGenerator;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Data must stay correct even when a screen is wrong or two people act at the same moment.
 */
class IntegrityTest extends TestCase
{
    private Tenant $tenant;

    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = $this->createTenant('alpha');
        $this->operator = $this->createUser($this->tenant, 'staff');
        app(TenantContext::class)->set($this->tenant);
    }

    private function shift(string $from, string $to): Shift
    {
        $role = JobRole::query()->firstOrCreate(['slug' => 'waiter'], ['name_en' => 'Waiter', 'name_fr' => 'Serveur']);
        $client = Client::query()->firstOrCreate(['company_name' => 'Hotel']);
        $request = StaffRequest::query()->firstOrCreate(['reference' => 'REQ-T'], ['client_id' => $client->id, 'title' => 'Dinner', 'channel' => 'manual']);
        $position = $request->positions()->firstOrCreate(['job_role_id' => $role->id], ['quantity' => 2, 'pay_rate' => 1500]);

        return Shift::query()->create([
            'staff_request_id' => $request->id, 'staff_request_position_id' => $position->id,
            'starts_at' => $from, 'ends_at' => $to, 'headcount' => 2,
        ]);
    }

    private function freelancer(): FreelancerProfile
    {
        return FreelancerProfile::query()->create(['first_name' => 'Awa', 'last_name' => 'M', 'status' => 'approved']);
    }

    private function databaseRefuses(string $sqlState, Closure $action): void
    {
        try {
            DB::transaction($action);
        } catch (QueryException $e) {
            $this->assertSame($sqlState, $e->getCode());

            return;
        }

        $this->fail('The database should have refused this.');
    }

    public function test_every_link_between_agency_records_includes_the_agency(): void
    {
        $loose = DB::connection('pgsql_owner')->select("
            select c.conname from pg_constraint c
            where c.contype = 'f' and array_length(c.conkey, 1) = 1
              and c.confrelid::regclass::text not in ('tenants', 'roles') -- built-in roles are shared by all agencies
              and exists (select 1 from pg_attribute a where a.attrelid = c.conrelid and a.attname = 'tenant_id')
              and exists (select 1 from pg_attribute a where a.attrelid = c.confrelid and a.attname = 'tenant_id')
        ");

        $this->assertSame([], array_column($loose, 'conname'));
    }

    public function test_a_record_cannot_point_at_another_agencys_record(): void
    {
        $theirs = app(TenantContext::class)->run($this->createTenant('beta'), fn () => Client::query()->create(['company_name' => 'Theirs']));
        $contact = fn (string $clientId) => DB::table('client_contacts')->insert(['id' => (string) Str::uuid7(), 'client_id' => $clientId, 'name' => 'X']);

        $contact(Client::query()->create(['company_name' => 'Ours'])->id);
        $this->databaseRefuses('23503', fn () => $contact($theirs->id));
    }

    public function test_removing_a_user_only_empties_the_link_to_them(): void
    {
        $client = Client::query()->create(['company_name' => 'Ours']);
        $client->forceFill(['account_manager_id' => $this->operator->id])->save();

        DB::table('users')->where('id', $this->operator->id)->delete();

        $this->assertNull($client->refresh()->account_manager_id);
        $this->assertSame($this->tenant->id, $client->tenant_id);
    }

    public function test_booking_waits_while_someone_else_is_booking_the_same_person(): void
    {
        $shift = $this->shift('2027-01-05 17:00', '2027-01-05 23:00');
        $awa = $this->freelancer();

        // Another operator, on a second connection, is in the middle of booking Awa.
        $other = DB::connection('pgsql_platform');
        $other->beginTransaction();
        $other->table('freelancer_profiles')->where('id', $awa->id)->lockForUpdate()->first();

        try {
            $this->databaseRefuses('55P03', function () use ($shift, $awa): void {
                DB::statement("set local lock_timeout = '200ms'");
                app(AssignFreelancerToShift::class)->handle($shift, $awa, $this->operator);
            });
        } finally {
            $other->rollBack();
        }

        app(AssignFreelancerToShift::class)->handle($shift, $awa, $this->operator);
        $this->expectException(DomainRuleViolation::class);
        app(AssignFreelancerToShift::class)->handle($this->shift('2027-01-05 20:00', '2027-01-06 02:00'), $awa, $this->operator);
    }

    public function test_moving_a_shift_cannot_double_book_the_people_on_it(): void
    {
        $evening = $this->shift('2027-01-05 17:00', '2027-01-05 23:00');
        $morning = $this->shift('2027-01-05 08:00', '2027-01-05 12:00');
        $awa = $this->freelancer();
        app(AssignFreelancerToShift::class)->handle($evening, $awa, $this->operator);
        app(AssignFreelancerToShift::class)->handle($morning, $awa, $this->operator);

        $move = fn (string $end) => app(UpdateShift::class)->handle($morning->refresh(), ['ends_at' => $end]);
        $move('2027-01-05 13:00');
        $this->assertSame('13:00', $morning->refresh()->ends_at->format('H:i'));

        try {
            $move('2027-01-05 18:00');
            $this->fail('Awa would be on two shifts at once.');
        } catch (DomainRuleViolation) {
            $this->assertSame('13:00', $morning->refresh()->ends_at->format('H:i'));
        }
    }

    public function test_work_history_cannot_be_deleted_but_unused_records_can(): void
    {
        $shift = $this->shift('2027-01-05 17:00', '2027-01-05 23:00');
        $position = $shift->position;
        $this->assertTrue($this->operator->can('delete', $position));

        $assignment = app(AssignFreelancerToShift::class)->handle($shift, $this->freelancer(), $this->operator);

        $this->assertFalse($this->operator->can('delete', $position));
        $this->assertFalse($this->operator->can('delete', $shift));
        $this->databaseRefuses('23503', fn () => $shift->delete());
        $this->databaseRefuses('23503', fn () => $position->delete());
        $this->assertTrue(Assignment::query()->whereKey($assignment->id)->exists());

        DB::table('assignments')->delete();
        $position->delete();
        $this->assertFalse(Shift::query()->whereKey($shift->id)->exists());
    }

    public function test_numbering_continues_after_9999(): void
    {
        $client = Client::query()->create(['company_name' => 'Hotel']);
        $year = now()->format('Y');
        foreach (['9999', '10000'] as $n) {
            StaffRequest::query()->create(['client_id' => $client->id, 'reference' => "REQ-{$year}-{$n}", 'title' => 'X', 'channel' => 'manual']);
        }

        $this->assertSame("REQ-{$year}-10001", DB::transaction(fn () => app(ReferenceGenerator::class)->next('REQ', 'staff_requests')));
    }

    public function test_the_web_app_sees_only_its_own_agency(): void
    {
        $this->createTenant('beta');

        $this->assertSame(['alpha'], DB::table('tenants')->pluck('slug')->all());
        $this->assertSame(['alpha.staffing.test'], DB::table('tenant_domains')->pluck('domain')->all());

        app(TenantContext::class)->clear();
        $this->assertSame(0, DB::table('tenants')->count());
        $this->assertSame('beta', Tenant::lookupBySlug('beta')?->slug);
        $this->assertSame('beta', Tenant::lookupByHost('beta.staffing.test')?->slug);
        $this->assertNull(Tenant::lookupByHost('nobody.staffing.test'));
    }
}
