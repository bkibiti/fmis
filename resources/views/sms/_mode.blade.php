@if ($live)
    <span class="sms-mode sms-mode--live"><i class="bi bi-broadcast" aria-hidden="true"></i> {{ __('Live') }}</span>
@else
    <a href="{{ route('sms.setup') }}" class="sms-mode sms-mode--test">{{ __('Test mode') }}<span class="d-none d-md-inline">: {{ __('nothing is sent') }}</span></a>
@endif
