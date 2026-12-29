<?php

namespace App\Filament\Crm\Resources\Invitations;

use App\Actions\Freelancers\InviteFreelancer;
use App\Exceptions\DomainRuleViolation;
use App\Filament\Crm\Resources\BaseResource;
use App\Filament\Crm\Resources\Invitations\Pages\ListInvitations;
use App\Filament\Support\RunsDomainActions;
use App\Models\FreelancerProfile;
use App\Models\WorkspaceInvitation;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Freelancers who were invited and have not joined yet. Opened from the Freelancers page, not from the menu.
 */
class InvitationResource extends BaseResource
{
    protected static ?string $model = WorkspaceInvitation::class;

    protected static ?string $slug = 'invitations';

    private const MAX_AT_ONCE = 50;

    protected static bool $shouldRegisterNavigation = false;

    public static function getModelLabel(): string
    {
        return __('Invitation');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Invitations');
    }

    /** @return Builder<WorkspaceInvitation> */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereNull('accepted_at')->with('inviter');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sent_at', 'desc')
            ->columns([
                TextColumn::make('email')->label(__('Email'))->weight('medium')->searchable(),
                TextColumn::make('state')->label(__('Status'))->badge()
                    ->state(fn (WorkspaceInvitation $record) => $record->expires_at->isPast() ? __('Expired') : __('Waiting'))
                    ->color(fn (WorkspaceInvitation $record) => $record->expires_at->isPast() ? 'danger' : 'warning'),
                TextColumn::make('sent_at')->label(__('Sent'))->since()->dateTimeTooltip()->sortable(),
                TextColumn::make('inviter.name')->label(__('Invited by'))->placeholder('—'),
            ])
            ->recordActions([
                Action::make('resend')->label(__('Send again'))->icon('heroicon-o-paper-airplane')
                    ->visible(fn (WorkspaceInvitation $record) => auth()->user()->can('update', $record))
                    ->requiresConfirmation()->modalDescription(__('They get a new link. The old one stops working.'))
                    ->action(fn (WorkspaceInvitation $record) => RunsDomainActions::run(
                        fn () => app(InviteFreelancer::class)->handle($record->email, auth()->user(), $record->freelancerProfile),
                        __('Invitation sent'),
                    )),
                Action::make('cancel')->label(__('Cancel invitation'))->icon('heroicon-o-x-mark')->color('danger')
                    ->visible(fn (WorkspaceInvitation $record) => auth()->user()->can('update', $record))
                    ->requiresConfirmation()
                    ->action(fn (WorkspaceInvitation $record) => RunsDomainActions::run(
                        fn () => app(InviteFreelancer::class)->cancel($record),
                        __('Invitation cancelled'),
                    )),
            ])
            ->emptyStateIcon('heroicon-o-envelope')
            ->emptyStateHeading(__('No open invitations'))
            ->emptyStateDescription(__('Everyone you invited has joined.'));
    }

    public static function getPages(): array
    {
        return ['index' => ListInvitations::route('/')];
    }

    /** Freelancers page: invite one or many people by email. */
    public static function inviteAction(): Action
    {
        return Action::make('invite')
            ->label(__('Invite freelancers'))->icon('heroicon-o-envelope')
            ->visible(fn () => auth()->user()->can('create', WorkspaceInvitation::class))
            ->modalDescription(__('Each person gets an email with a link to join this workspace. They confirm their email with a code and choose a password. People who already use the app with another agency keep their account.'))
            ->modalSubmitActionLabel(__('Send invitations'))
            ->schema([
                Textarea::make('emails')->label(__('Emails'))->rows(4)->required()->maxLength(8000)
                    ->placeholder("ama@example.com\nkofi@example.com")
                    ->helperText(__('One per line, or separated by commas. Up to :max at a time.', ['max' => self::MAX_AT_ONCE]))
                    ->rule(fn () => function (string $attribute, mixed $value, Closure $fail): void {
                        $emails = self::split((string) $value);
                        $wrong = array_filter($emails, fn (string $email) => filter_var($email, FILTER_VALIDATE_EMAIL) === false);

                        if ($wrong !== []) {
                            $fail(__('Not a valid email: :list', ['list' => implode(', ', array_slice($wrong, 0, 3))]));
                        } elseif (count($emails) > self::MAX_AT_ONCE) {
                            $fail(__('Invite up to :max people at a time.', ['max' => self::MAX_AT_ONCE]));
                        }
                    }),
            ])
            ->action(fn (array $data) => self::invite(array_fill_keys(self::split($data['emails']), null)));
    }

    /**
     * Sends the invitations one by one, so one refused email does not stop the others.
     *
     * @param  array<string, FreelancerProfile|null>  $people  email => their record, when the agency already has one
     */
    public static function invite(array $people): void
    {
        $refused = [];

        foreach ($people as $email => $profile) {
            try {
                app(InviteFreelancer::class)->handle($email, auth()->user(), $profile);
            } catch (DomainRuleViolation $e) {
                $refused[] = str_contains($e->getMessage(), $email) ? $e->getMessage() : $email.': '.$e->getMessage();
            }
        }

        Notification::make()
            ->title(trans_choice('{0} No invitation sent|{1} :count invitation sent|[2,*] :count invitations sent', count($people) - count($refused)))
            ->body(implode(' ', array_slice($refused, 0, 5)) ?: null)
            ->status($refused === [] ? 'success' : 'warning')
            ->persistent($refused !== [])
            ->send();
    }

    /** @return list<string> */
    private static function split(string $text): array
    {
        return array_values(array_unique(preg_split('/[\s,;]+/', Str::lower($text), -1, PREG_SPLIT_NO_EMPTY) ?: []));
    }
}
