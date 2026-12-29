<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;

/**
 * {app address}/{workspace}/home: freelancers go to the portal, staff to the CRM, anyone else to the staff sign-in.
 */
final class WorkspaceHomeController
{
    public function __invoke(): RedirectResponse
    {
        return match (true) {
            Auth::guard('web')->check() => redirect()->route('filament.crm.pages.dashboard'),
            Auth::guard('portal')->check() => redirect()->route('filament.portal.pages.dashboard'),
            default => redirect()->route('filament.crm.auth.login'),
        };
    }
}
