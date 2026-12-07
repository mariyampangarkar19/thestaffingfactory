<?php

namespace App\Actions\Platform;

use App\Audit\AuditLogger;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Lets an agency owner switch one of the agency's optional features on or off.
 *
 * The web app may only read the tenants table, so this one write goes through the platform connection.
 * It is narrow on purpose: the agency comes from the request's host (never from user input), and only
 * keys listed in Tenant::FEATURES can be changed.
 */
final class UpdateAgencyFeature
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(string $feature, bool $enabled): Tenant
    {
        if (! array_key_exists($feature, Tenant::FEATURES)) {
            throw new InvalidArgumentException("Unknown feature [{$feature}].");
        }

        $tenant = app(TenantContext::class)->require();

        // Read and write on the same connection, in one locked transaction, so two saves cannot overwrite each other.
        DB::connection('pgsql_platform')->transaction(function ($db) use ($tenant, $feature, $enabled): void {
            $settings = json_decode((string) $db->table('tenants')->where('id', $tenant->getKey())->lockForUpdate()->value('settings'), true);
            $settings = is_array($settings) && ! array_is_list($settings) ? $settings : [];
            $settings['features'] = [...($settings['features'] ?? []), $feature => $enabled];

            $db->table('tenants')->where('id', $tenant->getKey())->update([
                'settings' => json_encode($settings, JSON_THROW_ON_ERROR),
                'updated_at' => now(),
            ]);
        });

        $tenant->refresh();
        $this->audit->log('agency.feature_changed', null, ['feature' => $feature, 'enabled' => $enabled]);

        return $tenant;
    }
}
