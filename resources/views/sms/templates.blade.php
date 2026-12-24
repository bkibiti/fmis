@extends('layouts.master')

@section('content-title')
    {{ __('Automatic reminders') }}
@endsection

@section('content-sub-title')
    <li class="breadcrumb-item"><a href="{{ route('home') }}"><i class="bi bi-house"></i></a></li>
    <li class="breadcrumb-item"><a href="{{ route('sms.index') }}">{{ __('SMS') }}</a></li>
    <li class="breadcrumb-item active">{{ __('Automatic reminders') }}</li>
@endsection

{{-- On phones, ?edit=... shows the one reminder as a page of its own. --}}
@section('body_class', $editing ? 'ff-page-sms ff-page-sms-sub' : 'ff-page-sms')

@php
    $canEdit = auth()->user()->can('Send SMS');
    $on = $settings['sms_auto'] === '1';
    $times = [
        ['sms_send_time', 'time', __('Send time'), null, null],
        ['sms_days_before', 'number', __('Days before the due date'), 1, 14],
        ['sms_days_after', 'number', __('Days after the due date'), 1, 14],
        ['sms_summary_day', 'number', __('Arrears summary on day'), 1, 28],
        ['sms_unpaid_every', 'number', __('Unpaid loan reminder every (days)'), 1, 30],
    ];
@endphp

@section('content')
<div class="col-12 sms">
    <div class="sms-only-list sms-stack">
        @include('sms._nav')
    </div>

    {{-- When --}}
    <section class="sd-card sms-only-list">
        <form action="{{ route('sms.reminders.settings') }}" method="POST" id="sms-times">
            @csrf
            @method('PUT')
            <div class="sms-switchline">
                <div>
                    <h2 class="sms-title mb-1">{{ $on ? __('Reminders go out every day at :time', ['time' => $settings['sms_send_time']]) : __('Automatic reminders are off') }}</h2>
                    <p class="sd-muted">{{ __('Tanzania time. Each member gets each reminder only once.') }}</p>
                </div>
                <div class="form-check form-switch sms-switch">
                    <input class="form-check-input js-submit" type="checkbox" role="switch" name="sms_auto" value="1" aria-label="{{ __('Automatic reminders') }}"
                        @checked($on) @disabled(! $canEdit)>
                </div>
            </div>
            <div class="sms-when">
                <details class="sms-times" @if ($errors->hasAny(array_column($times, 0))) open @endif>
                    <summary class="sd-btn">{{ $canEdit ? __('Change times') : __('See times') }}</summary>
                    <div class="sms-times__fields">
                        @foreach ($times as [$name, $type, $label, $min, $max])
                            <label>
                                <span>{{ $label }}</span>
                                <input type="{{ $type }}" name="{{ $name }}" class="form-control" required value="{{ old($name, $settings[$name]) }}"
                                    @if ($type === 'time') step="300" @else min="{{ $min }}" max="{{ $max }}" inputmode="numeric" @endif @readonly(! $canEdit)>
                            </label>
                        @endforeach
                        @if ($canEdit)
                            <button type="submit" class="sd-btn sd-btn--primary">{{ __('Save') }}</button>
                        @endif
                    </div>
                </details>
                @if ($canEdit)
                    <button type="submit" form="sms-run" name="mode" value="preview" class="sd-btn">{{ __("See today's list") }}</button>
                @endif
            </div>
        </form>

        @if ($canEdit)
            <form action="{{ route('sms.reminders.run') }}" method="POST" id="sms-run">
                @csrf
                @if ($run = session('reminder_run'))
                    <div class="sms-rem__result" tabindex="-1" id="sms-run-result">
                        <strong>{{ $run['dry'] ? __('Preview: would go out today') : __('Done') }}</strong>
                        @forelse ($run['summary'] as $row)
                            <div class="sms-rem__line">
                                <span>{{ $row['name'] }}</span>
                                <span>
                                    {{ $row['count'] }}
                                    @if ($row['failed']) · <span class="text-danger">{{ __(':count failed', ['count' => $row['failed']]) }}</span> @endif
                                    @if ($row['skipped']) · <span class="text-body-secondary">{{ __(':count skipped', ['count' => $row['skipped']]) }}</span> @endif
                                </span>
                            </div>
                        @empty
                            <p class="sd-muted mb-0">{{ __('Nothing to send today.') }}</p>
                        @endforelse
                        @if ($run['dry'] && $run['preview'])
                            <details class="mt-2">
                                <summary>{{ __('Show the messages') }}</summary>
                                <ul class="sms-rem__preview">
                                    @foreach ($run['preview'] as $line)
                                        <li>{{ $line }}</li>
                                    @endforeach
                                </ul>
                            </details>
                        @endif
                        @if ($run['dry'] && collect($run['summary'])->sum('count') > 0)
                            <p class="sd-muted mt-3 mb-2">{{ __('Send it now instead of waiting for :time. Nothing is sent twice.', ['time' => $settings['sms_send_time']]) }}</p>
                            <button type="submit" name="mode" value="send" class="sd-btn sd-btn--primary"
                                onclick="return confirm(@js(__('Send the reminders for today now?')))">{{ __('Send now') }}</button>
                        @endif
                    </div>
                @endif
            </form>
        @endif
    </section>

    <div class="sms-halves">
        {{-- The reminders --}}
        <section class="rg-card sms-only-list" aria-label="{{ __('Automatic reminders') }}">
            @foreach (\App\Models\SmsTemplate::GROUPS as $group => $keys)
                <h2 class="sms-day">{{ __($group) }}</h2>
                @foreach ($keys as $key)
                    @php $tpl = $templates[$key]; @endphp
                    <div class="sms-rrow {{ $tpl->key === $current->key ? 'is-current' : '' }} {{ $tpl->enabled ? '' : 'is-off' }}">
                        <a href="{{ route('sms.templates', ['edit' => $key]) }}" @if ($tpl->key === $current->key) aria-current="true" @endif>
                            <strong>{{ $tpl->name() }}</strong>
                            <small>{{ $tpl->schedule($settings) }}</small>
                            @if ($parts[$key] > 1)
                                <small class="sms-rrow__long">{{ __('Long: :count SMS each', ['count' => $parts[$key]]) }}</small>
                            @endif
                        </a>
                        @include('sms._switch', ['tpl' => $tpl])
                    </div>
                @endforeach
            @endforeach
        </section>

        {{-- One reminder --}}
        <section class="sd-card sms-edit sms-only-edit" aria-label="{{ __('Edit reminder') }}">
            <a href="{{ route('sms.templates') }}" class="sms-back d-lg-none"><i class="bi bi-chevron-left" aria-hidden="true"></i> {{ __('Reminders') }}</a>
            <div class="sms-switchline">
                <div>
                    <h2 class="sms-title mb-1">{{ $current->name() }}</h2>
                    <p class="sd-muted">{{ $current->schedule($settings) }}</p>
                </div>
                <div class="d-lg-none">@include('sms._switch', ['tpl' => $current])</div>
            </div>
            <form action="{{ route('sms.templates.update', $current->key) }}" method="POST" class="sms-form" id="sms-editor">
                @csrf
                @method('PUT')
                <div>
                    <label for="tpl-body" class="form-label">{{ __('Message') }}</label>
                    <textarea id="tpl-body" name="body" class="form-control" rows="5" maxlength="459" required @readonly(! $canEdit)>{{ old('body', $current->body) }}</textarea>
                    @error('body') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                </div>
                @if ($canEdit)
                    <div>
                        <p class="sd-muted mb-2">{{ __('Tap to add a detail that is filled in for each member') }}</p>
                        <div class="sms-tags">
                            @foreach ($current->placeholders() as $ph)
                                <button type="button" class="sms-tag" data-tag="{{ $ph }}" title="{{ __(\App\Models\SmsTemplate::PLACEHOLDERS[$ph][0]) }}">{{ __(\App\Models\SmsTemplate::PLACEHOLDERS[$ph][2]) }}</button>
                            @endforeach
                        </div>
                    </div>
                @endif
                <div>
                    <p class="sd-muted mb-2">{{ __('Example of what a member reads') }}</p>
                    <p class="sms-bubble" id="tpl-preview"></p>
                    <p class="sd-muted mt-2" id="tpl-size"><span id="tpl-chars">0</span> {{ __('characters') }} · <span id="tpl-parts">1</span> SMS</p>
                </div>
                @if ($canEdit)
                    <a href="{{ route('sms.send', ['template' => $current->key]) }}" class="sd-btn sms-edit__send">{{ __('Send to members now') }}</a>
                    <div class="sms-actions">
                        <button type="submit" name="reset" value="1" class="sd-btn"
                            onclick="return confirm(@js(__('Put back the original wording?')))">{{ __('Reset wording') }}</button>
                        <button type="submit" class="sd-btn sd-btn--primary">{{ __('Save') }}</button>
                    </div>
                @endif
            </form>
        </section>
    </div>
</div>
@endsection

@push('page_scripts')
    @include('partials.notification')
    @include('sms._message_tools')
    <script>
        document.title = document.title.concat(" | {{ __('Automatic reminders') }}");

        (function () {
            var samples = @json($samples);
            var body = document.getElementById('tpl-body');

            function update() {
                var text = smsTools.fill(body.value, samples);
                var parts = smsTools.parts(text);
                document.getElementById('tpl-preview').textContent = text;
                document.getElementById('tpl-chars').textContent = text.length;
                document.getElementById('tpl-parts').textContent = parts;
                document.getElementById('tpl-size').classList.toggle('is-long', parts > 1);
            }

            document.querySelectorAll('.sms-tag').forEach(function (tag) {
                tag.addEventListener('click', function () { smsTools.insert(body, tag.dataset.tag); update(); });
            });
            body.addEventListener('input', update);
            update();

            // Switches save straight away
            document.querySelectorAll('.js-submit').forEach(function (box) {
                box.addEventListener('change', function () {
                    // A half-typed time must not travel with the switch
                    if (box.form.id === 'sms-times') box.form.querySelectorAll('.form-control').forEach(function (f) { f.value = f.defaultValue; });
                    box.form.submit();
                });
            });
        })();
    </script>
@endpush
