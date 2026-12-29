<?php

namespace Tests\Feature\Screens;

use App\Filament\Portal\Pages\MyAssignments;
use App\Models\Announcement;
use App\Models\Assignment;
use App\Models\Client;
use App\Models\FreelancerProfile;
use App\Models\JobRole;
use App\Models\Payment;
use App\Models\Shift;
use App\Models\StaffRequest;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Loads every CRM and portal screen against the demo agency, in both languages, and checks who is let in.
 */
class DemoScreensTest extends TestCase
{
    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->tenant = Tenant::lookupBySlug(DemoSeeder::SLUG);
    }

    private function signIn(string $email, string $locale = 'en'): static
    {
        $user = $this->inAgency(function () use ($email, $locale) {
            $user = User::query()->where('email', $email)->firstOrFail();
            // Staff must have two-step sign-in set up before the CRM opens.
            $user->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP', 'locale' => $locale])->save();

            return $user;
        });

        Auth::forgetGuards(); // each sign-in is a new browser session, not the previous test user

        $this->flushSession();

        return $user->account_id !== null
            ? $this->withSession([Auth::guard('portal')->getName() => $user->account_id])
            : $this->withSession([Auth::guard('web')->getName() => $user->id, 'password_hash_web' => $user->password]);
    }

    private function inAgency(callable $callback): mixed
    {
        return app(TenantContext::class)->run($this->tenant, $callback);
    }

    /** @return list<string> */
    private function crmPaths(): array
    {
        return $this->inAgency(fn () => [
            'crm',
            'crm/freelancer-profiles',
            'crm/freelancer-profiles/create',
            'crm/freelancer-profiles/'.FreelancerProfile::query()->where('email', 'freelancer@demo.test')->value('id'),
            'crm/freelancer-profiles/'.FreelancerProfile::query()->value('id').'/edit',
            'crm/clients',
            'crm/clients/create',
            'crm/clients/'.Client::query()->value('id'),
            'crm/clients/'.Client::query()->value('id').'/edit',
            'crm/staff-requests',
            'crm/staff-requests/create',
            'crm/staff-requests/'.StaffRequest::query()->value('id'),
            'crm/staff-requests/'.StaffRequest::query()->value('id').'/edit',
            'crm/shifts',
            'crm/shifts/'.Shift::query()->value('id'),
            'crm/calendar',
            'crm/timesheets',
            'crm/payments',
            'crm/payments/'.Payment::query()->value('id'),
            'crm/job-roles',
            'crm/job-roles/create',
            'crm/job-roles/'.JobRole::query()->value('id').'/edit',
            'crm/team',
            'crm/announcements',
            'crm/announcements/create',
            'crm/announcements/'.Announcement::query()->value('id').'/edit',
            'crm/documents',
            'crm/invitations',
            'crm/reports',
        ]);
    }

    private const PORTAL_PATHS = ['portal', 'portal/assignments', 'portal/calendar', 'portal/timesheets', 'portal/payments', 'portal/documents', 'portal/profile'];

    #[DataProvider('locales')]
    public function test_owner_can_open_every_crm_screen(string $locale): void
    {
        foreach ($this->crmPaths() as $path) {
            $response = $this->signIn('owner@demo.test', $locale)->get($this->tenantUrl($this->tenant, $path));
            $this->assertSame(200, $response->status(), "{$path} [{$locale}] returned {$response->status()}: ".substr(strip_tags((string) $response->exception?->getMessage()), 0, 600));
        }
    }

    #[DataProvider('locales')]
    public function test_freelancer_can_open_every_portal_screen(string $locale): void
    {
        foreach (self::PORTAL_PATHS as $path) {
            $response = $this->signIn('freelancer@demo.test', $locale)->get($this->tenantUrl($this->tenant, $path));
            $this->assertSame(200, $response->status(), "{$path} [{$locale}] returned {$response->status()}: ".substr(strip_tags((string) $response->exception?->getMessage()), 0, 600));
        }
    }

    /** @return array<string, array{string}> */
    public static function locales(): array
    {
        return ['English' => ['en'], 'French' => ['fr']];
    }

    public function test_freelancer_is_refused_on_every_crm_screen_and_staff_on_the_portal(): void
    {
        foreach ($this->crmPaths() as $path) {
            $this->signIn('freelancer@demo.test')->get($this->tenantUrl($this->tenant, $path))->assertRedirect($this->url('crm/login'));
        }

        $this->signIn('owner@demo.test')->get($this->tenantUrl($this->tenant, 'portal'))->assertRedirect($this->url('portal/login'));
    }

    public function test_roles_only_reach_the_modules_they_are_given(): void
    {
        $open = fn (string $email, string $path) => $this->signIn($email)->get($this->tenantUrl($this->tenant, $path))->status();

        // Staff: freelancers, customers and requests, not money, team or reports.
        $this->assertSame(200, $open('staff@demo.test', 'crm/clients'));
        $this->assertSame(200, $open('staff@demo.test', 'crm/freelancer-profiles'));
        $this->assertSame(403, $open('staff@demo.test', 'crm/payments'));
        $this->assertSame(403, $open('staff@demo.test', 'crm/team'));
        $this->assertSame(403, $open('staff@demo.test', 'crm/reports'));

        // Admin: everything an owner sees, including payments, reports and team.
        $this->assertSame(200, $open('admin@demo.test', 'crm/payments'));
        $this->assertSame(200, $open('admin@demo.test', 'crm/reports'));
        $this->assertSame(200, $open('admin@demo.test', 'crm/team'));

        // Read only: can look at freelancers, cannot open the create form.
        $this->assertSame(200, $open('viewer@demo.test', 'crm/freelancer-profiles'));
        $this->assertSame(403, $open('viewer@demo.test', 'crm/freelancer-profiles/create'));

        // Managers do not manage the team.
        $this->assertSame(403, $open('manager@demo.test', 'crm/team'));
    }

    public function test_owner_dashboard_says_what_needs_doing_today(): void
    {
        $this->signIn('owner@demo.test')->get($this->url('crm'))->assertOk()
            ->assertSee('Needs your attention')
            ->assertSee('upcoming shifts still need people')
            ->assertSee('new staffing requests')
            ->assertSee('new freelancer registrations')
            ->assertSee('payments waiting to be sent')
            ->assertSee('New staffing request');
    }

    public function test_read_only_user_gets_no_jobs_and_no_shortcuts(): void
    {
        $this->signIn('viewer@demo.test')->get($this->url('crm'))->assertOk()
            ->assertSee('All caught up')
            ->assertDontSee('New staffing request')
            ->assertDontSee('payments waiting to be sent');
    }

    public function test_freelancer_home_shows_the_next_shift_and_the_hours_to_submit(): void
    {
        $this->signIn('freelancer@demo.test')->get($this->url('portal'))->assertOk()
            ->assertSee('Your next shift')
            ->assertSee('Palais des Congrès, Yaoundé')
            ->assertSee('is waiting for your hours');
    }

    public function test_freelancer_opens_own_assignment_and_nobody_elses(): void
    {
        [$mine, $request, $other] = $this->inAgency(function () {
            $me = FreelancerProfile::query()->where('email', 'freelancer@demo.test')->value('id');
            $mine = Assignment::query()->with('shift.staffRequest')->where('freelancer_profile_id', $me)->firstOrFail();
            $mine->shift->staffRequest->forceFill(['details' => 'Internal: customer is slow to pay'])->save();
            $mine->shift->forceFill(['notes' => 'Black shoes, ask for Paul'])->save();

            return [$mine, $mine->shift->staffRequest, Assignment::query()->where('freelancer_profile_id', '!=', $me)->firstOrFail()];
        });

        // The shift's own notes are for the freelancer; the customer's request text is not.
        $this->signIn('freelancer@demo.test')->get($this->url('portal/assignments/'.$mine->id))->assertOk()
            ->assertSee($request->title)
            ->assertSee('Black shoes, ask for Paul')
            ->assertDontSee('Internal: customer is slow to pay');

        $this->get($this->url('portal/assignments/'.$other->id))->assertNotFound();
        $this->get($this->url('portal/assignments/not-an-id'))->assertNotFound();
    }

    public function test_assignment_list_separates_upcoming_from_past(): void
    {
        [$next, $past] = $this->inAgency(function () {
            $me = FreelancerProfile::query()->where('email', 'freelancer@demo.test')->value('id');
            $own = fn () => MyAssignments::ownAssignments($me);

            return [
                $own()->where('shifts.starts_at', '>', now())->orderBy('shifts.starts_at')->value('assignments.id'),
                $own()->where('shifts.ends_at', '<', now())->value('assignments.id'),
            ];
        });

        $this->signIn('freelancer@demo.test')->get($this->url('portal/assignments'))->assertOk()->assertSee($next)->assertDontSee($past);
        $this->get($this->url('portal/assignments?show=past'))->assertOk()->assertSee($past)->assertDontSee($next);
    }

    public function test_welcome_tour_shows_until_it_is_finished_and_again_on_request(): void
    {
        $this->inAgency(fn () => User::query()->where('email', 'owner@demo.test')->update(['tour_completed_at' => null]));

        $this->signIn('owner@demo.test')->get($this->url('crm'))->assertOk()->assertSee('sp-tour', false);
        $this->post($this->url('crm/tour/done'))->assertNoContent();

        $this->assertNotNull($this->inAgency(fn () => User::query()->where('email', 'owner@demo.test')->value('tour_completed_at')));
        $this->get($this->url('crm'))->assertOk()->assertDontSee('sp-tour__next', false);
        $this->get($this->url('crm?tour=1'))->assertOk()->assertSee('sp-tour__next', false);
    }

    public function test_tour_is_not_shown_on_the_sign_in_page(): void
    {
        $this->get($this->url('crm/login'))->assertOk()->assertDontSee('sp-tour__next', false);
    }

    private function url(string $path): string
    {
        return $this->tenantUrl($this->tenant, $path);
    }
}
