<?php

namespace Tests\Feature\Tenancy;

use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/**
 * The workspace is read from the address (/tsf/crm), so it works on any host, including a single demo address
 * (GitHub Codespaces). PLATFORM_DEMO_AGENCY only decides where the bare address sends people, never in production.
 */
class DemoAgencyHostTest extends TestCase
{
    private const DEMO_HOST = 'http://fuzzy-space-8000.app.github.dev';

    public function test_workspace_in_the_address_is_served_on_any_host(): void
    {
        $tenant = $this->createTenant('tsf');

        $this->get(self::DEMO_HOST.'/tsf/crm/login')->assertOk()->assertSee($tenant->name);
    }

    public function test_unknown_workspace_is_not_found(): void
    {
        $this->createTenant('tsf');

        $this->get(self::DEMO_HOST.'/nobody/crm/login')->assertNotFound();
    }

    public function test_suspended_workspace_is_not_served(): void
    {
        $this->createTenant('tsf', 'suspended');

        $this->get(self::DEMO_HOST.'/tsf/crm/login')->assertNotFound();
    }

    public function test_bare_address_sends_visitors_to_the_named_demo_workspace(): void
    {
        $this->createTenant('tsf');
        config(['platform.demo_agency' => 'tsf', 'platform.self_signup' => false]);

        $this->get(self::DEMO_HOST.'/')->assertRedirect('/tsf/home');
    }

    public function test_demo_workspace_setting_is_ignored_in_production(): void
    {
        $this->createTenant('tsf');
        config(['platform.demo_agency' => 'tsf', 'platform.self_signup' => false]);
        $this->app['env'] = 'production';

        $this->get(self::DEMO_HOST.'/')->assertNotFound();
    }

    public function test_home_sends_each_role_to_its_own_screen(): void
    {
        $tenant = $this->createTenant('tsf');
        $staff = $this->createUser($tenant, 'staff');
        $freelancer = $this->createUser($tenant, 'freelancer');

        $this->get($this->tenantUrl($tenant, 'home'))->assertRedirectContains('/tsf/crm/login');
        $this->actingAs($staff)->get($this->tenantUrl($tenant, 'home'))->assertRedirectContains('/tsf/crm');
        Auth::forgetGuards();
        $this->actingAs($freelancer, 'portal')->get($this->tenantUrl($tenant, 'home'))->assertRedirectContains('/tsf/portal');
    }
}
