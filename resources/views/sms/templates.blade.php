@extends('layouts.master')

@section('content-title')
    {{ __('Automatic reminders') }}
@endsection

@section('content-sub-title')
    <li class="breadcrumb-item"><a href="{{ route('home') }}"><i class="bi bi-house"></i></a></li>
    <li class="breadcrumb-item"><a href="{{ route('sms.index') }}">{{ __('SMS') }}</a></li>
    <li class="breadcrumb-item active">{{ __('Automatic reminders') }}</li>
@endsection

@section('body_class', 'ff-page-sms')

@php
    $samples = collect(\App\Models\SmsTemplate::PLACEHOLDERS)->map(fn ($p) => $p[1])->all();
    $canEdit = auth()->user()->can('Send SMS');
@endphp

@section('content')
<div class="col-12 sms">
    <header class="sd-head">
        <div>
            <h1>{{ __('Automatic reminders') }}</h1>
            <p class="sd-muted">{{ __('Sent every day at :time. Each member gets each reminder only once.', ['time' => $settings['sms_send_time']]) }}</p>
        </div>
    </header>

    @include('sms._nav')

    {{-- When --}}
    <div class="sms-rem">
        <form action="{{ route('sms.reminders.settings') }}" method="POST" class="sd-card sms-rem__form">
            @csrf
            @method('PUT')
            <div class="sms-tpl__head">
                <div>
                    <h2 class="sms-title mb-1">{{ __('When they go out') }}</h2>
                    <p class="sd-muted">{{ __('Times are Tanzania time (EAT). Now: :now', ['now' => now('Africa/Dar_es_Salaam')->format('H:i')]) }}</p>
                </div>
                <div class="form-check form-switch m-0">
                    <input class="form-check-input" type="checkbox" role="switch" name="sms_auto" value="1" id="sms_auto"
                        @checked($settings['sms_auto'] === '1') @disabled(! $canEdit)>
                    <label class="form-check-label" for="sms_auto">{{ __('On') }}</label>
                </div>
            </div>
            <div class="sms-rem__fields">
                <label>
                    <span>{{ __('Send time') }}</span>
                    <input type="time" name="sms_send_time" class="form-control" required step="300" value="{{ old('sms_send_time', $settings['sms_send_time']) }}" @readonly(! $canEdit)>
                </label>
                <label>
                    <span>{{ __('Days before the due date') }}</span>
                    <input type="number" name="sms_days_before" class="form-control" min="1" max="14" required value="{{ old('sms_days_before', $settings['sms_days_before']) }}" @readonly(! $canEdit)>
                </label>
                <label>
                    <span>{{ __('Days after the due date') }}</span>
                    <input type="number" name="sms_days_after" class="form-control" min="1" max="14" required value="{{ old('sms_days_after', $settings['sms_days_after']) }}" @readonly(! $canEdit)>
                </label>
                <label>
                    <span>{{ __('Arrears summary on day') }}</span>
                    <input type="number" name="sms_summary_day" class="form-control" min="1" max="28" required value="{{ old('sms_summary_day', $settings['sms_summary_day']) }}" @readonly(! $canEdit)>
                </label>
                <label>
                    <span>{{ __('Unpaid loan reminder every (days)') }}</span>
                    <input type="number" name="sms_unpaid_every" class="form-control" min="1" max="30" required value="{{ old('sms_unpaid_every', $settings['sms_unpaid_every']) }}" @readonly(! $canEdit)>
                </label>
            </div>
            @if ($canEdit)
                <div class="sms-tpl__actions">
                    <button type="submit" class="sd-btn sd-btn--primary">{{ __('Save') }}</button>
                </div>
            @endif
        </form>

        @if ($canEdit)
            <div class="sd-card sms-rem__run">
                <h2 class="sms-title mb-1">{{ __("Today's reminders") }}</h2>
                <p class="sd-muted">{{ __('See what goes out today, or send it now instead of waiting for :time. Nothing is sent twice.', ['time' => $settings['sms_send_time']]) }}</p>
                <form action="{{ route('sms.reminders.run') }}" method="POST" class="sms-tpl__actions mt-2">
                    @csrf
                    <button type="submit" name="mode" value="preview" class="sd-btn"><i class="bi bi-eye" aria-hidden="true"></i> {{ __('Preview') }}</button>
                    <button type="submit" name="mode" value="send" class="sd-btn sd-btn--primary"
                        onclick="return confirm('{{ __('Send the reminders for today now?') }}')"><i class="bi bi-send" aria-hidden="true"></i> {{ __('Send now') }}</button>
                </form>

                @if ($run = session('reminder_run'))
                    <div class="sms-rem__result">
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
                    </div>
                @endif
            </div>
        @endif
    </div>

    <h2 class="sms-title mt-2 mb-0">{{ __('Message templates') }}</h2>
    <p class="sd-muted mb-0">{{ __('The wording of each automatic SMS. Words in {curly brackets} are filled in for each member.') }}</p>

    <div class="sms-tpls">
        @foreach ($templates as $tpl)
            <form action="{{ route('sms.templates.update', $tpl->key) }}" method="POST" class="sd-card sms-tpl js-tpl {{ $tpl->enabled ? '' : 'is-off' }}" id="tpl-{{ $tpl->key }}">
                @csrf
                @method('PUT')

                <div class="sms-tpl__head">
                    <div>
                        <h2 class="sms-title mb-1">{{ $tpl->name() }}</h2>
                        <p class="sd-muted">{{ $tpl->when() }}</p>
                    </div>
                    <div class="form-check form-switch m-0">
                        <input class="form-check-input js-tpl-on" type="checkbox" role="switch" name="enabled" value="1" id="on-{{ $tpl->key }}"
                            @checked($tpl->enabled) @disabled(! $canEdit)>
                        <label class="form-check-label" for="on-{{ $tpl->key }}">{{ __('Send') }}</label>
                    </div>
                </div>

                <label for="body-{{ $tpl->key }}" class="visually-hidden">{{ __('Message') }}</label>
                <textarea id="body-{{ $tpl->key }}" name="body" class="form-control js-tpl-body" rows="3" maxlength="459" required @readonly(! $canEdit)>{{ old('body', $tpl->body) }}</textarea>

                <div class="sms-tpl__tags">
                    @foreach ($tpl->placeholders() as $ph)
                        <button type="button" class="sms-tag js-tpl-tag" data-tag="{{ '{'.$ph.'}' }}" title="{{ __(\App\Models\SmsTemplate::PLACEHOLDERS[$ph][0]) }}" @disabled(! $canEdit)>{{ '{'.$ph.'}' }}</button>
                    @endforeach
                </div>

                <div class="sms-tpl__preview">
                    <div class="sms-tpl__preview-head">
                        <span>{{ __('Preview') }}</span>
                        <span><span class="js-tpl-chars">0</span> {{ __('characters') }} · <span class="js-tpl-parts">1</span> SMS</span>
                    </div>
                    <p class="js-tpl-preview mb-0"></p>
                </div>

                @if ($canEdit)
                    <div class="sms-tpl__actions">
                        <a href="{{ route('sms.send', ['template' => $tpl->key]) }}" class="sd-btn me-auto"><i class="bi bi-send" aria-hidden="true"></i> {{ __('Send to members') }}</a>
                        <button type="submit" name="reset" value="1" class="sd-btn"
                            onclick="return confirm('{{ __('Put back the original wording?') }}')">{{ __('Reset to default') }}</button>
                        <button type="submit" class="sd-btn sd-btn--primary">{{ __('Save') }}</button>
                    </div>
                @endif
            </form>
        @endforeach
    </div>
</div>
@endsection

@push('page_scripts')
    @include('partials.notification')
    <script>
        document.title = document.title.concat(" | {{ __('Automatic reminders') }}");

        (function () {
            var samples = @json($samples);

            document.querySelectorAll('.js-tpl').forEach(function (form) {
                var body = form.querySelector('.js-tpl-body');
                var preview = form.querySelector('.js-tpl-preview');
                var on = form.querySelector('.js-tpl-on');

                function update() {
                    var text = body.value.replace(/\{(\w+)\}/g, function (m, key) {
                        return Object.prototype.hasOwnProperty.call(samples, key) ? samples[key] : m;
                    }).replace(/[ \t]+/g, ' ').trim();
                    var n = text.length;
                    preview.textContent = text;
                    form.querySelector('.js-tpl-chars').textContent = n;
                    var parts = n <= 160 ? 1 : Math.ceil(n / 153);
                    var partsEl = form.querySelector('.js-tpl-parts');
                    partsEl.textContent = parts;
                    partsEl.parentNode.classList.toggle('text-danger', parts > 1);
                }

                form.querySelectorAll('.js-tpl-tag').forEach(function (tag) {
                    tag.addEventListener('click', function () {
                        var start = body.selectionStart, end = body.selectionEnd, t = tag.dataset.tag;
                        body.value = body.value.slice(0, start) + t + body.value.slice(end);
                        body.focus();
                        body.selectionStart = body.selectionEnd = start + t.length;
                        update();
                    });
                });

                body.addEventListener('input', update);
                if (on) on.addEventListener('change', function () { form.classList.toggle('is-off', ! on.checked); });
                update();
            });
        })();
    </script>
@endpush
