<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\UpsertFreelancerFromIntake;
use App\Http\Controllers\Controller;
use App\Http\Requests\Intake\FreelancerIntakeRequest;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;

final class FreelancerIntakeController extends Controller
{
    public function __invoke(FreelancerIntakeRequest $request, UpsertFreelancerFromIntake $action): JsonResponse
    {
        // Website sign-ups are an optional feature. An agency that only imports its own list has it switched off.
        if (! app(TenantContext::class)->require()->acceptsWebsiteSignups()) {
            return response()->json(['message' => 'Website sign-ups are turned off for this agency.'], 403);
        }

        $profile = $action->handle($request->validated());

        return response()->json(['id' => $profile->id], $profile->wasRecentlyCreated ? 201 : 200);
    }
}
