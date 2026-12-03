@extends("layouts.master")

@section('content-title')
    {{ __('Record payment') }}
@endsection

@section('content-sub-title')
    <li class="breadcrumb-item"><a href="{{ route('home') }}"><i class="bi bi-house"></i></a></li>
    <li class="breadcrumb-item"><a href="{{ route('contributions.payments.index') }}">{{ __('Payments') }}</a></li>
    <li class="breadcrumb-item active">{{ __('Record payment') }}</li>
@endsection

@php
    $oldMemberId = (int) old('member_id');
    $oldMember = $oldMemberId ? $members->firstWhere('id', $oldMemberId) : null;
    $selectedTypeId = (int) old('payment_type_id', $defaultTypeId);
    $selectedMethodId = (int) old('payment_method_id', $defaultMethodId);
    $lastDate = $lastPayment ? \Carbon\CarbonImmutable::parse($lastPayment['paid_on']) : null;
@endphp

@section("content")
<div class="col-12">
    <div class="row pos {{ $lastPayment ? 'pos-just-saved' : '' }}" id="payment_pos">

        @if ($lastPayment)
            {{-- Desktop: success bar above an empty form --}}
            <div class="col-12 mb-3 pos-success-bar-col">
                <div class="pos-success-bar" role="status">
                    <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
                    <span>
                        <strong>{{ __('Payment saved.') }}</strong>
                        {{ $lastPayment['member'] }} · {{ __($lastPayment['type']) }} · TZS {{ formatAmount($lastPayment['amount']) }}
                    </span>
                </div>
            </div>

            {{-- Phone: "Payment saved" panel shown instead of the form --}}
            <div class="col-12 mb-4 pos-saved-panel" role="status">
                <div class="text-center mb-3">
                    <span class="pos-saved-check"><i class="bi bi-check-lg" aria-hidden="true"></i></span>
                    <h4 class="pos-saved-title mt-3 mb-1">{{ __('Payment saved') }}</h4>
                </div>

                <div class="card mb-3">
                    <div class="card-body">
                        <dl class="pos-saved-details mb-0">
                            <div><dt>{{ __('Member') }}</dt><dd>{{ $lastPayment['member'] }}</dd></div>
                            <div><dt>{{ __('Pay for') }}</dt><dd>{{ __($lastPayment['type']) }}@if ($lastPayment['shares']) · {{ $lastPayment['shares'] }} {{ __('shares') }}@endif</dd></div>
                            <div><dt>{{ __('Method') }}</dt><dd>{{ $lastPayment['method'] }}</dd></div>
                            <div><dt>{{ __('Date') }}</dt><dd>{{ $lastDate->translatedFormat('j M Y') }}</dd></div>
                            @if ($lastPayment['reference'])
                                <div><dt>{{ __('Reference') }}</dt><dd>{{ $lastPayment['reference'] }}</dd></div>
                            @endif
                            <div class="pos-saved-total"><dt>{{ __('Amount') }}</dt><dd>TZS {{ formatAmount($lastPayment['amount']) }}</dd></div>
                        </dl>
                        @if ($lastPayment['split'])
                            <p class="small text-body-secondary mt-2 mb-0">{{ __('TZS :fine went to unpaid fines first and TZS :fee to the monthly fee.', ['fine' => formatAmount($lastPayment['split']['fine']), 'fee' => formatAmount($lastPayment['split']['fee'])]) }}</p>
                        @endif
                    </div>
                </div>

                <div class="pos-section-label mb-2">{{ __('Recorded today by me') }}</div>
                <div class="card mb-3">
                    <div class="card-body py-2">
                        <div class="pos-today-summary">{{ trans_choice(':count payment|:count payments', $todayCount) }} · TZS {{ formatAmount($todayTotal) }}</div>
                    </div>
                </div>

                <button type="button" class="btn btn-primary w-100 pos-btn-xl mb-2" id="record_another">{{ __('Record another payment') }}</button>
                <a href="{{ route('home') }}" class="btn btn-secondary w-100 pos-btn-lg">{{ __('Back to dashboard') }}</a>
            </div>
        @endif

        <div class="col-lg-12 mb-4 pos-form-col">
            <form method="POST" action="{{ route('contributions.payments.store') }}" id="payment_form" class="card pos-form-card rp-form" novalidate>
                @csrf
                <input type="hidden" name="pos" value="1">

                <div class="card-body">
                    @if ($errors->any())
                        <div class="alert alert-danger py-2">{{ $errors->first() }}</div>
                    @endif

                    {{-- 1. Member --}}
                    <div class="mb-4">
                        <label class="form-label pos-label" id="member_label">{{ __('Member') }}</label>
                        <input type="hidden" name="member_id" id="member_id" value="{{ $oldMember?->id }}">
                        <button type="button" class="pos-field" id="member_field" data-bs-toggle="modal" data-bs-target="#memberModal" aria-labelledby="member_label">
                            <span class="pos-field-text">
                                <span class="pos-field-name {{ $oldMember ? '' : 'pos-placeholder' }}" id="member_name">{{ $oldMember?->name ?? __('Choose member') }}</span>
                                <span class="pos-field-sub text-body-secondary" id="member_phone">{{ $oldMember?->phone }}</span>
                            </span>
                            <i class="bi bi-search" aria-hidden="true"></i>
                        </button>
                    </div>

                    {{-- 2. Amount --}}
                    <div class="mb-4">
                        <label class="form-label pos-label" for="amount_display">{{ __('Amount (TZS)') }}</label>
                        <input type="hidden" name="amount" id="amount" value="{{ old('amount') }}">
                        <input type="text" class="form-control expense-amount-input" id="amount_display"
                            inputmode="numeric" autocomplete="off" placeholder="0" value="{{ old('amount') ? formatAmount(old('amount')) : '' }}">
                    </div>

                    {{-- 3. What the payment is for --}}
                    <div class="mb-4">
                        <span class="form-label pos-label d-block" id="type_label">{{ __('Pay for') }}</span>
                        <div class="rp-grid" role="radiogroup" aria-labelledby="type_label">
                            @foreach ($types as $type)
                                <input type="radio" class="btn-check" name="payment_type_id" id="type_{{ $type->id }}" value="{{ $type->id }}"
                                    data-role="{{ $type->ledger_role }}" autocomplete="off" @checked($selectedTypeId === $type->id)>
                                <label class="btn expense-cat-btn" for="type_{{ $type->id }}">{{ __($type->name) }}</label>
                            @endforeach
                        </div>
                    </div>

                    {{-- 3b. Loan (only for a loan repayment) --}}
                    <div class="mb-4 d-none" id="loan_block">
                        <label class="form-label pos-label" for="loan_id">{{ __('Loan') }}</label>
                        <select name="loan_id" id="loan_id" class="form-select rp-select" data-old="{{ old('loan_id') }}">
                            <option value="">{{ __('Choose member first') }}</option>
                        </select>
                    </div>

                    {{-- 4. Method --}}
                    <div class="mb-4">
                        <span class="form-label pos-label d-block" id="method_label">{{ __('Method') }}</span>
                        <div class="rp-grid" role="radiogroup" aria-labelledby="method_label">
                            @foreach ($methods as $method)
                                <input type="radio" class="btn-check" name="payment_method_id" id="method_{{ $method->id }}" value="{{ $method->id }}"
                                    autocomplete="off" @checked($selectedMethodId === $method->id)>
                                <label class="btn expense-cat-btn" for="method_{{ $method->id }}">{{ $method->name }}</label>
                            @endforeach
                        </div>
                    </div>

                    {{-- 5. Date --}}
                    <div class="mb-4">
                        <span class="form-label pos-label d-block">{{ __('Date') }}</span>
                        <div class="rp-grid rp-grid--3">
                            <button type="button" class="btn expense-cat-btn active js-date-choice" data-choice="today">{{ __('Today') }}</button>
                            <button type="button" class="btn expense-cat-btn js-date-choice" data-choice="yesterday">{{ __('Yesterday') }}</button>
                            <button type="button" class="btn expense-cat-btn js-date-choice" data-choice="pick">{{ __('Pick date') }}</button>
                        </div>
                        <input type="date" class="form-control pos-date-input mt-2 d-none" name="paid_on" id="paid_on"
                            max="{{ $todayDate }}" value="{{ old('paid_on', $todayDate) }}" aria-label="{{ __('Date') }}">
                    </div>

                    {{-- 6. Optional details --}}
                    <details class="mb-4 rp-more" @if (old('reference') || old('notes')) open @endif>
                        <summary>{{ __('Reference and notes (optional)') }}</summary>
                        <div class="mt-3">
                            <label class="form-label" for="reference">{{ __('Reference') }}</label>
                            <input type="text" name="reference" id="reference" class="form-control" maxlength="150" autocomplete="off" value="{{ old('reference') }}">
                            <label class="form-label mt-3" for="notes">{{ __('Notes') }}</label>
                            <input type="text" name="notes" id="notes" class="form-control" maxlength="1000" autocomplete="off" value="{{ old('notes') }}">
                        </div>
                    </details>

                    {{-- What happens to the money --}}
                    <div class="rp-preview d-none" id="preview" aria-live="polite"></div>

                    {{-- Desktop buttons --}}
                    <div class="d-none d-lg-flex justify-content-end gap-2 pt-3">
                        <a href="{{ route('contributions.payments.index') }}" class="btn btn-secondary pos-btn-lg px-4">{{ __('Cancel') }}</a>
                        <button type="submit" class="btn btn-primary pos-btn-lg px-4 js-save" disabled>{{ __('Save payment') }}</button>
                    </div>
                </div>

                {{-- Phone button --}}
                <div class="pos-phone-footer d-lg-none">
                    <button type="submit" class="btn btn-primary w-100 pos-btn-xl js-save" disabled>{{ __('Save payment') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Member search --}}
<div class="modal fade" id="memberModal" tabindex="-1" aria-labelledby="memberModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable modal-fullscreen-sm-down">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="memberModalTitle">{{ __('Choose member') }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
            </div>
            <div class="px-3 pt-3">
                <input type="search" class="form-control pos-search-input" id="member_search" placeholder="{{ __('Search name or phone') }}"
                    aria-label="{{ __('Search name or phone') }}" autocomplete="off">
            </div>
            <div class="modal-body">
                <div class="pos-pick-list" id="member_list">
                    @foreach ($members as $member)
                        <button type="button" class="pos-pick-row js-member"
                            data-id="{{ $member->id }}" data-name="{{ $member->name }}" data-phone="{{ $member->phone }}"
                            data-search="{{ \Illuminate\Support\Str::lower($member->name.' '.$member->phone) }}">
                            <span class="pos-pick-name">{{ $member->name }}</span>
                            @if ($member->phone)<span class="pos-pick-sub">{{ $member->phone }}</span>@endif
                        </button>
                    @endforeach
                    <p class="pos-muted text-center py-4 mb-0 d-none" id="member_no_match">{{ __('No matching members.') }}</p>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@php
    $jsText = [
            'chooseLoan' => __('Choose loan'),
            'noLoan' => __('This member has no active loan to repay.'),
            'balance' => __('balance'),
            'loanNote' => __('Repayment goes to unpaid loan penalties first, then the oldest installments.'),
            'recordedOnly' => __('Recorded only: this payment does not change fees or loans.'),
            'noArrears' => __('No arrears: the amount goes to this month\'s fee, and anything extra is kept as credit.'),
            'goesTo' => __('This payment will pay:'),
            'penalty' => __('penalty'),
            'fee' => __('fee'),
            'credit' => __('Extra kept as credit:'),
            'sharesOk' => __('Buys :count share(s) at TZS :price each.'),
            'sharesBad' => __('Shares cost TZS :price each: enter a multiple of :price.'),
            'saving' => __('Saving…'),
            'save' => __('Save payment'),
        ];
@endphp

@push("page_scripts")
<script>
    document.title = document.title.concat(" | {{ __('Record payment') }}");

    (function () {
        const t = @json($jsText);
        const previewUrl = @json(route('contributions.payments.preview'));
        const todayDate = @json($todayDate);

        const form = document.getElementById('payment_form');
        const memberInput = document.getElementById('member_id');
        const memberName = document.getElementById('member_name');
        const memberPhone = document.getElementById('member_phone');
        const amountHidden = document.getElementById('amount');
        const amountDisplay = document.getElementById('amount_display');
        const typeRadios = Array.from(form.querySelectorAll('input[name="payment_type_id"]'));
        const methodRadios = Array.from(form.querySelectorAll('input[name="payment_method_id"]'));
        const loanBlock = document.getElementById('loan_block');
        const loanSelect = document.getElementById('loan_id');
        const dateInput = document.getElementById('paid_on');
        const dateButtons = Array.from(document.querySelectorAll('.js-date-choice'));
        const preview = document.getElementById('preview');
        const saveButtons = form.querySelectorAll('.js-save');
        let previewTimer = null;
        let previewSeq = 0;

        const fmt = function (value) { return Math.round(Number(value) || 0).toLocaleString('en-US'); };
        const escapeHtml = function (text) { const d = document.createElement('div'); d.textContent = text; return d.innerHTML; };
        const selectedType = function () { return typeRadios.find(function (r) { return r.checked; }); };
        const isLoan = function () { const r = selectedType(); return r && r.dataset.role === 'loan'; };

        function refresh() {
            const ok = memberInput.value !== ''
                && (parseFloat(amountHidden.value) || 0) >= 1
                && !! selectedType()
                && methodRadios.some(function (r) { return r.checked; })
                && dateInput.value !== ''
                && (! isLoan() || loanSelect.value !== '');
            saveButtons.forEach(function (b) { b.disabled = ! ok; });
        }

        function showPreview(html) {
            preview.innerHTML = html;
            preview.classList.toggle('d-none', html === '');
        }

        function renderLoans(loans) {
            const keep = loanSelect.value || loanSelect.dataset.old || '';
            loanSelect.dataset.old = '';
            if (! loans.length) {
                loanSelect.innerHTML = '<option value="">' + escapeHtml(t.noLoan) + '</option>';
                return;
            }
            loanSelect.innerHTML = '<option value="">' + escapeHtml(t.chooseLoan) + '</option>' + loans.map(function (loan) {
                return '<option value="' + loan.id + '"' + (loan.active ? '' : ' disabled') + '>'
                    + escapeHtml(loan.label) + ' — ' + escapeHtml(t.balance) + ' ' + fmt(loan.outstanding) + '</option>';
            }).join('');
            const active = loans.filter(function (l) { return l.active; });
            if (keep && loans.some(function (l) { return String(l.id) === String(keep); })) {
                loanSelect.value = keep;
            } else if (active.length === 1) {
                loanSelect.value = String(active[0].id);
            }
        }

        function render(data, amount) {
            if (data.ledger_role === 'loan') {
                renderLoans(data.loans || []);
                showPreview(data.loans && data.loans.length ? '<span class="text-body-secondary">' + escapeHtml(t.loanNote) + '</span>' : '<span class="text-danger">' + escapeHtml(t.noLoan) + '</span>');
                return;
            }
            if (data.ledger_role === 'shares') {
                const price = Number(data.share_price) || 0;
                const count = price > 0 ? Math.floor(amount / price + 0.000001) : 0;
                const ok = count >= 1 && Math.abs(count * price - amount) < 0.01;
                showPreview(ok
                    ? '<span class="text-success">' + escapeHtml(t.sharesOk.replace(':count', fmt(count)).replace(':price', fmt(price))) + '</span>'
                    : '<span class="text-danger">' + escapeHtml(t.sharesBad.split(':price').join(fmt(price))) + '</span>');
                return;
            }
            if (data.ledger_role === 'none') {
                showPreview('<span class="text-body-secondary">' + escapeHtml(t.recordedOnly) + '</span>');
                return;
            }
            if (! data.arrears || ! data.arrears.length) {
                showPreview('<span class="text-success">' + escapeHtml(t.noArrears) + '</span>');
                return;
            }
            const rows = (data.allocation || []).map(function (row) {
                const parts = [];
                if (row.penalty_pay > 0) { parts.push(escapeHtml(t.penalty) + ' ' + fmt(row.penalty_pay)); }
                if (row.contribution_pay > 0) { parts.push(escapeHtml(t.fee) + ' ' + fmt(row.contribution_pay)); }
                return '<li><span>' + escapeHtml(row.label) + '</span><b>' + parts.join(' + ') + '</b></li>';
            }).join('');
            const credit = data.credit_after > 0 ? '<div class="text-success mt-1">' + escapeHtml(t.credit) + ' ' + fmt(data.credit_after) + '</div>' : '';
            showPreview('<div class="fw-semibold mb-1">' + escapeHtml(t.goesTo) + '</div><ul class="rp-alloc">' + rows + '</ul>' + credit);
        }

        function updatePreview() {
            clearTimeout(previewTimer);
            const type = selectedType();
            loanBlock.classList.toggle('d-none', ! isLoan());
            if (! isLoan()) { loanSelect.value = ''; }
            refresh();

            const amount = parseFloat(amountHidden.value) || 0;
            // A loan repayment needs the member's loans even before an amount is typed.
            if (! memberInput.value || ! type || (amount < 1 && ! isLoan())) {
                showPreview('');
                return;
            }

            previewTimer = setTimeout(function () {
                const seq = ++previewSeq;
                const params = new URLSearchParams({ member_id: memberInput.value, amount: Math.max(amount, 1), payment_type_id: type.value });
                fetch(previewUrl + '?' + params.toString(), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                    .then(function (response) { return response.ok ? response.json() : Promise.reject(); })
                    .then(function (data) {
                        if (seq !== previewSeq) { return; }
                        render(data, amount);
                        refresh();
                    })
                    .catch(function () { showPreview(''); });
            }, 250);
        }

        // Amount with thousands separators
        amountDisplay.addEventListener('input', function () {
            const digits = amountDisplay.value.replace(/[^0-9]/g, '');
            amountHidden.value = digits;
            amountDisplay.value = digits === '' ? '' : fmt(digits);
            updatePreview();
        });

        // Member search
        const search = document.getElementById('member_search');
        const rows = Array.from(document.querySelectorAll('.js-member'));
        const noMatch = document.getElementById('member_no_match');
        const modalEl = document.getElementById('memberModal');

        search.addEventListener('input', function () {
            const term = search.value.trim().toLowerCase();
            let shown = 0;
            rows.forEach(function (row) {
                const match = row.dataset.search.includes(term);
                row.classList.toggle('d-none', ! match);
                if (match) { shown++; }
            });
            noMatch.classList.toggle('d-none', shown > 0);
        });
        modalEl.addEventListener('shown.bs.modal', function () { search.focus(); });
        modalEl.addEventListener('hidden.bs.modal', function () {
            search.value = '';
            search.dispatchEvent(new Event('input'));
        });

        rows.forEach(function (row) {
            row.addEventListener('click', function () {
                memberInput.value = row.dataset.id;
                memberName.textContent = row.dataset.name;
                memberName.classList.remove('pos-placeholder');
                memberPhone.textContent = row.dataset.phone || '';
                loanSelect.value = '';
                bootstrap.Modal.getOrCreateInstance(modalEl).hide();
                updatePreview();
                if (! amountHidden.value) {
                    setTimeout(function () { amountDisplay.focus(); }, 300);
                }
            });
        });

        typeRadios.forEach(function (r) { r.addEventListener('change', updatePreview); });
        methodRadios.forEach(function (r) { r.addEventListener('change', refresh); });
        loanSelect.addEventListener('change', refresh);

        // Date: Today / Yesterday / Pick date
        function chooseDate(choice) {
            dateButtons.forEach(function (b) { b.classList.toggle('active', b.dataset.choice === choice); });
            if (choice === 'today') {
                dateInput.value = todayDate;
                dateInput.classList.add('d-none');
            } else if (choice === 'yesterday') {
                const d = new Date(todayDate + 'T00:00:00');
                d.setDate(d.getDate() - 1);
                dateInput.value = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
                dateInput.classList.add('d-none');
            } else {
                dateInput.classList.remove('d-none');
                dateInput.focus();
            }
            refresh();
        }
        dateButtons.forEach(function (b) { b.addEventListener('click', function () { chooseDate(b.dataset.choice); }); });
        dateInput.addEventListener('change', refresh);
        if (dateInput.value && dateInput.value !== todayDate) {
            dateButtons.forEach(function (b) { b.classList.toggle('active', b.dataset.choice === 'pick'); });
            dateInput.classList.remove('d-none');
        }

        // Save once
        form.addEventListener('submit', function (event) {
            if (form.dataset.submitting === '1') {
                event.preventDefault();
                return;
            }
            form.dataset.submitting = '1';
            saveButtons.forEach(function (b) { b.disabled = true; b.textContent = t.saving; });
        });
        window.addEventListener('pageshow', function (event) {
            if (event.persisted) {
                form.dataset.submitting = '';
                saveButtons.forEach(function (b) { b.textContent = t.save; });
                refresh();
            }
        });

        // Phone: leave the "Payment saved" panel and show the empty form
        const recordAnother = document.getElementById('record_another');
        if (recordAnother) {
            recordAnother.addEventListener('click', function () {
                document.getElementById('payment_pos').classList.remove('pos-just-saved');
                window.scrollTo(0, 0);
            });
        }

        updatePreview();
        refresh();
    })();
</script>
@endpush
