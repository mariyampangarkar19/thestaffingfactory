<?php

namespace App\Providers\Filament;

use App\Filament\Auth\EditStaffProfile;
use App\Filament\Auth\Login;
use App\Filament\Crm\Pages\Dashboard;
use App\Http\Middleware\ResolveTenant;
use App\Providers\Filament\Concerns\ConfiguresPanel;
use App\Support\AgencyBranding;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;

/**
 * Agency Portal (CRM) for agency staff, on the agency's own host.
 */
class CrmPanelProvider extends PanelProvider
{
    use ConfiguresPanel;

    public function panel(Panel $panel): Panel
    {
        return $this->configure($panel, ResolveTenant::class)
            ->default()
            ->id('crm')
            ->path('{workspace}/crm')
            ->authGuard('web')
            ->login(Login::class)
            ->passwordReset()
            ->profile(EditStaffProfile::class)
            ->multiFactorAuthentication(
                [AppAuthentication::make()->recoverable()],
                isRequired: (bool) config('platform.require_staff_mfa'),
            )
            ->brandName(fn () => $this->agencyName())
            ->brandLogo(fn (): ?string => AgencyBranding::logoUrl())
            ->brandLogoHeight('2rem')
            ->renderHook(PanelsRenderHook::SIDEBAR_FOOTER, fn (): View => view('filament.partials.powered-by'))
            ->sidebarWidth('15rem')
            ->navigationGroups([
                NavigationGroup::make(fn () => __('Money')),
                NavigationGroup::make(fn () => __('Manage')),
            ])
            ->discoverResources(in: app_path('Filament/Crm/Resources'), for: 'App\Filament\Crm\Resources')
            ->discoverPages(in: app_path('Filament/Crm/Pages'), for: 'App\Filament\Crm\Pages')
            ->discoverWidgets(in: app_path('Filament/Crm/Widgets'), for: 'App\Filament\Crm\Widgets')
            ->pages([Dashboard::class])
            ->authMiddleware([Authenticate::class]);
    }
}
