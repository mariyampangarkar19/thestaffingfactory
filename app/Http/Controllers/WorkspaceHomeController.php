<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * {app address}/{workspace}/home: freelancers go to the portal, staff to the CRM, anyone else to the staff sign-in.
 */
final class WorkspaceHomeController
{
    public function __invoke(Request $request): RedirectResponse
    {
        $user = $request->user();

        return match (true) {
            $user !== null && $user->hasRole(Role::Freelancer->value) => redirect()->route('filament.portal.pages.dashboard'),
            $user !== null => redirect()->route('filament.crm.pages.dashboard'),
            default => redirect()->route('filament.crm.auth.login'),
        };
    }
}
