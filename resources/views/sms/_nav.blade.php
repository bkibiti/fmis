{{-- Tabs shared by the SMS pages --}}
@php
    $smsTabs = array_filter([
        ['sms.index', 'sms.index', 'bi-speedometer2', __('Overview')],
        auth()->user()->can('Send SMS') ? ['sms.send', 'sms.send*', 'bi-chat-text', __('Send message')] : null,
        ['sms.log', 'sms.log', 'bi-list-ul', __('Message log')],
        ['sms.templates', 'sms.templates*', 'bi-alarm', __('Reminders')],
        auth()->user()->can('Send SMS') ? ['sms.test.form', 'sms.test*', 'bi-send', __('Test SMS')] : null,
    ]);
@endphp
<nav class="sms-tabs" aria-label="{{ __('SMS') }}">
    @foreach ($smsTabs as [$route, $pattern, $icon, $label])
        @php $on = request()->routeIs($pattern); @endphp
        <a href="{{ route($route) }}" class="{{ $on ? 'is-on' : '' }}" @if ($on) aria-current="page" @endif>
            <i class="bi {{ $icon }}" aria-hidden="true"></i> {{ $label }}
        </a>
    @endforeach
</nav>
