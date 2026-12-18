<?php

namespace App\Filament\Crm\Widgets;

use App\Enums\AssignmentStatus;
use App\Enums\FreelancerStatus;
use App\Filament\Crm\Resources\Clients\ClientResource;
use App\Filament\Crm\Resources\FreelancerProfiles\FreelancerProfileResource;
use App\Filament\Crm\Resources\Shifts\ShiftResource;
use App\Models\Assignment;
use App\Models\Client;
use App\Models\FreelancerProfile;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * The numbers the quote lists for the dashboard. Each card shows only if the signed-in person may see that module.
 */
class OverviewStats extends StatsOverviewWidget
{
    protected static ?int $sort = 10;

    protected ?string $pollingInterval = null;

    protected function getStats(): array
    {
        $user = auth()->user();
        $stats = [];

        if ($user->can('freelancers.view')) {
            $waiting = FreelancerProfile::query()->whereIn('status', [FreelancerStatus::New, FreelancerStatus::Screening])->count();
            $stats[] = Stat::make(__('Approved freelancers'), FreelancerProfile::query()->where('status', FreelancerStatus::Approved)->count())
                ->description(trans_choice('{0} No registrations waiting|{1} :count registration waiting for review|[2,*] :count registrations waiting for review', $waiting, ['count' => $waiting]))
                ->color($waiting > 0 ? 'warning' : 'gray')
                ->url(FreelancerProfileResource::getUrl());
        }

        if ($user->can('clients.view')) {
            $stats[] = Stat::make(__('Customers'), Client::query()->count())->url(ClientResource::getUrl());
        }

        if ($user->can('requests.view')) {
            $active = [AssignmentStatus::Assigned, AssignmentStatus::Confirmed];
            $now = now();
            $stats[] = Stat::make(__('Upcoming assignments'), Assignment::query()->whereIn('status', $active)
                ->whereHas('shift', fn ($q) => $q->where('starts_at', '>', $now))->count())
                ->url(ShiftResource::getUrl());
            $stats[] = Stat::make(__('Completed assignments'), Assignment::query()
                ->where(fn ($q) => $q->where('status', AssignmentStatus::Completed)
                    ->orWhere(fn ($q) => $q->whereIn('status', $active)->whereHas('shift', fn ($s) => $s->where('ends_at', '<', $now))))
                ->count())
                ->description(__('All time'));
        }

        return $stats;
    }
}
