{{-- Next to the agency name: every workspace this freelancer belongs to. Shown only when there is more than one. --}}
@php
    $member = filament()->auth()->user();
    $workspaces = $member?->account?->workspaces() ?? collect();
    $current = app(\App\Tenancy\TenantContext::class)->tenant()?->slug;
@endphp
@if ($workspaces->count() > 1)
    <x-filament::dropdown placement="bottom-start" teleport class="sp-switch">
        <x-slot name="trigger">
            <button type="button" class="sp-switch__btn" aria-label="{{ __('Switch workspace') }}" title="{{ __('Switch workspace') }}">
                <x-filament::icon icon="heroicon-m-chevron-up-down" class="sp-switch__icon" />
            </button>
        </x-slot>
        <x-filament::dropdown.header>{{ __('Your workspaces') }}</x-filament::dropdown.header>
        <x-filament::dropdown.list>
            @foreach ($workspaces as $workspace)
                <x-filament::dropdown.list.item
                    tag="a"
                    :href="route('filament.portal.pages.dashboard', ['workspace' => $workspace->slug])"
                    :icon="$workspace->slug === $current ? 'heroicon-m-check' : 'heroicon-m-building-office-2'"
                    :color="$workspace->slug === $current ? 'primary' : 'gray'"
                    :aria-current="$workspace->slug === $current ? 'true' : null"
                >{{ $workspace->name }}</x-filament::dropdown.list.item>
            @endforeach
        </x-filament::dropdown.list>
    </x-filament::dropdown>
@endif
