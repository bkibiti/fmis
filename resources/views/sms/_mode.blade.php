@if ($live)
    <span class="sms-mode sms-mode--live"><i class="bi bi-broadcast" aria-hidden="true"></i> {{ __('Live') }}</span>
@else
    <span class="sms-mode sms-mode--test"><i class="bi bi-cone-striped" aria-hidden="true"></i> {{ __('Test mode') }}</span>
@endif
