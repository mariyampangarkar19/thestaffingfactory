<?php

namespace App\Http\Middleware;

use App\Actions\Platform\RegisterAgency;
use App\Models\Tenant;
use App\Models\TenantDomain;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * Finds the agency from the workspace in the address (/{workspace}/crm), or for API calls and custom domains from the host name.
 * Unknown or suspended agencies get a 404 so we don't reveal which agencies exist.
 *
 * Demo hosting with one fixed address and no sub-domains (GitHub Codespaces) can name one agency in
 * PLATFORM_DEMO_AGENCY to serve on any host. That setting is ignored in production.
 */
final class ResolveTenant
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tenant = $this->fromPath($request) ?? $this->fromHost($request) ?? $this->demoAgency();

        abort_if($tenant === null || ! $tenant->isActive(), 404);

        $this->context->set($tenant);

        // Links built anywhere in the request (menus, emails, redirects) stay inside this workspace.
        URL::defaults(['workspace' => $tenant->slug]);

        // The route parameter is only needed to find the agency; pages and controllers do not take it.
        $request->route()?->forgetParameter('workspace');

        // The agency is left again when the request ends (AppServiceProvider), not here: Livewire runs its component
        // after this middleware has returned, and the component must still be inside the agency.
        return $next($request);
    }

    /** The workspace in the address: {app address}/{workspace}/crm, /{workspace}/portal, /{workspace}/home. */
    private function fromPath(Request $request): ?Tenant
    {
        $slug = strtolower((string) $request->segment(1));

        if ($slug === '' || in_array($slug, RegisterAgency::RESERVED_SLUGS, true) || ! preg_match('/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/', $slug)) {
            return null;
        }

        return Tenant::query()->where('slug', $slug)->first();
    }

    /** Integration calls (/api/v1) and verified custom domains still find the agency from the host name. */
    private function fromHost(Request $request): ?Tenant
    {
        $host = strtolower($request->getHost());

        $domain = TenantDomain::query()
            ->with('tenant')
            ->where('domain', $host)
            ->where(fn ($q) => $q->whereNotNull('verified_at')->orWhere('domain', 'like', '%.'.config('platform.base_domain')))
            ->first();

        return $domain?->tenant;
    }

    private function demoAgency(): ?Tenant
    {
        $slug = config('platform.demo_agency');

        if (blank($slug) || app()->isProduction()) {
            return null;
        }

        return Tenant::query()->where('slug', $slug)->first();
    }
}
