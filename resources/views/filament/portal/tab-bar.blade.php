{{-- Phones and tablets: the four screens used every week, one tap away. "More" opens the full menu. --}}
@if (auth()->check() && request()->routeIs('filament.portal.pages.*'))
    @php
        $tabs = [
            [\App\Filament\Portal\Pages\Dashboard::class, __('Home'), 'heroicon-o-home', 'dashboard'],
            [\App\Filament\Portal\Pages\MyAssignments::class, __('Assignments'), 'heroicon-o-briefcase', 'assignments*'],
            [\App\Filament\Portal\Pages\MyTimesheets::class, __('Hours'), 'heroicon-o-clock', 'timesheets'],
            [\App\Filament\Portal\Pages\MyPayments::class, __('Payments'), 'heroicon-o-banknotes', 'payments'],
        ];
        $waiting = \App\Filament\Portal\Pages\MyTimesheets::getNavigationBadge();
        $elsewhere = true;
    @endphp
    <nav class="sp-tabs" aria-label="{{ __('Main menu') }}" x-data>
        @foreach ($tabs as [$page, $label, $icon, $route])
            @php
                $active = request()->routeIs('filament.portal.pages.'.$route);
                $elsewhere = $elsewhere && ! $active;
            @endphp
            <a href="{{ $page::getUrl() }}" @class(['sp-tabs__item', 'is-active' => $active]) @if ($active) aria-current="page" @endif>
                <x-filament::icon :icon="$icon" class="sp-tabs__icon" />
                <span>{{ $label }}</span>
                @if ($page === \App\Filament\Portal\Pages\MyTimesheets::class && $waiting)
                    <b class="sp-tabs__count">{{ $waiting }}</b>
                @endif
            </a>
        @endforeach
        <button type="button" @class(['sp-tabs__item', 'is-active' => $elsewhere]) aria-controls="fi-main-sidebar" x-on:click="$store.sidebar.open($event.currentTarget)">
            <x-filament::icon icon="heroicon-o-bars-3" class="sp-tabs__icon" />
            <span>{{ __('More') }}</span>
        </button>
    </nav>
@endif
