<?php

namespace App\Models;

use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An agency that leases the platform. The Staffing Factory is the first one.
 *
 * @property string $id
 * @property string $slug
 * @property string $name
 * @property string $country_code
 * @property string $default_locale
 * @property string $status
 * @property array<string, mixed> $settings
 */
class Tenant extends Model
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory, HasUuids;

    protected $fillable = ['slug', 'name', 'country_code', 'default_locale', 'timezone', 'status', 'plan', 'settings'];

    protected $attributes = ['settings' => '{}'];

    protected function casts(): array
    {
        return ['settings' => 'array'];
    }

    /** @return HasMany<TenantDomain, $this> */
    public function domains(): HasMany
    {
        return $this->hasMany(TenantDomain::class);
    }

    /*
     * The web app's database role only sees the agency it is in. These three find an agency before it has entered one
     * (from the address, a host name or a queued job) through database functions that return a single agency.
     */
    public static function lookupById(string $id): ?self
    {
        return self::query()->fromQuery('select * from tenant_by_id(?)', [$id])->first();
    }

    public static function lookupBySlug(string $slug): ?self
    {
        return self::query()->fromQuery('select * from tenant_by_slug(?)', [$slug])->first();
    }

    public static function lookupByHost(string $host): ?self
    {
        return self::query()->fromQuery('select * from tenant_by_host(?, ?)', [$host, (string) config('platform.base_domain')])->first();
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /**
     * Optional features an agency can switch on or off in its settings (tenants.settings.features).
     * Website sign-ups are off unless the agency turns them on: many agencies only import their own list.
     */
    public const FEATURES = ['website_signups' => false];

    public function hasFeature(string $feature): bool
    {
        return (bool) ($this->settings['features'][$feature] ?? self::FEATURES[$feature] ?? false);
    }

    public function acceptsWebsiteSignups(): bool
    {
        return $this->hasFeature('website_signups');
    }

    /** @return list<string> */
    public function enabledCountryPacks(): array
    {
        return array_values($this->settings['country_packs'] ?? [$this->country_code]);
    }
}
