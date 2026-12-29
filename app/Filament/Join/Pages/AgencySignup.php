<?php

namespace App\Filament\Join\Pages;

use App\Actions\Platform\RegisterAgency;
use App\Actions\Team\CreateStaffMember;
use App\Models\Tenant;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Pages\SimplePage;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\Wizard;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * Public sign-up for a new agency, in six short steps. Ends with the agency's own address and a sign-in link.
 */
class AgencySignup extends SimplePage
{
    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill([
            'default_locale' => app()->getLocale(),
            'country_code' => 'CM',
            'currency' => 'XAF',
            'primary_color' => '#006876',
            'people_sources' => ['import'],
            'invites' => [],
        ]);
    }

    public function getTitle(): string|Htmlable
    {
        return __('Create your agency workspace');
    }

    public function getHeading(): string|Htmlable|null
    {
        return __('Create your agency workspace');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return __('Six short steps. You can change everything later in your settings.');
    }

    public function getMaxWidth(): Width|string|null
    {
        return Width::FourExtraLarge;
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Wizard::make([
                    $this->accountStep(),
                    $this->agencyStep(),
                    $this->brandStep(),
                    $this->peopleStep(),
                    $this->teamStep(),
                    $this->reviewStep(),
                ])
                    ->submitAction(Action::make('create')->label(__('Create my workspace'))->submit('create')),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([Form::make([EmbeddedSchema::make('form')])->id('form')->livewireSubmitHandler('create')]);
    }

    private function accountStep(): Step
    {
        return Step::make(__('You'))
            ->icon('heroicon-o-user')
            ->schema([
                Grid::make(2)->schema([
                    TextInput::make('owner_name')->label(__('Your full name'))->required()->maxLength(120),
                    TextInput::make('owner_phone')->label(__('Your phone'))->tel()->maxLength(40),
                    TextInput::make('owner_email')->label(__('Work email'))->email()->required()->maxLength(190)
                        ->rule(CreateStaffMember::freeEmailRule(...)),
                    Select::make('default_locale')->label(__('Language'))->options(['fr' => 'Français', 'en' => 'English'])->required()->native(false),
                    TextInput::make('password')->label(__('Password'))->password()->revealable()->required()
                        ->rule(Password::min(10)->letters()->numbers())->same('password_confirmation'),
                    TextInput::make('password_confirmation')->label(__('Confirm password'))->password()->revealable()->required()->dehydrated(false),
                ]),
                Text::make(__('You will be the owner of the workspace. You can add your team in step 5.'))->color('gray'),
            ]);
    }

    private function agencyStep(): Step
    {
        return Step::make(__('Your agency'))
            ->icon('heroicon-o-building-office-2')
            ->schema([
                Grid::make(2)->schema([
                    TextInput::make('agency_name')->label(__('Agency name'))->required()->maxLength(120)
                        ->live(onBlur: true)
                        ->afterStateUpdated(function (Set $set, Get $get, ?string $state): void {
                            if (blank($get('slug'))) {
                                $set('slug', Str::limit(Str::slug((string) $state), 40, ''));
                            }
                        }),
                    TextInput::make('slug')->label(__('Your address'))->required()
                        ->prefix(preg_replace('#^https?://#', '', rtrim(url('/'), '/')).'/')
                        ->minLength(3)->maxLength(40)
                        ->regex('/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/')
                        ->notIn(RegisterAgency::RESERVED_SLUGS)
                        ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail): void {
                            if (Tenant::lookupBySlug(Str::lower((string) $value)) !== null) {
                                $fail(__('This address is already taken.'));
                            }
                        })
                        ->helperText(__('Lower-case letters, numbers and dashes. Your team and freelancers sign in here.')),
                    Select::make('country_code')->label(__('Country'))->required()->native(false)->live()
                        ->options([
                            'CM' => 'Cameroun / Cameroon', 'GA' => 'Gabon', 'CI' => "Côte d'Ivoire", 'SN' => 'Sénégal / Senegal',
                            'NG' => 'Nigeria', 'GH' => 'Ghana', 'AE' => 'United Arab Emirates', 'FR' => 'France',
                        ])
                        ->afterStateUpdated(fn (Set $set, ?string $state) => $set('currency', RegisterAgency::COUNTRIES[$state][1] ?? 'USD')),
                    TextInput::make('city')->label(__('City'))->maxLength(80),
                    TextInput::make('address')->label(__('Office address'))->maxLength(190),
                    TextInput::make('agency_phone')->label(__('Agency phone'))->tel()->maxLength(40),
                ]),
            ]);
    }

    private function brandStep(): Step
    {
        return Step::make(__('Brand'))
            ->icon('heroicon-o-swatch')
            ->schema([
                Grid::make(2)->schema([
                    FileUpload::make('logo')->label(__('Logo'))->image()->disk('public')->directory('signup-logos')
                        ->maxSize(1024)->imagePreviewHeight('80')
                        ->helperText(__('PNG or JPG, up to 1 MB. Shown on your sign-in page and menus.')),
                    Grid::make(1)->schema([
                        ColorPicker::make('primary_color')->label(__('Main colour')),
                        Select::make('currency')->label(__('Currency'))->required()->native(false)
                            ->options(['XAF' => 'FCFA (XAF)', 'XOF' => 'FCFA (XOF)', 'NGN' => 'Naira (NGN)', 'GHS' => 'Cedi (GHS)', 'AED' => 'Dirham (AED)', 'EUR' => 'Euro (EUR)', 'USD' => 'US dollar (USD)']),
                    ]),
                ]),
            ]);
    }

    private function peopleStep(): Step
    {
        return Step::make(__('Your people'))
            ->icon('heroicon-o-users')
            ->schema([
                CheckboxList::make('people_sources')->label(__('How will you add your freelancers?'))
                    ->required()->live()
                    ->options([
                        'import' => __('Import my list from Excel or CSV'),
                        'manual' => __('Add them one by one'),
                        'website' => __('Receive sign-ups from our website'),
                    ])
                    ->descriptions([
                        'import' => __('Upload the list you already keep. You can export it again at any time.'),
                        'manual' => __('Type in each person from the Freelancers page.'),
                        'website' => __('Candidates register on your website and arrive here for review, with their quiz result. Optional, you can switch it on later.'),
                    ]),
                Radio::make('team_size')->label(__('How many freelancers do you manage?'))->inline()
                    ->options(['under_50' => __('Under 50'), '50_200' => '50 – 200', '200_500' => '200 – 500', 'over_500' => __('Over 500')]),
            ]);
    }

    private function teamStep(): Step
    {
        return Step::make(__('Your team'))
            ->icon('heroicon-o-user-group')
            ->schema([
                Text::make(__('Optional. Each person gets an email to choose their own password. You can do this later from the Team page.'))->color('gray'),
                Repeater::make('invites')->hiddenLabel()
                    ->addActionLabel(__('Add a colleague'))
                    ->defaultItems(0)->maxItems(10)
                    ->columns(3)
                    ->schema([
                        TextInput::make('name')->label(__('Name'))->maxLength(120),
                        TextInput::make('email')->label(__('Email'))->email()->required()->maxLength(190)->distinct()
                            ->different('data.owner_email', isStatePathAbsolute: true)->rule(CreateStaffMember::freeEmailRule(...)),
                        Select::make('role')->label(__('Role'))->required()->native(false)->default('manager')
                            ->options(['admin' => __('Admin'), 'manager' => __('Manager'), 'staff' => __('Staff'), 'viewer' => __('Read only')]),
                    ]),
            ]);
    }

    private function reviewStep(): Step
    {
        return Step::make(__('Review'))
            ->icon('heroicon-o-check-badge')
            ->schema([
                Text::make(fn (Get $get) => new HtmlString(view('filament.join.review', [
                    'data' => collect(['owner_name', 'owner_email', 'agency_name', 'slug', 'country_code', 'city', 'currency', 'primary_color', 'people_sources', 'invites'])
                        ->mapWithKeys(fn (string $key) => [$key => $get($key)])->all(),
                    'base' => config('platform.base_domain'),
                ])->render())),
                Toggle::make('accept_terms')->label(__('I accept the terms of service and the privacy policy'))->accepted()->dehydrated(false),
            ]);
    }

    public function create(): void
    {
        $tenant = app(RegisterAgency::class)->handle($this->form->getState());

        $this->redirect(URL::temporarySignedRoute('filament.join.ready', now()->addHour(), ['agency' => $tenant->slug]));
    }
}
