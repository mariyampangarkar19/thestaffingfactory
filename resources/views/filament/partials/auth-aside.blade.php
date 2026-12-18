@php
    $agency = app(\App\Tenancy\TenantContext::class)->tenant()?->name ?? \App\Support\Branding::name();
    $portal = filament()->getCurrentPanel()?->getId() === 'portal';
    $points = $portal
        ? [__('See where and when you work next'), __('Submit your hours from your phone'), __('Follow every payment until it is paid')]
        : [__('Customer requests from the website, phone and WhatsApp in one list'), __('Assign approved freelancers, with clash and availability checks'), __('Approve hours and pay freelancers by mobile money or bank')];
@endphp
<aside class="sp-auth-aside" aria-label="{{ $agency }}">
    <div class="sp-auth-aside__brand">
        @if ($logo = \App\Support\AgencyBranding::logoUrl())
            <img src="{{ $logo }}" alt="" class="sp-auth-aside__logo">
        @else
            <span class="sp-auth-aside__mark" aria-hidden="true">{{ mb_strtoupper(mb_substr($agency, 0, 1)) }}</span>
        @endif
        <span>{{ $agency }}</span>
    </div>

    <div class="sp-auth-aside__body">
        <p class="sp-auth-aside__eyebrow">{{ $portal ? __('Freelancer portal') : __('Agency workspace') }}</p>
        <h2 class="sp-auth-aside__title">{{ $portal ? __('Your work, in your pocket.') : __('Every shift staffed. Every hour accounted for.') }}</h2>
        <ul class="sp-auth-aside__points">
            @foreach ($points as $point)
                <li>{{ $point }}</li>
            @endforeach
        </ul>
    </div>

    @if (\App\Support\Branding::showPoweredBy())
        <p class="sp-auth-aside__foot">{{ __('Powered by :name', ['name' => \App\Support\Branding::name()]) }}@if (\App\Support\Branding::tagline()) · {{ \App\Support\Branding::tagline() }}@endif</p>
    @endif
</aside>
