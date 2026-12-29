<?php

namespace App\Filament\Portal\Auth;

use App\Actions\Freelancers\ConfirmInvitationEmail;
use App\Actions\Freelancers\JoinWorkspace;
use App\Exceptions\DomainRuleViolation;
use App\Models\Account;
use App\Models\WorkspaceInvitation;
use App\Tenancy\TenantContext;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use DanHarrin\LivewireRateLimiting\WithRateLimiting;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\SimplePage;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Locked;

/**
 * Where the link in an invitation opens. Confirm the email with a one-time code, then:
 * someone new fills in their name and a password; someone with an account joins straight away.
 */
class JoinWorkspacePage extends SimplePage
{
    use WithRateLimiting;

    #[Locked]
    public string $token = '';

    /** start: ask for a code. code: type it. details: new person. gone: the link no longer works. */
    #[Locked]
    public string $step = 'start';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(string $token): void
    {
        $this->token = $token;
        $this->step = $this->invitation() === null ? 'gone' : 'start';
        $this->form->fill();
    }

    public function getTitle(): string|Htmlable
    {
        return $this->step === 'gone' ? __('This invitation no longer works') : __('Join :agency', ['agency' => $this->agency()]);
    }

    public function getSubheading(): string|Htmlable|null
    {
        $email = $this->invitation()?->email;

        return match ($this->step) {
            'start' => __('We will send a code to :email to make sure it is you.', ['email' => $email]),
            'code' => __('Enter the 6-digit code we sent to :email. It can take a minute to arrive.', ['email' => $email]),
            'details' => __('Your email is confirmed. Tell us who you are and choose a password.'),
            default => __('It was used already, cancelled, or is more than :days days old. Ask the agency to send a new one, or sign in if you have already joined.', ['days' => WorkspaceInvitation::VALID_DAYS]),
        };
    }

    public function hasTopbar(): bool
    {
        return false; // also when someone already signed in opens a link
    }

    public function hasLogo(): bool
    {
        return false; // the agency name is in the side panel
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            TextInput::make('code')->label(__('Code'))->required()->length(6)->regex('/^\d{6}$/')
                ->extraInputAttributes(['inputmode' => 'numeric', 'autocomplete' => 'one-time-code', 'class' => 'sp-code'])->autofocus()
                ->visible(fn () => $this->step === 'code'),
            Grid::make(['default' => 1, 'sm' => 2])->visible(fn () => $this->step === 'details')->schema([
                TextInput::make('first_name')->label(__('First name'))->required()->maxLength(120)->autocomplete('given-name')->autofocus(),
                TextInput::make('last_name')->label(__('Last name'))->required()->maxLength(120)->autocomplete('family-name'),
                TextInput::make('phone')->label(__('Phone'))->tel()->required()->maxLength(32)->autocomplete('tel')->columnSpanFull(),
                TextInput::make('password')->label(__('Password'))->password()->revealable()->required()
                    ->rule(Password::defaults())->same('password_confirmation')->autocomplete('new-password'),
                TextInput::make('password_confirmation')->label(__('Confirm password'))->password()->revealable()->required()
                    ->dehydrated(false)->autocomplete('new-password'),
            ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])->id('form')->livewireSubmitHandler('next')
                ->footer([
                    Actions::make([
                        Action::make('next')->submit('next')->label(fn () => match ($this->step) {
                            'start' => __('Send me the code'),
                            'code' => __('Confirm'),
                            default => __('Join :agency', ['agency' => $this->agency()]),
                        }),
                    ])->fullWidth()->visible(fn () => $this->step !== 'gone'),
                    Actions::make([
                        Action::make('resend')->label(__('Send a new code'))->link()->action(fn () => $this->sendCode()),
                    ])->alignCenter()->visible(fn () => $this->step === 'code'),
                    Actions::make([
                        Action::make('signIn')->label(__('Go to sign-in'))->url(fn () => filament()->getLoginUrl()),
                    ])->fullWidth()->visible(fn () => $this->step === 'gone'),
                ]),
        ]);
    }

    public function next(): void
    {
        try {
            $this->rateLimit(10);
        } catch (TooManyRequestsException $e) {
            $this->warn(__('Too many attempts. Try again in :seconds seconds.', ['seconds' => $e->secondsUntilAvailable]));

            return;
        }

        if ($this->invitation() === null) {
            $this->step = 'gone';

            return;
        }

        match ($this->step) {
            'start' => $this->sendCode(),
            'code' => $this->checkCode(),
            'details' => $this->join($this->form->getState()),
            default => null,
        };
    }

    private function sendCode(): void
    {
        try {
            app(ConfirmInvitationEmail::class)->send($this->invitation() ?? throw new DomainRuleViolation(__('This invitation is no longer valid. Ask the agency to send a new one.')));
            Notification::make()->title(__('Code sent'))->success()->send();
        } catch (DomainRuleViolation $e) {
            $this->warn($e->getMessage());

            if ($this->invitation()?->code_hash === null) {
                return; // nothing to type yet
            }
        }

        $this->step = 'code';
    }

    private function checkCode(): void
    {
        $invitation = $this->invitation();

        if (! app(ConfirmInvitationEmail::class)->check($invitation, (string) $this->form->getState()['code'])) {
            $this->addError('data.code', __('This code is wrong or has expired. Check it, or ask for a new one.'));

            return;
        }

        // $step is locked, so the browser cannot reach "details" without passing here.
        if (Account::findByVerifiedEmail($invitation->email) !== null) {
            $this->join();

            return;
        }

        $this->step = 'details';
        $profile = $invitation->freelancerProfile;
        $this->form->fill(['first_name' => $profile?->first_name, 'last_name' => $profile?->last_name, 'phone' => $profile?->phone]);
    }

    /** @param array<string, mixed>|null $details */
    private function join(?array $details = null): void
    {
        try {
            $member = app(JoinWorkspace::class)->accept($this->invitation(), $details);
        } catch (DomainRuleViolation $e) {
            $this->warn($e->getMessage());

            return;
        }

        Auth::guard('portal')->login($member);
        session()->regenerate();

        $this->redirect(route('filament.portal.pages.dashboard'));
    }

    private function invitation(): ?WorkspaceInvitation
    {
        return WorkspaceInvitation::findByToken($this->token);
    }

    private function agency(): string
    {
        return app(TenantContext::class)->require()->name;
    }

    private function warn(string $message): void
    {
        Notification::make()->title($message)->danger()->send();
    }
}
