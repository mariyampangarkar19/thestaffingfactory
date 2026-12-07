<?php

use App\CountryPacks\Cameroon\CameroonPack;
use App\Dashboard\Checks;
use App\Reports\AssignmentsReport;
use App\Reports\FreelancersReport;
use App\Reports\HoursReport;
use App\Reports\PaymentsReport;

return [

    /*
     * Agencies get {slug}.{base_domain} by default and can add their own domain later.
     * The super-admin panel lives on {admin_subdomain}.{base_domain} and nowhere else.
     */
    'base_domain' => env('PLATFORM_BASE_DOMAIN', 'staffing.test'),
    'admin_subdomain' => env('PLATFORM_ADMIN_SUBDOMAIN', 'admin'),

    /*
     * Postgres roles the migrations grant rights to. Must match the
     * usernames of the pgsql and pgsql_platform connections.
     */
    'db_roles' => [
        'app' => env('DB_USERNAME', 'sp_app'),
        'platform' => env('DB_PLATFORM_USERNAME', 'sp_platform'),
    ],

    /*
     * Two-factor login for agency staff. Keep true in production; false only for local demos.
     */
    'require_staff_mfa' => (bool) env('PLATFORM_REQUIRE_STAFF_MFA', true),

    /*
     * Password given to every login the demo seeder creates. Local testing only; the seeder refuses to run in production.
     */
    'demo_password' => env('DEMO_PASSWORD', 'Demo-Agency-2026'),

    /*
     * Demo hosting only (GitHub Codespaces): the agency slug served on any address that matches no agency.
     * Leave empty everywhere else. Ignored when APP_ENV=production.
     */
    'demo_agency' => env('PLATFORM_DEMO_AGENCY'),

    /*
     * Lets new agencies sign themselves up at {base_domain}/get-started. Off unless switched on:
     * every sign-up creates a live agency, so turn it on only when you want public sign-ups (or for a demo).
     */
    'self_signup' => (bool) env('PLATFORM_SELF_SIGNUP', false),

    'locales' => ['en', 'fr'],

    /*
     * Country packs add country-specific fields, documents and rules.
     * Each agency enables the packs it pays for in tenants.settings.country_packs.
     */
    'country_packs' => [
        'CM' => CameroonPack::class,
    ],

    /*
     * Reports offered on the CRM "Reports and exports" page: address name => class implementing App\Reports\Contracts\Report.
     */
    /*
     * The CRM dashboard's "Needs your attention" list, in this order. Each class implements
     * App\Dashboard\Contracts\AttentionCheck and decides for itself who may see it.
     */
    'dashboard_checks' => [
        Checks\UnderstaffedShifts::class,
        Checks\NewRequests::class,
        Checks\NewRegistrations::class,
        Checks\TimesheetsToReview::class,
        Checks\PaymentsToPay::class,
        Checks\ExpiringDocuments::class,
    ],

    'reports' => [
        'assignments' => AssignmentsReport::class,
        'hours' => HoursReport::class,
        'payments' => PaymentsReport::class,
        'freelancers' => FreelancersReport::class,
    ],

    'intake' => [
        // Signed requests older than this are rejected (replay protection).
        'max_clock_skew_seconds' => 300,
    ],

    /*
     * Phase 1 quiz grading, kept identical to the WordPress plugin.
     */
    'quiz' => [
        'pass_mark' => 85,
        'grades' => ['A' => 95, 'B' => 90, 'C' => 85],
    ],
];
