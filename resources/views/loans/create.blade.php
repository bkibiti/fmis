@extends("layouts.master")

@section('content-title')
    {{ __('New loan') }}
@endsection

@section('content-sub-title')
    <li class="breadcrumb-item"><a href="{{ route('home') }}"><i class="bi bi-house"></i></a></li>
    <li class="breadcrumb-item"><a href="{{ route('loans.index') }}">{{ __('Loans') }}</a></li>
    <li class="breadcrumb-item active">{{ __('New loan') }}</li>
@endsection

@section('body_class', 'ff-page-newloan')

@php
    $given = session('loan_given');
    $initials = fn ($name) => collect(preg_split('/\s+/', trim($name)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
    $canBorrow = $members->where('can_borrow', true)->values();
    $busy = $members->where('can_borrow', false)->values();
    $oldMember = $members->firstWhere('id', (int) old('member_id'));
    $oldType = old('loan_type_id', $loanTypes->first()?->id);
    $jsTypes = $loanTypes->map(fn ($t) => [
        'id' => $t->id, 'name' => $t->name, 'rate' => (float) $t->interest_rate,
        'minAmount' => (float) $t->min_amount, 'maxAmount' => (float) $t->max_amount,
        'minMonths' => (int) $t->min_duration_months, 'maxMonths' => (int) $t->max_duration_months,
    ])->values();
    $jsText = [
        'month' => __('1 month'), 'months' => __(':count months'), 'mo' => __(':count mo'),
        'perMonth' => __(':rate% a month'), 'pick' => __('Pick a member'),
        'activeLoan' => __('This member already has a running loan.'), 'limits' => __('Outside the limits of this loan type'),
        'give' => __('Give loan'), 'enter' => __('Choose an amount'),
    ];
@endphp

@section("content")
<div class="col-12 nl">
    @if ($given)
        {{-- Loan given --}}
        <section class="nl-done">
            <span class="nl-done__icon"><i class="bi bi-check-lg" aria-hidden="true"></i></span>
            <h1>{{ __('Loan given') }}</h1>
            <p>{{ __(':name received TZS :amount', ['name' => $given['name'], 'amount' => formatAmount($given['amount'])]) }}{{ $given['method'] ? ' · '.$given['method'] : '' }}</p>
        </section>
        <section class="nl-card nl-lines">
            <div><span>{{ __('Loan') }}</span><b>TZS {{ formatAmount($given['amount']) }}</b></div>
            <div><span>{{ __('Interest') }}</span><b>TZS {{ formatAmount($given['interest']) }}</b></div>
            <div><span>{{ __('To repay') }}</span><b>TZS {{ formatAmount($given['total']) }}</b></div>
            @if ($given['due'])
                <div><span>{{ __('Due') }}</span><b>{{ $given['due'] }}</b></div>
            @endif
        </section>
        <div class="nl-done__actions">
            <a href="{{ route('loans.create') }}" class="nl-btn nl-btn--primary">{{ __('Give another loan') }}</a>
            <a href="{{ route('loans.show', $given['id']) }}" class="nl-btn nl-btn--outline">{{ __('See loan details') }}</a>
        </div>
    @else
        <form method="POST" action="{{ route('loans.store') }}" id="nl-form" class="nl-form">
            @csrf
            <input type="hidden" name="member_id" id="nl-member" value="{{ old('member_id') }}">
            <input type="hidden" name="amount" id="nl-amount" value="{{ old('amount', 200000) }}">
            <input type="hidden" name="duration_months" id="nl-months" value="{{ old('duration_months', 1) }}">
            <input type="hidden" name="payment_method_id" id="nl-method" value="{{ old('payment_method_id', $defaultMethodId) }}">
            <input type="hidden" name="loan_type_id" id="nl-type" value="{{ $oldType }}">

            @if ($errors->any())
                <div class="alert alert-danger mb-0">
                    @foreach ($errors->all() as $error) <div>{{ $error }}</div> @endforeach
                </div>
            @endif

            {{-- Who --}}
            <button type="button" class="nl-card nl-member" data-bs-toggle="offcanvas" data-bs-target="#nl-picker" aria-controls="nl-picker">
                <span class="nl-av" id="nl-member-av">{{ $oldMember ? $initials($oldMember['name']) : '?' }}</span>
                <span class="nl-member__text">
                    <b id="nl-member-name">{{ $oldMember['name'] ?? __('Who is borrowing?') }}</b>
                    <small id="nl-member-note">{{ $oldMember ? __('Can borrow') : __('Tap to pick a member') }}</small>
                </span>
                <span class="nl-link">{{ $oldMember ? __('Change') : __('Pick') }}</span>
            </button>

            {{-- Loan type (only when there is more than one) --}}
            @if ($loanTypes->count() > 1)
                <section class="nl-card">
                    <p class="nl-label">{{ __('Loan type') }}</p>
                    <div class="nl-seg" role="radiogroup" aria-label="{{ __('Loan type') }}">
                        @foreach ($loanTypes as $type)
                            <button type="button" class="js-type {{ (string) $oldType === (string) $type->id ? 'is-on' : '' }}" data-id="{{ $type->id }}">{{ $type->name }}</button>
                        @endforeach
                    </div>
                </section>
            @endif

            {{-- How much --}}
            <section class="nl-card">
                <p class="nl-label">{{ __('How much?') }}</p>
                <p class="nl-amount">TZS <span id="nl-amount-text">{{ formatAmount(old('amount', 200000)) }}</span></p>
                <div class="nl-grid2">
                    @foreach ([100000, 200000, 300000, 400000] as $a)
                        <button type="button" class="nl-chip nl-chip--big js-amount" data-v="{{ $a }}">{{ formatAmount($a) }}</button>
                    @endforeach
                </div>
                <button type="button" class="nl-textbtn" id="nl-other-toggle">{{ __('Other amount…') }}</button>
                <div id="nl-other" hidden>
                    <label for="nl-other-input" class="visually-hidden">{{ __('Amount (TZS)') }}</label>
                    <input type="text" id="nl-other-input" class="form-control form-control-lg" inputmode="numeric" placeholder="{{ __('Amount (TZS)') }}">
                </div>
            </section>

            {{-- How long --}}
            <section class="nl-card">
                <div class="nl-label-row">
                    <p class="nl-label">{{ __('For how long?') }}</p>
                    <span class="nl-muted" id="nl-rate"></span>
                </div>
                <div class="nl-months" id="nl-months-list"></div>
            </section>

            {{-- Given via + date --}}
            <section class="nl-card">
                <p class="nl-label">{{ __('Given via') }}</p>
                <div class="nl-seg" role="radiogroup" aria-label="{{ __('Given via') }}">
                    @foreach ($paymentMethods as $method)
                        <button type="button" class="js-method" data-id="{{ $method->id }}">{{ $method->name }}</button>
                    @endforeach
                </div>
                <div class="nl-label-row mt-2">
                    <label for="nl-date" class="nl-muted mb-0">{{ __('Date given') }}</label>
                    <input type="date" name="disbursed_on" id="nl-date" class="form-control nl-date" max="{{ now('Africa/Dar_es_Salaam')->toDateString() }}" required
                        value="{{ old('disbursed_on', now('Africa/Dar_es_Salaam')->toDateString()) }}">
                </div>
            </section>

            <div class="nl-warn" id="nl-warn" hidden></div>

            {{-- Sticky result + confirm --}}
            <div class="nl-bar">
                <div class="nl-bar__sum">
                    <span><small id="nl-sum-label">{{ __('To repay') }}</small><b id="nl-sum-total">—</b></span>
                    <span class="text-end"><small>{{ __('Due') }}</small><b id="nl-sum-due">—</b></span>
                </div>
                <button type="submit" class="nl-btn nl-btn--primary" id="nl-submit" disabled>{{ __('Give loan') }}</button>
            </div>
        </form>

        {{-- Member picker --}}
        <div class="offcanvas offcanvas-bottom nl-picker" tabindex="-1" id="nl-picker" aria-labelledby="nl-picker-title">
            <div class="offcanvas-header">
                <h2 class="offcanvas-title h5 fw-bold" id="nl-picker-title">{{ __('Who is borrowing?') }}</h2>
                <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ __('Close') }}"></button>
            </div>
            <div class="offcanvas-body pt-0">
                <label class="nl-search">
                    <i class="bi bi-search" aria-hidden="true"></i>
                    <input type="search" id="nl-search" placeholder="{{ __('Search name or mobile') }}" aria-label="{{ __('Search members') }}">
                </label>
                <p class="nl-label mt-3">{{ __('Can borrow') }}</p>
                <div class="nl-card p-0">
                    @foreach ($canBorrow as $m)
                        <button type="button" class="nl-prow js-pick" data-id="{{ $m['id'] }}" data-name="{{ $m['name'] }}"
                            data-search="{{ mb_strtolower($m['name'].' '.$m['phone']) }}"
                            data-note="{{ $m['arrears'] > 0 ? __('Owes :amount in fees', ['amount' => formatAmount($m['arrears'])]) : __('No arrears') }}">
                            <span class="nl-av">{{ $initials($m['name']) }}</span>
                            <span class="nl-prow__text">
                                <b>{{ $m['name'] }}</b>
                                <small class="{{ $m['arrears'] > 0 ? 'text-danger' : '' }}">{{ $m['arrears'] > 0 ? __('Owes :amount in fees', ['amount' => formatAmount($m['arrears'])]) : __('No arrears') }}</small>
                            </span>
                            <i class="bi bi-chevron-right" aria-hidden="true"></i>
                        </button>
                    @endforeach
                </div>
                @if ($busy->isNotEmpty())
                    <p class="nl-label mt-3">{{ __('Has a running loan') }}</p>
                    <div class="nl-card p-0">
                        @foreach ($busy as $m)
                            <div class="nl-prow is-off" data-search="{{ mb_strtolower($m['name'].' '.$m['phone']) }}">
                                <span class="nl-av">{{ $initials($m['name']) }}</span>
                                <span class="nl-prow__text">
                                    <b>{{ $m['name'] }}</b>
                                    <small>{{ __('Owes :amount', ['amount' => formatAmount($m['loan_owed'])]) }}{{ $m['loan_due'] ? ' · '.__('due :date', ['date' => $m['loan_due']]) : '' }}</small>
                                </span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    @endif
</div>
@endsection

@push("page_scripts")
    @include('partials.notification')
    @unless ($given)
    <script>
        // Bootstrap is loaded by Vite as a module, which runs after this inline script:
        // wait for the page to be ready so bootstrap.Offcanvas exists.
        document.addEventListener('DOMContentLoaded', function () {
            var types = @json($jsTypes);
            var t = @json($jsText);
            var previewUrl = @json(route('loans.preview'));
            var $ = function (id) { return document.getElementById(id); };
            var nf = new Intl.NumberFormat('en-US');
            var form = $('nl-form');
            var timer = null;

            function type() {
                var id = $('nl-type').value;
                return types.find(function (x) { return String(x.id) === String(id); }) || types[0] || null;
            }

            function setOn(selector, attr, value) {
                document.querySelectorAll(selector).forEach(function (b) { b.classList.toggle('is-on', String(b.dataset[attr]) === String(value)); });
            }

            // Month buttons: common lengths within the loan type's limits.
            function renderMonths() {
                var ty = type(), box = $('nl-months-list');
                box.innerHTML = '';
                if (! ty) return;
                $('nl-rate').textContent = t.perMonth.replace(':rate', ty.rate);
                var opts = [1, 2, 3, 6, 12].filter(function (m) { return m >= ty.minMonths && m <= ty.maxMonths; });
                if (! opts.length) opts = [ty.minMonths];
                var cur = Number($('nl-months').value);
                if (opts.indexOf(cur) === -1) { cur = opts[0]; $('nl-months').value = cur; }
                opts.forEach(function (m) {
                    var b = document.createElement('button');
                    b.type = 'button';
                    b.className = 'nl-chip' + (m === cur ? ' is-on' : '');
                    b.textContent = m === 1 ? t.month : (opts.length > 3 ? t.mo : t.months).replace(':count', m);
                    b.addEventListener('click', function () { $('nl-months').value = m; renderMonths(); preview(); });
                    box.appendChild(b);
                });
            }

            function setAmount(v) {
                $('nl-amount').value = v || '';
                $('nl-amount-text').textContent = v ? nf.format(v) : '0';
                setOn('.js-amount', 'v', v);
                preview();
            }

            function warn(msg) {
                $('nl-warn').hidden = ! msg;
                $('nl-warn').textContent = msg || '';
            }

            function preview() {
                clearTimeout(timer);
                timer = setTimeout(load, 200);
            }

            function load() {
                var amount = Number($('nl-amount').value), member = $('nl-member').value, ty = type();
                var btn = $('nl-submit');
                btn.textContent = amount ? t.give + ' · TZS ' + nf.format(amount) : t.give;
                btn.disabled = true;
                if (! ty || ! amount) { warn(amount ? '' : null); $('nl-sum-total').textContent = '—'; $('nl-sum-due').textContent = '—'; return; }
                if (amount < ty.minAmount || amount > ty.maxAmount) {
                    warn(t.limits + ' (TZS ' + nf.format(ty.minAmount) + ' – ' + nf.format(ty.maxAmount) + ')');
                    return;
                }
                if (! member) { warn(null); $('nl-sum-total').textContent = '—'; $('nl-sum-due').textContent = '—'; return; }

                var q = new URLSearchParams({ member_id: member, loan_type_id: ty.id, amount: amount, duration_months: $('nl-months').value, disbursed_on: $('nl-date').value });
                fetch(previewUrl + '?' + q.toString(), { headers: { 'Accept': 'application/json' } })
                    .then(function (r) { return r.json(); })
                    .then(function (d) {
                        var rows = d.installments || [];
                        $('nl-sum-total').textContent = rows.length ? 'TZS ' + nf.format(Math.round(d.total_payable)) : '—';
                        $('nl-sum-label').textContent = rows.length ? @json(__('To repay')) + ' (' + @json(__('interest')) + ' ' + nf.format(Math.round(d.total_interest)) + ')' : @json(__('To repay'));
                        $('nl-sum-due').textContent = rows.length ? rows[rows.length - 1].due_date.split('-').reverse().map(Number).join('/') : '—';
                        if (d.has_active_loan) { warn(t.activeLoan); return; }
                        if (! d.within_limits) { warn(t.limits); return; }
                        warn(null);
                        btn.disabled = false;
                    })
                    .catch(function () { warn(null); });
            }

            // Amount buttons + other amount
            document.querySelectorAll('.js-amount').forEach(function (b) {
                b.addEventListener('click', function () { $('nl-other').hidden = true; setAmount(Number(b.dataset.v)); });
            });
            $('nl-other-toggle').addEventListener('click', function () {
                $('nl-other').hidden = false;
                $('nl-other-input').focus();
            });
            $('nl-other-input').addEventListener('input', function () {
                var v = Number(this.value.replace(/[^0-9]/g, '')) || 0;
                this.value = v ? nf.format(v) : '';
                setAmount(v);
            });

            // Loan type, method, date
            document.querySelectorAll('.js-type').forEach(function (b) {
                b.addEventListener('click', function () { $('nl-type').value = b.dataset.id; setOn('.js-type', 'id', b.dataset.id); renderMonths(); preview(); });
            });
            document.querySelectorAll('.js-method').forEach(function (b) {
                b.addEventListener('click', function () { $('nl-method').value = b.dataset.id; setOn('.js-method', 'id', b.dataset.id); });
            });
            setOn('.js-method', 'id', $('nl-method').value);
            $('nl-date').addEventListener('change', preview);

            // Member picker
            var picker = bootstrap.Offcanvas.getOrCreateInstance($('nl-picker'));
            document.querySelectorAll('.js-pick').forEach(function (b) {
                b.addEventListener('click', function () {
                    $('nl-member').value = b.dataset.id;
                    $('nl-member-name').textContent = b.dataset.name;
                    $('nl-member-note').textContent = b.dataset.note;
                    $('nl-member-av').textContent = b.querySelector('.nl-av').textContent;
                    picker.hide();
                    preview();
                });
            });
            $('nl-search').addEventListener('input', function () {
                var q = this.value.trim().toLowerCase();
                document.querySelectorAll('#nl-picker [data-search]').forEach(function (r) {
                    r.classList.toggle('d-none', q !== '' && r.dataset.search.indexOf(q) === -1);
                });
            });
            $('nl-picker').addEventListener('shown.bs.offcanvas', function () { $('nl-search').focus(); });

            form.addEventListener('submit', function () { $('nl-submit').disabled = true; });

            renderMonths();
            setAmount(Number($('nl-amount').value));
            if (! $('nl-member').value) picker.show();
        });
    </script>
    @endunless
@endpush
