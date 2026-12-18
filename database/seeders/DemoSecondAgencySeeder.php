<?php

namespace Database\Seeders;

use App\Actions\Platform\ProvisionTenant;
use App\Models\Client;
use App\Models\FreelancerProfile;
use App\Models\JobRole;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * A second, small demo agency (Atlas Talent, Accra) with its own colour, so the demo shows that
 * The Staffing Factory is one workspace among several. Owner login: owner@atlas.demo.test.
 */
class DemoSecondAgencySeeder extends Seeder
{
    public const SLUG = 'atlas';

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('The demo seeder must not run in production.');
        }

        $context = app(TenantContext::class);
        $tenant = Tenant::on('pgsql_platform')->where('slug', self::SLUG)->first();

        if ($tenant === null) {
            $previous = DB::getDefaultConnection();
            DB::setDefaultConnection('pgsql_platform');
            $context->enterPlatformMode();

            try {
                $tenant = app(ProvisionTenant::class)->handle([
                    'slug' => self::SLUG, 'name' => 'Atlas Talent', 'country_code' => 'GH', 'default_locale' => 'en',
                    'owner_name' => 'Kwame Mensah', 'owner_email' => 'owner@atlas.demo.test',
                ], sendInvite: false);
                $tenant->forceFill([
                    'timezone' => 'Africa/Accra',
                    'settings' => [...$tenant->settings, 'currency' => 'GHS', 'branding' => ['primary_color' => '#6b3fa0'], 'features' => ['website_signups' => false]],
                ])->save();
            } finally {
                DB::setDefaultConnection($previous);
                $context->clear();
            }
        }

        $tenant = Tenant::query()->findOrFail($tenant->id);

        $context->run($tenant, function (): void {
            User::query()->where('email', 'owner@atlas.demo.test')->sole()
                ->forceFill(['password' => (string) config('platform.demo_password'), 'email_verified_at' => now()])->save();

            if (FreelancerProfile::query()->exists()) {
                return;
            }

            $roles = [];
            foreach ([['nurse', 'Nurse', 'Infirmier', 45], ['guard', 'Security guard', 'Agent de sécurité', 25], ['driver', 'Driver', 'Chauffeur', 30]] as [$slug, $en, $fr, $rate]) {
                $roles[$slug] = JobRole::query()->create(['slug' => $slug, 'name_en' => $en, 'name_fr' => $fr]);
                $roles[$slug]->payRates()->create(['hourly_rate' => $rate, 'currency' => 'GHS', 'effective_from' => now()->subMonths(2)->toDateString()]);
            }

            foreach ([['Accra Care Clinic', 'Healthcare', 'Accra'], ['Tema Port Logistics', 'Logistics', 'Tema'], ['Kumasi Mall', 'Retail', 'Kumasi']] as $n => [$name, $sector, $city]) {
                Client::query()->create(['company_name' => $name, 'sector' => $sector, 'city' => $city, 'status' => 'active', 'email' => 'hello@client'.$n.'.atlas.test', 'phone' => '+233 30 000 00'.$n.'0']);
            }

            foreach ([['Ama', 'Owusu', 'Accra', 'nurse'], ['Kofi', 'Boateng', 'Tema', 'guard'], ['Esi', 'Appiah', 'Kumasi', 'nurse'], ['Yaw', 'Darko', 'Accra', 'driver'], ['Abena', 'Sarpong', 'Kumasi', 'guard']] as $i => [$first, $last, $city, $role]) {
                $profile = new FreelancerProfile([
                    'first_name' => $first, 'last_name' => $last, 'email' => strtolower($first).'@atlas.demo.test',
                    'phone' => '+233 24 000 00'.$i.'0', 'whatsapp' => '+233 24 000 00'.$i.'0', 'city' => $city, 'country_code' => 'GH',
                    'languages' => ['en'], 'years_experience' => 2 + $i, 'consented_at' => now()->subDays(20),
                ]);
                $profile->forceFill(['status' => 'approved'])->save();
                $profile->jobRoles()->attach([$roles[$role]->id => ['tenant_id' => $profile->tenant_id]]);
            }
        });
    }
}
