@php
    $label = trim((string) ($name ?? ''));
    $palette = ['#c6a04a', '#2e9b45', '#d64545', '#3d7ec7', '#7a62b5', '#c46a2f'];
    $letter = $label === '' ? '?' : mb_strtoupper(mb_substr($label, 0, 1));
    $color = $palette[abs(crc32(mb_strtolower($label))) % count($palette)];
@endphp

@if ($system ?? false)
    <span class="fc-avatar is-system" title="{{ $label !== '' ? $label : __('filament-chatter::chatter.messages.system') }}" aria-hidden="true">
        <svg class="fc-icon" viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.8">
            <circle cx="12" cy="12" r="3"></circle>
            <path d="M12 3.5v2.2M12 18.3V20.5M3.5 12h2.2M18.3 12h2.2M6.1 6.1l1.6 1.6M16.3 16.3l1.6 1.6M17.9 6.1l-1.6 1.6M7.7 16.3l-1.6 1.6"></path>
        </svg>
    </span>
@else
    <span class="fc-avatar" style="background: {{ $color }}" title="{{ $label }}">{{ $letter }}</span>
@endif
