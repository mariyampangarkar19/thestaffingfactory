<?php

namespace App\Filament\Crm\Resources\FreelancerProfiles\Pages;

use App\Actions\Freelancers\FreelancerListFile;
use App\Filament\Crm\Resources\FreelancerProfiles\FreelancerProfileResource;
use App\Filament\Crm\Resources\Invitations\InvitationResource;
use App\Models\WorkspaceInvitation;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Storage;

class ListFreelancerProfiles extends ListRecords
{
    protected static string $resource = FreelancerProfileResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make([
                Action::make('invitations')
                    ->label(fn () => __('Open invitations (:count)', ['count' => WorkspaceInvitation::query()->whereNull('accepted_at')->count()]))
                    ->icon('heroicon-o-envelope-open')
                    ->url(fn () => InvitationResource::getUrl()),
                $this->importAction(),
                Action::make('export')
                    ->label(__('Export list'))
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('gray')
                    ->visible(fn () => auth()->user()?->can('freelancers.view') ?? false)
                    ->action(fn () => response()->download(app(FreelancerListFile::class)->export(), 'freelancers-'.now()->format('Y-m-d').'.xlsx')->deleteFileAfterSend()),
            ])->label(__('More'))->icon('heroicon-o-ellipsis-vertical')->button()->color('gray'),
            CreateAction::make()->color('gray'),
            InvitationResource::inviteAction(),
        ];
    }

    private function importAction(): Action
    {
        return Action::make('import')
            ->label(__('Import list'))
            ->icon('heroicon-o-arrow-up-tray')
            ->color('gray')
            ->visible(fn () => auth()->user()?->can('freelancers.manage') ?? false)
            ->modalHeading(__('Import your freelancer list'))
            ->modalDescription(__('Upload an Excel or CSV file with one person per row. The first row holds the column names: First name, Last name, Email, Phone, WhatsApp, City, Country, Positions, Status. People already in the list (same email or phone) are updated, not added twice. New people are added as approved.'))
            ->modalSubmitActionLabel(__('Import'))
            ->schema([
                FileUpload::make('file')
                    ->label(__('File'))
                    ->disk('local')
                    ->directory('imports')
                    ->preserveFilenames(false)
                    ->acceptedFileTypes(['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
                    ->maxSize(5120)
                    ->required(),
            ])
            ->extraModalFooterActions([
                Action::make('template')
                    ->label(__('Download the template'))
                    ->link()
                    ->action(fn () => response()->download(app(FreelancerListFile::class)->template(), 'freelancer-list-template.xlsx')->deleteFileAfterSend()),
            ])
            ->action(function (array $data): void {
                $disk = Storage::disk('local');
                $path = (string) $data['file'];

                try {
                    $result = app(FreelancerListFile::class)->import($disk->path($path), pathinfo($path, PATHINFO_EXTENSION));
                } finally {
                    $disk->delete($path);
                }

                $body = __(':created added, :updated updated.', ['created' => $result['created'], 'updated' => $result['updated']]);
                if ($result['skipped'] !== []) {
                    $body .= ' '.__(':count rows skipped:', ['count' => count($result['skipped'])]).' '.implode(' ', array_slice($result['skipped'], 0, 5));
                }

                Notification::make()
                    ->title(__('List imported'))
                    ->body($body)
                    ->color($result['skipped'] === [] ? 'success' : 'warning')
                    ->icon($result['skipped'] === [] ? 'heroicon-o-check-circle' : 'heroicon-o-exclamation-triangle')
                    ->persistent($result['skipped'] !== [])
                    ->send();
            });
    }
}
