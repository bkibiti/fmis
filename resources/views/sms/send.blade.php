@extends('layouts.master')

@section('content-title')
    {{ __('Send message') }}
@endsection

@section('content-sub-title')
    <li class="breadcrumb-item"><a href="{{ route('home') }}"><i class="bi bi-house"></i></a></li>
    <li class="breadcrumb-item"><a href="{{ route('sms.index') }}">{{ __('SMS') }}</a></li>
    <li class="breadcrumb-item active">{{ __('Send message') }}</li>
@endsection

@section('body_class', 'ff-page-sms')

@php
    $audience = old('audience', 'all');
    $chosen = collect(old('member_ids', []))->map(fn ($id) => (int) $id)->all();
    $jsMembers = $members->map(fn ($m) => ['id' => $m['id'], 'name' => $m['name'], 'ok' => $m['phone'] !== null, 'n' => $m['numbers'], 'owes' => $m['owed'] > 0, 'loan' => $m['has_loan'], 'v' => $m['values']])->values();
    $placeholderInfo = collect(\App\Models\SmsTemplate::PLACEHOLDERS)->map(fn ($p) => __($p[0]));
    $blankTags = \App\Http\Controllers\SmsSendController::PLACEHOLDERS;
    $oldTemplate = old('template', request('template'));
    $startBody = optional($templates->firstWhere('key', $oldTemplate))['body'] ?? 'Habari {name}, ';
    $jsText = [
        'confirm' => __('Send this message to :count members (:sms SMS)?'),
        'confirmTest' => __('Test mode: log this message for :count members? Nothing will be sent.'),
        'none' => __('Nobody selected yet'),
    ];
@endphp

@section('content')
<div class="col-12 sms">
    <header class="sd-head">
        <div>
            <h1>{{ __('Send message') }}</h1>
            <p class="sd-muted">{{ __('Write one message and send it to many members') }}</p>
        </div>
        <div class="sd-head__actions">@include('sms._mode', ['live' => $live])</div>
    </header>

    @include('sms._nav')

    <form action="{{ route('sms.send.store') }}" method="POST" id="sms-send" class="sms-send">
        @csrf

        {{-- 1. Who --}}
        <section class="sd-card">
            <h2 class="sms-title">1. {{ __('Who gets it') }}</h2>
            @error('audience') <div class="alert alert-danger py-2">{{ $message }}</div> @enderror
            @error('member_ids') <div class="alert alert-danger py-2">{{ $message }}</div> @enderror

            <div class="sms-aud">
                <label class="sms-aud__opt">
                    <input type="radio" name="audience" value="all" class="js-aud" @checked($audience === 'all')>
                    <span><strong>{{ __('All members') }}</strong><small>{{ __(':count members', ['count' => $counts['all']]) }}</small></span>
                </label>
                <label class="sms-aud__opt">
                    <input type="radio" name="audience" value="arrears" class="js-aud" @checked($audience === 'arrears')>
                    <span><strong>{{ __('Members in arrears') }}</strong><small>{{ __(':count members', ['count' => $counts['arrears']]) }}</small></span>
                </label>
                <label class="sms-aud__opt">
                    <input type="radio" name="audience" value="loans" class="js-aud" @checked($audience === 'loans')>
                    <span><strong>{{ __('Members with a loan') }}</strong><small>{{ __(':count members', ['count' => $counts['loans']]) }}</small></span>
                </label>
                <label class="sms-aud__opt">
                    <input type="radio" name="audience" value="chosen" class="js-aud" @checked($audience === 'chosen')>
                    <span><strong>{{ __('Choose members') }}</strong><small>{{ __('Pick from the list') }}</small></span>
                </label>
            </div>

            @if ($counts['no_phone'] > 0)
                <p class="sd-muted mt-2 mb-0"><i class="bi bi-info-circle" aria-hidden="true"></i> {{ __(':count members have no valid phone number and will be skipped.', ['count' => $counts['no_phone']]) }}</p>
            @endif

            <div class="sms-pick" id="sms-pick" @if ($audience !== 'chosen') hidden @endif>
                <div class="sms-pick__bar">
                    <label class="rg-search">
                        <i class="bi bi-search" aria-hidden="true"></i>
                        <input type="search" id="pick-search" placeholder="{{ __('Search members') }}" aria-label="{{ __('Search members') }}">
                    </label>
                    <div class="form-check form-switch m-0">
                        <input class="form-check-input" type="checkbox" role="switch" id="pick-all">
                        <label class="form-check-label" for="pick-all">{{ __('Select all') }}</label>
                    </div>
                </div>
                <div class="sms-pick__list">
                    @foreach ($members as $m)
                        <label class="sms-pick__row {{ $m['phone'] ? '' : 'is-off' }}" data-name="{{ mb_strtolower($m['name']) }}">
                            <input type="checkbox" class="form-check-input js-pick" name="member_ids[]" value="{{ $m['id'] }}"
                                @checked(in_array($m['id'], $chosen, true)) @disabled(! $m['phone'])>
                            <span class="flex-grow-1">{{ $m['name'] }}</span>
                            @if (! $m['phone'])
                                <small class="text-danger">{{ __('No phone') }}</small>
                            @else
                                @if ($m['numbers'] > 1)
                                    <small class="text-body-secondary">{{ __('2 numbers') }}</small>
                                @endif
                                @if ($m['owed'] > 0)
                                    <small class="sms-pick__owes">{{ __('Owes :amount', ['amount' => formatAmount($m['owed'])]) }}</small>
                                @endif
                            @endif
                        </label>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- 2. Message --}}
        <section class="sd-card">
            <h2 class="sms-title">2. {{ __('Message') }}</h2>
            <label for="sms-template" class="form-label">{{ __('Start from a template') }}</label>
            <select id="sms-template" name="template" class="form-select mb-2">
                <option value="">{{ __('Blank message') }}</option>
                @foreach ($templates as $tpl)
                    <option value="{{ $tpl['key'] }}" @selected($oldTemplate === $tpl['key'])>{{ $tpl['name'] }}</option>
                @endforeach
            </select>
            <label for="sms-message" class="visually-hidden">{{ __('Message') }}</label>
            <textarea id="sms-message" name="message" class="form-control" rows="4" maxlength="459" required
                placeholder="{{ __('Habari {name}, ...') }}">{{ old('message', $startBody) }}</textarea>
            @error('message') <div class="text-danger small mt-1">{{ $message }}</div> @enderror

            <div class="sms-tpl__tags mt-2" id="sms-tags"></div>
            <p class="sd-muted small mt-2 mb-0" id="sms-loan-note" hidden>{{ __('Loan template: members without a running loan are skipped.') }}</p>

            <div class="sms-tpl__preview mt-3">
                <div class="sms-tpl__preview-head">
                    <span>{{ __('Preview') }}: <span id="pv-who">—</span></span>
                    <span><span id="pv-chars">0</span> {{ __('characters') }} · <span id="pv-parts">1</span> SMS</span>
                </div>
                <p id="pv-text" class="mb-0"></p>
            </div>
        </section>

        {{-- 3. Send --}}
        <div class="sms-sendbar">
            <div>
                <strong id="sum-people">0</strong> {{ __('members') }} · <strong id="sum-sms">0</strong> SMS
                @unless ($live)
                    <small class="d-block text-body-secondary">{{ __('Test mode: messages are logged, not sent') }}</small>
                @endunless
            </div>
            <button type="submit" class="sd-btn sd-btn--primary" id="send-btn"><i class="bi bi-send" aria-hidden="true"></i> {{ __('Send') }}</button>
        </div>
    </form>
</div>
@endsection

@push('page_scripts')
    @include('partials.notification')
    <script>
        document.title = document.title.concat(" | {{ __('Send message') }}");

        (function () {
            var members = @json($jsMembers);
            var t = @json($jsText);
            var templates = @json($templates);
            var info = @json($placeholderInfo);
            var blankTags = @json($blankTags);
            var tplSelect = document.getElementById('sms-template');
            var live = {{ $live ? 'true' : 'false' }};
            var form = document.getElementById('sms-send');
            var box = document.getElementById('sms-message');
            var pick = document.getElementById('sms-pick');
            var checks = Array.prototype.slice.call(document.querySelectorAll('.js-pick'));
            var byId = {};
            members.forEach(function (m) { byId[m.id] = m; });

            function audience() { return (form.querySelector('.js-aud:checked') || {}).value || 'all'; }

            function template() {
                return templates.find(function (x) { return x.key === tplSelect.value; }) || null;
            }
            function family() { var tp = template(); return tp ? tp.family : 'fee'; }

            function recipients() {
                var a = audience(), fam = family();
                var list = a === 'chosen'
                    ? checks.filter(function (c) { return c.checked; }).map(function (c) { return byId[c.value]; })
                    : members.filter(function (m) { return m.ok && (a === 'all' || (a === 'arrears' && m.owes) || (a === 'loans' && m.loan)); });
                // A loan template skips members without a running loan.
                return fam === 'loan' ? list.filter(function (m) { return m.loan; }) : list;
            }

            function render(text, m) {
                var vals = m ? (m.v[family()] || {}) : {};
                return text.replace(/\{(\w+)\}/g, function (all, key) {
                    return Object.prototype.hasOwnProperty.call(vals, key) ? vals[key] : all;
                }).replace(/[ \t]+/g, ' ').trim();
            }

            function renderTags() {
                var tp = template(), box2 = document.getElementById('sms-tags');
                box2.innerHTML = '';
                (tp ? tp.tags : blankTags).forEach(function (key) {
                    var b = document.createElement('button');
                    b.type = 'button';
                    b.className = 'sms-tag';
                    b.textContent = '{' + key + '}';
                    b.title = info[key] || '';
                    b.addEventListener('click', function () {
                        var s = box.selectionStart, e = box.selectionEnd, v = '{' + key + '}';
                        box.value = box.value.slice(0, s) + v + box.value.slice(e);
                        box.focus();
                        box.selectionStart = box.selectionEnd = s + v.length;
                        update();
                    });
                    box2.appendChild(b);
                });
                document.getElementById('sms-loan-note').hidden = family() !== 'loan';
            }

            tplSelect.addEventListener('change', function () {
                var tp = template();
                if (tp) {
                    box.value = tp.body;
                    // Sensible audience for the template
                    var want = tp.family === 'loan' ? 'loans' : (['contribution_overdue', 'arrears_summary', 'penalty_added'].indexOf(tp.key) !== -1 ? 'arrears' : null);
                    if (want && audience() !== 'chosen') form.querySelector('.js-aud[value="' + want + '"]').checked = true;
                }
                renderTags();
                update();
            });

            function parts(n) { return n <= 160 ? 1 : Math.ceil(n / 153); }

            function update() {
                pick.hidden = audience() !== 'chosen';
                var list = recipients();
                var first = list[0];
                var text = render(box.value, first);
                document.getElementById('pv-who').textContent = first ? first.name : t.none;
                document.getElementById('pv-text').textContent = text;
                document.getElementById('pv-chars').textContent = text.length;
                document.getElementById('pv-parts').textContent = parts(text.length);

                var total = 0;
                list.forEach(function (m) { total += parts(render(box.value, m).length) * (m.n || 1); });
                document.getElementById('sum-people').textContent = list.length;
                document.getElementById('sum-sms').textContent = total;
                document.getElementById('send-btn').disabled = list.length === 0;
            }

            form.querySelectorAll('.js-aud').forEach(function (r) { r.addEventListener('change', update); });
            checks.forEach(function (c) { c.addEventListener('change', update); });
            box.addEventListener('input', update);

            document.getElementById('pick-all').addEventListener('change', function () {
                var on = this.checked;
                checks.forEach(function (c) { if (! c.disabled && ! c.closest('.sms-pick__row').hidden) c.checked = on; });
                update();
            });

            document.getElementById('pick-search').addEventListener('input', function () {
                var q = this.value.trim().toLowerCase();
                document.querySelectorAll('.sms-pick__row').forEach(function (row) {
                    row.hidden = q !== '' && row.dataset.name.indexOf(q) === -1;
                });
            });

            renderTags();

            form.addEventListener('submit', function (ev) {
                var n = document.getElementById('sum-people').textContent;
                var sms = document.getElementById('sum-sms').textContent;
                var msg = (live ? t.confirm : t.confirmTest).replace(':count', n).replace(':sms', sms);
                if (! confirm(msg)) { ev.preventDefault(); return; }
                var btn = document.getElementById('send-btn');
                btn.disabled = true;
                btn.innerHTML = '<span class="spinner-border spinner-border-sm" aria-hidden="true"></span> {{ __('Sending...') }}';
            });

            update();
        })();
    </script>
@endpush
