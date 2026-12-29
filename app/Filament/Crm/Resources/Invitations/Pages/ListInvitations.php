<?php

namespace App\Filament\Crm\Resources\Invitations\Pages;

use App\Filament\Crm\Resources\FreelancerProfiles\FreelancerProfileResource;
use App\Filament\Crm\Resources\Invitations\InvitationResource;
use Filament\Resources\Pages\ListRecords;

class ListInvitations extends ListRecords
{
    protected static string $resource = InvitationResource::class;

    /** @return array<string, string> */
    public function getBreadcrumbs(): array
    {
        return [FreelancerProfileResource::getUrl() => FreelancerProfileResource::getPluralModelLabel(), __('Invitations')];
    }

    protected function getHeaderActions(): array
    {
        return [InvitationResource::inviteAction()];
    }
}
