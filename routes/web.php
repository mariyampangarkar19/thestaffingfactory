<?php

use App\Http\Controllers\DocumentDownloadController;
use App\Http\Controllers\WorkspaceHomeController;
use App\Http\Controllers\ReportExportController;
use App\Http\Middleware\SetLocale;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function (Request $request) {
    $base = config('platform.base_domain');
    $host = $request->getHost();

    return match (true) {
        $host === config('platform.admin_subdomain').'.'.$base => redirect('/platform'),
        config('platform.self_signup') => redirect('/get-started'),
        filled(config('platform.demo_agency')) && ! app()->isProduction() => redirect('/'.config('platform.demo_agency').'/home'),
        default => abort(404),
    };
});

/*
 * Agency routes outside the panels. ResolveTenant is first in the "agency" group (see bootstrap/app.php),
 * so the session's user is always loaded inside the right agency.
 */
Route::middleware(['agency', SetLocale::class, 'throttle:60,1'])->prefix('{workspace}')->group(function () {
    // The workspace home: sends each person to the right screen for their role.
    Route::get('home', WorkspaceHomeController::class)->name('workspace.home');
    Route::get('documents/{document}/download', DocumentDownloadController::class)
        ->whereUuid('document')->name('documents.download');
    Route::get('crm/reports/export/{report}', ReportExportController::class)
        ->where('report', '[a-z-]{1,40}')->name('reports.export');
});
