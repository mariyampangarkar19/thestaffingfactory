<?php

namespace App\Filament\Crm\Pages;

use App\Actions\Platform\UpdateAgencyFeature;
use App\Tenancy\TenantContext;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use UnitEnum;

/**
 * Agency settings: optional features the owner switches on or off for the whole agency.
 */
class AgencySettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-adjustments-horizontal';

    protected static ?int $navigationSort = 90;

    protected static ?string $slug = 'agency-settings';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can('settings.manage') ?? false;
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('Settings');
    }

    public static function getNavigationLabel(): string
    {
        return __('Agency settings');
    }

    public function getTitle(): string
    {
        return __('Agency settings');
    }

    public function mount(): void
    {
        $this->form->fill([
            'website_signups' => app(TenantContext::class)->require()->acceptsWebsiteSignups(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make(__('How freelancers get into your list'))
                    ->description(__('You can always add people by hand, or import and export your list as an Excel file from the Freelancers page.'))
                    ->schema([
                        Toggle::make('website_signups')
                            ->label(__('Receive sign-ups from our website'))
                            ->live()
                            ->helperText(__('Turn this on if candidates register through a form on your own website. Each sign-up then arrives here for review, with its quiz result. Leave it off if you only manage your own list.')),
                        Text::make(__('Connecting your website needs a connection key from us. Ask us once you switch this on.'))
                            ->color('gray')
                            ->visible(fn ($get) => (bool) $get('website_signups')),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')->label(__('Save'))->submit('save'),
                    ]),
                ]),
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        app(UpdateAgencyFeature::class)->handle('website_signups', (bool) $data['website_signups']);

        Notification::make()->title(__('Saved'))->success()->send();
    }
}
