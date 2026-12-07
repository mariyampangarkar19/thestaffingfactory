<?php

namespace Tests\Feature\Agency;

use App\Actions\Freelancers\FreelancerListFile;
use App\Actions\Platform\RegisterAgency;
use App\Actions\Platform\UpdateAgencyFeature;
use App\Models\FreelancerProfile;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Optional website sign-ups, the freelancer list file (import and export) and self sign-up for new agencies.
 */
class AgencyOnboardingTest extends TestCase
{
    public function test_website_signups_are_off_by_default_and_the_owner_can_switch_them_on(): void
    {
        $tenant = $this->createTenant('acme');
        $this->assertFalse($tenant->acceptsWebsiteSignups());

        app(TenantContext::class)->run($tenant, fn () => app(UpdateAgencyFeature::class)->handle('website_signups', true));

        $this->assertTrue(Tenant::query()->findOrFail($tenant->id)->acceptsWebsiteSignups());
        $this->assertFalse(Tenant::query()->where('slug', '!=', 'acme')->exists());
    }

    public function test_only_known_features_can_be_changed(): void
    {
        $tenant = $this->createTenant('acme');
        $this->expectException(\InvalidArgumentException::class);
        app(TenantContext::class)->run($tenant, fn () => app(UpdateAgencyFeature::class)->handle('anything', true));
    }

    public function test_agency_settings_page_is_for_the_owner_only(): void
    {
        $tenant = $this->createTenant('acme');
        $owner = $this->createUser($tenant, 'owner');
        $recruiter = $this->createUser($tenant, 'recruiter');

        $this->signIn($tenant, $owner)->get($this->tenantUrl($tenant, 'crm/agency-settings?lang=en'))->assertOk()->assertSee('Receive sign-ups from our website');
        $this->signIn($tenant, $recruiter)->get($this->tenantUrl($tenant, 'crm/agency-settings'))->assertForbidden();
    }

    private function signIn(Tenant $tenant, User $user): static
    {
        app(TenantContext::class)->run($tenant, fn () => $user->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save());
        Auth::forgetGuards();

        return $this->withSession([Auth::guard('web')->getName() => $user->id, 'password_hash_web' => $user->password]);
    }

    public function test_import_adds_new_people_and_updates_known_ones_then_export_round_trips(): void
    {
        $tenant = $this->createTenant('acme');
        $csv = tempnam(sys_get_temp_dir(), 'list').'.csv';
        file_put_contents($csv, "\u{FEFF}Prénom;Nom;Email;Téléphone;Ville;Postes\nAïcha;Mballa;AICHA@example.com;+237 699;Douala;Serveuse, Barman\n;;;;;\nBad;Email;not-an-email;;;\n");

        $result = app(TenantContext::class)->run($tenant, fn () => app(FreelancerListFile::class)->import($csv, 'csv'));
        $this->assertSame(1, $result['created']);
        $this->assertCount(1, $result['skipped']);

        file_put_contents($csv, "First name,Email,City\nAïcha,aicha@example.com,Yaoundé\n");
        $again = app(TenantContext::class)->run($tenant, fn () => app(FreelancerListFile::class)->import($csv, 'csv'));
        $this->assertSame(['created' => 0, 'updated' => 1, 'skipped' => []], $again);

        app(TenantContext::class)->run($tenant, function (): void {
            $profile = FreelancerProfile::query()->with('jobRoles')->sole();
            $this->assertSame('Yaoundé', $profile->city);
            $this->assertSame('approved', $profile->status->value);
            $this->assertCount(2, $profile->jobRoles);

            $xlsx = app(FreelancerListFile::class)->export();
            $this->assertSame(['created' => 0, 'updated' => 1, 'skipped' => []], app(FreelancerListFile::class)->import($xlsx, 'xlsx'));
            @unlink($xlsx);
        });
    }

    public function test_a_new_agency_signs_itself_up_with_its_own_owner_login(): void
    {
        $this->createTenant('acme');

        $tenant = app(RegisterAgency::class)->handle([
            'owner_name' => 'Grace Ebai', 'owner_email' => 'Grace@Lumiere.cm', 'owner_phone' => null, 'default_locale' => 'en',
            'password' => 'Lumiere-2026x', 'agency_name' => 'Lumière Staffing', 'slug' => 'lumiere', 'country_code' => 'NG',
            'city' => 'Lagos', 'currency' => 'NGN', 'primary_color' => '#006876', 'people_sources' => ['import'],
            'invites' => [['name' => 'Paul', 'email' => 'paul@lumiere.cm', 'role' => 'manager']],
        ]);

        $this->assertSame('Africa/Lagos', $tenant->timezone);
        $this->assertFalse($tenant->acceptsWebsiteSignups());
        $this->assertSame('NGN', $tenant->settings['currency']);

        app(TenantContext::class)->run($tenant, function (): void {
            $owner = User::query()->where('email', 'grace@lumiere.cm')->sole();
            $this->assertTrue(Hash::check('Lumiere-2026x', $owner->password));
            $this->assertTrue($owner->hasRole('owner'));
            $this->assertTrue(User::query()->where('email', 'paul@lumiere.cm')->sole()->hasRole('manager'));
        });

        $this->get('http://lumiere.staffing.test/crm/login')->assertOk();
    }

    public function test_signup_page_only_on_the_main_address_and_only_when_switched_on(): void
    {
        $this->createTenant('acme');
        config(['platform.self_signup' => true]);
        $this->get('http://staffing.test/get-started/agency')->assertOk()->assertSee('Create your agency workspace');
        $this->get('http://acme.staffing.test/get-started/agency')->assertNotFound();

        config(['platform.self_signup' => false]);
        $this->get('http://staffing.test/get-started/agency')->assertNotFound();
    }
}
