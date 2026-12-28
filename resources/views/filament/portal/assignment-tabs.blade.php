<x-filament::tabs :label="__('Show')">
    <x-filament::tabs.item :active="$this->show === 'upcoming'" wire:click="showList('upcoming')">{{ __('Upcoming') }}</x-filament::tabs.item>
    <x-filament::tabs.item :active="$this->show === 'past'" wire:click="showList('past')">{{ __('Past') }}</x-filament::tabs.item>
</x-filament::tabs>
