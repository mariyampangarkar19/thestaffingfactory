<?php

namespace App\Support;

use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Storage;

/**
 * The signed-in agency's own look: logo and main colour, saved in tenants.settings.branding at sign-up.
 * The product's own brand (config/branding.php) stays on the platform screens and as "Powered by".
 */
final class AgencyBranding
{
    public static function color(): ?string
    {
        $color = app(TenantContext::class)->tenant()?->settings['branding']['primary_color'] ?? null;

        return is_string($color) && preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? strtolower($color) : null;
    }

    public static function logoUrl(): ?string
    {
        $path = app(TenantContext::class)->tenant()?->settings['branding']['logo_path'] ?? null;

        return is_string($path) && $path !== '' && Storage::disk('public')->exists($path) ? Storage::disk('public')->url($path) : null;
    }

    /** CSS custom properties that re-colour the theme, or an empty string when the agency has no colour. */
    public static function css(): string
    {
        $color = self::color();

        return $color === null ? '' : ':root{--md-primary:'.$color.';--md-brand-teal:'.$color.';--md-primary-container:color-mix(in srgb,'.$color.' 16%,#fff);--md-on-primary-container:color-mix(in srgb,'.$color.' 40%,#000);}';
    }
}
