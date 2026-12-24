@php
    $sources = [
        'import' => __('Import my list from Excel or CSV'),
        'manual' => __('Add them one by one'),
        'website' => __('Receive sign-ups from our website'),
    ];
    $rows = [
        __('Owner') => trim(($data['owner_name'] ?? '').' · '.($data['owner_email'] ?? ''), ' ·'),
        __('Agency name') => $data['agency_name'] ?? '',
        __('Your address') => filled($data['slug'] ?? null) ? rtrim(preg_replace('#^https?://#', '', url('/')), '/').'/'.$data['slug'] : '',
        __('Country') => trim(($data['country_code'] ?? '').' · '.($data['city'] ?? ''), ' ·'),
        __('Currency') => $data['currency'] ?? '',
        __('How freelancers get in') => collect($data['people_sources'] ?? [])->map(fn ($s) => $sources[$s] ?? $s)->implode(', '),
        __('Your team') => trans_choice(':count colleague invited|:count colleagues invited', count($data['invites'] ?? []), ['count' => count($data['invites'] ?? [])]),
    ];
@endphp
<dl style="display:grid;grid-template-columns:minmax(8rem,auto) 1fr;gap:.5rem 1.25rem;margin:0;font-size:.875rem">
    @foreach ($rows as $label => $value)
        <dt style="color:#556570">{{ $label }}</dt>
        <dd style="margin:0;font-weight:500;color:#0b2545">
            @if ($label === __('Your address') && filled($data['primary_color'] ?? null))
                <span style="display:inline-block;width:.75rem;height:.75rem;border-radius:3px;vertical-align:middle;margin-right:.35rem;background:{{ preg_match('/^#[0-9a-fA-F]{3,8}$/', $data['primary_color']) ? $data['primary_color'] : '#006876' }}"></span>
            @endif
            {{ $value !== '' ? $value : '—' }}
        </dd>
    @endforeach
</dl>
