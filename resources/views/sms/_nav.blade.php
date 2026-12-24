{{-- Heading, "New message" and the three tabs shared by the SMS pages. Needs $live. --}}
@php
    $smsTabs = [
        ['sms.index', __('Messages'), __('Messages')],
        ['sms.templates', __('Reminders'), __('Reminders')],
        ['sms.purchases', __('SMS credit'), __('Credit')],
        ['sms.setup', __('Usage and set-up'), __('Set-up')],
    ];
@endphp
<header class="sms-head">
    <h1>{{ __('SMS') }}</h1>
    @include('sms._mode')
    @can('Send SMS')
        <a href="{{ route('sms.send') }}" class="sd-btn sd-btn--primary sms-head__new">
            <i class="bi bi-plus-lg" aria-hidden="true"></i>
            <span class="d-none d-md-inline">{{ __('New message') }}</span><span class="d-md-none">{{ __('New') }}</span>
        </a>
    @endcan
</header>

<nav class="sms-tabs" aria-label="{{ __('SMS') }}">
    @foreach ($smsTabs as [$route, $label, $shortLabel])
        @php $on = request()->routeIs($route); @endphp
        <a href="{{ route($route) }}" class="{{ $on ? 'is-on' : '' }}" @if ($on) aria-current="page" @endif>
            <span class="d-none d-md-inline">{{ $label }}</span><span class="d-md-none">{{ $shortLabel }}</span>
        </a>
    @endforeach
</nav>
