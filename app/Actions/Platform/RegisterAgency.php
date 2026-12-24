<?php

namespace App\Actions\Platform;

use App\Actions\Team\CreateStaffMember;
use App\Enums\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * A new agency signs itself up: creates the agency, its address, the owner's login (with the password they chose),
 * saves the details from the sign-up steps, then invites the team from inside the new agency.
 */
final class RegisterAgency
{
    /** Countries offered at sign-up: code => [time zone, currency]. */
    public const COUNTRIES = [
        'CM' => ['Africa/Douala', 'XAF'],
        'GA' => ['Africa/Libreville', 'XAF'],
        'CI' => ['Africa/Abidjan', 'XOF'],
        'SN' => ['Africa/Dakar', 'XOF'],
        'NG' => ['Africa/Lagos', 'NGN'],
        'GH' => ['Africa/Accra', 'GHS'],
        'AE' => ['Asia/Dubai', 'AED'],
        'FR' => ['Europe/Paris', 'EUR'],
    ];

    /** Addresses an agency may not take. */
    public const RESERVED_SLUGS = ['admin', 'api', 'app', 'www', 'mail', 'platform', 'signup', 'help', 'support', 'status', 'opopo', 'get-started', 'up', 'livewire', 'crm', 'portal', 'home', 'login', 'logout', 'storage', 'build', 'fonts', 'brand', 'docs', 'documents', 'vendor'];

    public function __construct(private readonly ProvisionTenant $provision, private readonly CreateStaffMember $staff) {}

    /**
     * @param  array<string, mixed>  $data  validated sign-up answers
     */
    public function handle(array $data): Tenant
    {
        $country = strtoupper((string) $data['country_code']);
        [$timezone, $currency] = self::COUNTRIES[$country] ?? ['UTC', 'USD'];
        $context = app(TenantContext::class);
        $previous = DB::getDefaultConnection();

        DB::setDefaultConnection('pgsql_platform');
        $context->clear();
        $context->enterPlatformMode();

        try {
            $tenant = $this->provision->handle([
                'slug' => $data['slug'],
                'name' => $data['agency_name'],
                'country_code' => $country,
                'default_locale' => $data['default_locale'],
                'owner_name' => $data['owner_name'],
                'owner_email' => $data['owner_email'],
            ], sendInvite: false);

            User::query()->where('tenant_id', $tenant->id)->where('email', Str::lower($data['owner_email']))->sole()
                ->forceFill(['password' => $data['password'], 'phone' => $data['owner_phone'] ?? null, 'locale' => $data['default_locale']])
                ->save();

            $tenant->forceFill([
                'timezone' => $timezone,
                'settings' => [
                    ...$tenant->settings,
                    'currency' => $data['currency'] ?? $currency,
                    'contact' => array_filter(['city' => $data['city'] ?? null, 'address' => $data['address'] ?? null, 'phone' => $data['agency_phone'] ?? null]),
                    'branding' => array_filter(['primary_color' => $data['primary_color'] ?? null, 'logo_path' => $this->storeLogo($tenant, $data['logo'] ?? null)]),
                    'features' => ['website_signups' => in_array('website', $data['people_sources'] ?? [], true)],
                    'people_sources' => array_values($data['people_sources'] ?? []),
                    'team_size' => $data['team_size'] ?? null,
                    'onboarded_at' => now()->toIso8601String(),
                ],
            ])->save();
        } finally {
            DB::setDefaultConnection($previous);
            $context->clear();
        }

        $tenant = Tenant::query()->findOrFail($tenant->id);

        $context->run($tenant, function () use ($data): void {
            foreach ($data['invites'] ?? [] as $invite) {
                if (blank($invite['email'] ?? null)) {
                    continue;
                }
                $this->staff->handle($invite['name'] ?: Str::before($invite['email'], '@'), $invite['email'], Role::from($invite['role']));
            }
        });

        return $tenant;
    }

    /** Moves the uploaded logo (a Livewire temporary file path on the public disk) into the agency's folder. */
    private function storeLogo(Tenant $tenant, mixed $upload): ?string
    {
        if (! is_string($upload) || ! Storage::disk('public')->exists($upload)) {
            return null;
        }

        $target = 'agencies/'.$tenant->id.'/logo.'.pathinfo($upload, PATHINFO_EXTENSION);
        Storage::disk('public')->move($upload, $target);

        return $target;
    }
}
