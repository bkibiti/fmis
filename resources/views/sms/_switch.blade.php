{{-- On/off switch of one reminder. Needs $tpl. --}}
<form action="{{ route('sms.templates.switch', $tpl->key) }}" method="POST" class="form-check form-switch sms-switch">
    @csrf
    @method('PUT')
    <input class="form-check-input js-submit" type="checkbox" role="switch" name="enabled" value="1" autocomplete="off"
        aria-label="{{ __('Send') }}: {{ $tpl->name() }}" @checked($tpl->enabled) @cannot('Send SMS') disabled @endcannot>
</form>
