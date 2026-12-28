<x-filament-panels::page>
    <div class="sp-next">
        <article class="sp-next__card" aria-labelledby="sp-shift-day">
            <p class="sp-next__eyebrow">{{ $shift['position'] }}</p>
            <h2 id="sp-shift-day" class="sp-next__day">{{ $shift['day'] }}</h2>
            <p class="sp-next__hours">{{ $shift['hours'] }}</p>
        </article>

        <x-filament::section>
            <dl class="sp-facts">
                <div><dt>{{ __('Status') }}</dt><dd><x-filament::badge :color="$status->getColor()">{{ $status->getLabel() }}</x-filament::badge></dd></div>
                <div><dt>{{ __('Event') }}</dt><dd>{{ $shift['event'] }}</dd></div>
                <div><dt>{{ __('Customer') }}</dt><dd>{{ $shift['client'] }}</dd></div>
                <div><dt>{{ __('Place') }}</dt><dd>{{ $shift['place'] ?: '—' }}</dd></div>
                @if ($break > 0)
                    <div><dt>{{ __('Break') }}</dt><dd>{{ __(':count minutes', ['count' => $break]) }}</dd></div>
                @endif
                @if ($pay)
                    <div><dt>{{ __('Pay per hour') }}</dt><dd>{{ $pay }}</dd></div>
                @endif
                @if ($timesheet)
                    <div><dt>{{ __('Your hours') }}</dt><dd>{{ $hours }} · {{ $timesheet->status->getLabel() }}</dd></div>
                @endif
                @if ($shift['notes'])
                    <div class="sp-facts__wide"><dt>{{ __('Instructions') }}</dt><dd>{{ $shift['notes'] }}</dd></div>
                @endif
            </dl>
        </x-filament::section>

        @if ($awaitingHours)
            <x-filament::button tag="a" size="lg" :href="\App\Filament\Portal\Pages\MyTimesheets::getUrl()">{{ __('Submit hours') }}</x-filament::button>
        @endif
    </div>
</x-filament-panels::page>
