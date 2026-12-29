<?php

namespace Tests\Feature\Workflow;

use App\Actions\Freelancers\ApproveFreelancer;
use App\Actions\Freelancers\ConfirmInvitationEmail;
use App\Actions\Freelancers\InviteFreelancer;
use App\Actions\Freelancers\JoinWorkspace;
use App\Actions\Team\CreateStaffMember;
use App\Enums\Role;
use App\Exceptions\DomainRuleViolation;
use App\Filament\Portal\Auth\JoinWorkspacePage;
use App\Models\Account;
use App\Models\FreelancerProfile;
use App\Models\PortalUser;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkspaceInvitation;
use App\Notifications\OneTimeCodeMail;
use App\Notifications\WorkspaceInvitationMail;
use App\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Tests\TestCase;

/**
 * Freelancers join a workspace by invitation, keep one account across agencies and switch between them.
 * Office staff belong to one workspace only.
 */
class FreelancerInvitationTest extends TestCase
{
    private Tenant $alpha;

    private Tenant $beta;

    private const EMAIL = 'ama@example.com';

    private const DETAILS = ['first_name' => 'Ama', 'last_name' => 'Owusu', 'phone' => '+233 24 000 0000', 'password' => 'secret-pass-1'];

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        [$this->alpha, $this->beta] = [$this->createTenant('alpha'), $this->createTenant('beta')];
    }

    private function in(Tenant $tenant, callable $work): mixed
    {
        return app(TenantContext::class)->run($tenant, $work);
    }

    private function invite(Tenant $tenant, string $email = self::EMAIL): WorkspaceInvitation
    {
        $owner = $this->createUser($tenant, 'owner');

        return $this->in($tenant, fn () => app(InviteFreelancer::class)->handle($email, $owner));
    }

    /** The link in the latest invitation email. */
    private function link(): string
    {
        $url = null;
        Notification::assertSentOnDemand(WorkspaceInvitationMail::class, function (WorkspaceInvitationMail $mail) use (&$url) {
            $url = $mail->toMail((object) [])->actionUrl;

            return true;
        });

        return $url;
    }

    private function code(): string
    {
        $code = null;
        Notification::assertSentOnDemand(OneTimeCodeMail::class, function (OneTimeCodeMail $mail) use (&$code) {
            $code = $mail->code();

            return true;
        });

        return $code;
    }

    private function join(Tenant $tenant, ?array $details = self::DETAILS): PortalUser
    {
        $invitation = $this->invite($tenant);

        return $this->in($tenant, fn () => app(JoinWorkspace::class)->accept($invitation, $details));
    }

    public function test_invited_person_opens_the_link_and_a_wrong_or_cancelled_link_says_so(): void
    {
        $invitation = $this->invite($this->alpha);
        $link = $this->link();

        $this->assertStringContainsString('/alpha/portal/join/', $link);
        $this->get($link.'?lang=en')->assertOk()->assertSee('Join Alpha')->assertSee(self::EMAIL);
        $this->get(str_replace('/alpha/', '/beta/', $link).'?lang=en')->assertOk()->assertSee('This invitation no longer works')->assertDontSee(self::EMAIL);

        $this->in($this->alpha, fn () => app(InviteFreelancer::class)->cancel($invitation));
        $this->get($link.'?lang=en')->assertOk()->assertSee('This invitation no longer works');
    }

    public function test_inviting_again_ends_the_old_link(): void
    {
        $this->invite($this->alpha);
        $first = basename($this->link());
        $this->invite($this->alpha);

        $this->in($this->alpha, function () use ($first) {
            $this->assertSame(1, WorkspaceInvitation::query()->count());
            $this->assertNull(WorkspaceInvitation::findByToken($first));
        });
    }

    public function test_code_works_once_and_stops_after_five_wrong_tries_or_ten_minutes(): void
    {
        $invitation = $this->invite($this->alpha);
        $codes = app(ConfirmInvitationEmail::class);

        $this->in($this->alpha, function () use ($invitation, $codes) {
            $codes->send($invitation);
            $code = $this->code();
            $this->assertNotSame($code, $invitation->refresh()->code_hash, 'Only a hash is stored.');

            try {
                $codes->send($invitation);
                $this->fail('A second code within a minute must be refused.');
            } catch (DomainRuleViolation) {
            }

            $wrong = $code === '000000' ? '111111' : '000000';
            $this->assertFalse($codes->check($invitation, $wrong));
            $this->assertTrue($codes->check($invitation, $code));
            $this->assertFalse($codes->check($invitation, $code), 'A code works once.');

            $invitation->refresh()->forceFill(['code_hash' => Hash::make('123456'), 'code_attempts' => 0, 'code_sent_at' => now()])->save();
            foreach (range(1, 5) as $try) {
                $this->assertFalse($codes->check($invitation, '654321'));
            }
            $this->assertFalse($codes->check($invitation, '123456'), 'Locked after five wrong tries.');

            $invitation->refresh()->forceFill(['code_hash' => Hash::make('123456'), 'code_attempts' => 0, 'code_sent_at' => now()->subMinutes(11)])->save();
            $this->assertFalse($codes->check($invitation, '123456'), 'Expired.');
        });
    }

    public function test_the_browser_cannot_skip_the_code(): void
    {
        $reflection = new \ReflectionClass(JoinWorkspacePage::class);

        foreach (['step', 'token'] as $property) {
            $this->assertNotEmpty($reflection->getProperty($property)->getAttributes(Locked::class));
        }
    }

    public function test_new_freelancer_joins_with_an_approved_record(): void
    {
        $member = $this->join($this->alpha);

        $this->in($this->alpha, function () use ($member) {
            $profile = FreelancerProfile::query()->where('user_id', $member->id)->sole();
            $this->assertSame('approved', $profile->status->value);
            $this->assertSame('Ama Owusu', $profile->fullName());
            $this->assertTrue($member->hasRole('freelancer'));
            $this->assertNull(User::query()->findOrFail($member->id)->password, 'The password is on the account, not in the workspace.');
        });
    }

    public function test_one_account_joins_two_workspaces_and_one_sign_in_opens_both(): void
    {
        $a = $this->join($this->alpha);
        $b = $this->join($this->beta, null); // no details needed the second time

        $this->assertSame($a->account_id, $b->account_id);
        $this->assertNotSame($a->id, $b->id, 'A separate member in each workspace.');
        $this->assertSame(1, DB::connection('pgsql_owner')->table('accounts')->count());

        Auth::forgetGuards();
        $this->withSession([Auth::guard('portal')->getName() => $a->account_id]);
        $this->get($this->tenantUrl($this->alpha, 'portal?lang=en'))->assertOk()->assertSee('Your workspaces')->assertSee('/beta/portal', false);
        Auth::forgetGuards();
        $this->get($this->tenantUrl($this->beta, 'portal'))->assertOk()->assertSee('/alpha/portal', false);

        $gamma = $this->createTenant('gamma');
        Auth::forgetGuards();
        $this->get($this->tenantUrl($gamma, 'portal'))->assertRedirect($this->tenantUrl($gamma, 'portal/login'));
        Auth::forgetGuards();
        $this->get($this->tenantUrl($this->alpha, 'crm'))->assertRedirect($this->tenantUrl($this->alpha, 'crm/login'));
    }

    public function test_switcher_is_hidden_with_one_workspace_and_skips_suspended_ones(): void
    {
        $member = $this->join($this->alpha);
        $this->join($this->beta, null);
        Tenant::on('pgsql_platform')->whereKey($this->beta->id)->update(['status' => 'suspended']);

        $this->withSession([Auth::guard('portal')->getName() => $member->account_id])
            ->get($this->tenantUrl($this->alpha, 'portal?lang=en'))->assertOk()->assertDontSee('Your workspaces');
    }

    public function test_password_reset_in_one_workspace_changes_it_everywhere(): void
    {
        $this->join($this->alpha);
        $this->join($this->beta, null);

        $this->in($this->alpha, function () {
            $user = PortalUser::query()->sole();
            $status = Password::broker('portal_users')->reset(
                ['email' => self::EMAIL, 'password' => 'another-pass-2', 'token' => Password::broker('portal_users')->createToken($user)],
                fn (PortalUser $u, string $password) => $u->forceFill(['password' => Hash::make($password), 'remember_token' => Str::random(60)])->save(),
            );
            $this->assertSame(Password::PASSWORD_RESET, $status);
        });

        Auth::forgetGuards();
        $this->in($this->beta, function () {
            $this->assertFalse(Auth::guard('portal')->validate(['email' => self::EMAIL, 'password' => self::DETAILS['password']]));
            $this->assertTrue(Auth::guard('portal')->validate(['email' => self::EMAIL, 'password' => 'another-pass-2']));
            $this->assertFalse(Auth::guard('web')->validate(['email' => self::EMAIL, 'password' => 'another-pass-2']), 'Not a CRM login.');
        });
    }

    public function test_approving_a_registration_invites_them_and_keeps_their_record(): void
    {
        $owner = $this->createUser($this->alpha, 'owner');
        $profile = $this->in($this->alpha, function () use ($owner) {
            $profile = FreelancerProfile::query()->create(['first_name' => 'Ama', 'last_name' => 'O.', 'email' => self::EMAIL]);

            return app(ApproveFreelancer::class)->handle($profile, $owner);
        });
        $this->assertNull($profile->user_id, 'No login until they accept.');

        $this->in($this->alpha, function () use ($profile) {
            $member = app(JoinWorkspace::class)->accept(WorkspaceInvitation::findByToken(basename($this->link())), self::DETAILS);
            $this->assertSame($member->id, $profile->refresh()->user_id);
            $this->assertSame(1, FreelancerProfile::query()->count());
        });
    }

    public function test_members_and_staff_cannot_be_invited_again(): void
    {
        $this->join($this->alpha);

        foreach ([self::EMAIL, $this->createUser($this->alpha, 'manager')->email] as $email) {
            try {
                $this->invite($this->alpha, $email);
                $this->fail("{$email} must be refused.");
            } catch (DomainRuleViolation) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_office_email_belongs_to_one_workspace_until_access_is_removed(): void
    {
        $owner = $this->createUser($this->alpha, 'owner');
        $add = fn (Tenant $tenant) => $this->in($tenant, fn () => app(CreateStaffMember::class)->handle('Paul', 'Paul@Example.com', Role::Manager));
        $paul = $add($this->alpha);

        try {
            $add($this->beta);
            $this->fail('The same office email in a second workspace must be refused.');
        } catch (DomainRuleViolation) {
        }

        $this->in($this->alpha, fn () => app(CreateStaffMember::class)->removeAccess($paul, $owner));
        $this->assertTrue($add($this->beta)->exists);

        $this->expectException(UniqueConstraintViolationException::class); // the database refuses it too
        $this->createUser($this->alpha, 'staff', ['email' => 'paul@example.com', 'name' => 'x']) ?: null;
    }

    public function test_a_workspace_cannot_read_or_change_accounts_that_are_not_its_own(): void
    {
        $this->join($this->alpha);

        $this->in($this->beta, fn () => $this->assertSame(0, DB::table('accounts')->count()));
        $this->in($this->alpha, function () {
            $this->assertSame(1, DB::table('accounts')->count());
            $this->assertSame(0, DB::table('accounts')->update(['password' => 'taken over']), 'Not even the agency they work for can change it.');
        });

        $this->expectException(QueryException::class);
        DB::table('accounts')->insert(['id' => (string) Str::uuid7(), 'email' => 'x@example.com', 'first_name' => 'X', 'password' => 'x']);
    }

    public function test_account_email_is_unique(): void
    {
        Account::register(['email' => 'One@Example.com', 'first_name' => 'One', 'last_name' => '', 'password' => 'password-123']);

        $this->expectException(UniqueConstraintViolationException::class);
        Account::register(['email' => 'one@example.com', 'first_name' => 'Two', 'last_name' => '', 'password' => 'password-123']);
    }
}
