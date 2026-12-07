<?php

namespace App\Providers\Filament;

use App\Filament\Join\Pages\AgencyReady;
use App\Filament\Join\Pages\AgencySignup;
use App\Http\Middleware\OnlyOnMainDomain;
use App\Providers\Filament\Concerns\ConfiguresPanel;
use App\Support\Branding;
use Filament\Panel;
use Filament\PanelProvider;
use Illuminate\Support\Facades\Route;

/**
 * Public sign-up for new agencies, at {base_domain}/get-started. No login: the sign-up itself creates the agency
 * and its owner. Only on the product's own address and only when PLATFORM_SELF_SIGNUP is on (OnlyOnMainDomain).
 */
class JoinPanelProvider extends PanelProvider
{
    use ConfiguresPanel;

    public function panel(Panel $panel): Panel
    {
        return $this->configure($panel, OnlyOnMainDomain::class)
            ->id('join')
            ->path('get-started')
            ->brandName(fn (): string => Branding::name())
            ->brandLogo(Branding::logoUrl())
            ->brandLogoHeight(Branding::logoHeight())
            ->routes(function (): void {
                Route::get('agency', AgencySignup::class)->name('agency')->middleware('throttle:30,1');
                Route::get('ready', AgencyReady::class)->name('ready')->middleware('signed');
                Route::redirect('/', 'get-started/agency')->name('home');
            });
    }
}
