@extends("layouts.master")

@section('content-title')
    Record Loan
@endsection

@section('content-sub-title')
    <li class="breadcrumb-item"><a href="{{ route('home') }}"><i class="bi bi-house"></i></a></li>
    <li class="breadcrumb-item"><a href="{{ route('loans.index') }}">Loans</a></li>
    <li class="breadcrumb-item active">Record Loan</li>
@endsection

@section("content")
<div class="col-lg-8">
    <div class="card">
        <div class="card-header"><h3 class="card-title">Loan given to a member</h3></div>
        <form method="POST" action="{{ route('loans.store') }}" id="loan-form">
            @csrf
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Member <span class="text-danger">*</span></label>
                        <select name="member_id" class="form-select f-member" required>
                            <option value="">Select member</option>
                            @foreach ($members as $member)
                                <option value="{{ $member->id }}" @selected((string) old('member_id') === (string) $member->id)>{{ $member->name }}{{ $member->phone ? ' ('.$member->phone.')' : '' }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Loan type <span class="text-danger">*</span></label>
                        <select name="loan_type_id" class="form-select f-loan-type" required>
                            <option value="">Select loan type</option>
                            @foreach ($loanTypes as $type)
                                <option value="{{ $type->id }}"
                                    data-min-amount="{{ $type->min_amount }}" data-max-amount="{{ $type->max_amount }}"
                                    data-min-months="{{ $type->min_duration_months }}" data-max-months="{{ $type->max_duration_months }}"
                                    @selected((string) old('loan_type_id') === (string) $type->id)>{{ $type->name }}</option>
                            @endforeach
                        </select>
                        <div class="form-text f-limits-hint"></div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Amount (TZS) <span class="text-danger">*</span></label>
                        <input type="number" name="amount" class="form-control f-amount" min="1" step="1" required value="{{ old('amount') }}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Duration (months) <span class="text-danger">*</span></label>
                        <input type="number" name="duration_months" class="form-control f-months" min="1" step="1" required value="{{ old('duration_months') }}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Released on <span class="text-danger">*</span></label>
                        <input type="date" name="disbursed_on" class="form-control f-released-on" max="{{ now()->toDateString() }}" required value="{{ old('disbursed_on', now()->toDateString()) }}">
                        <div class="form-text">The date the member received the money. Pick an earlier date for an older loan.</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Payment method <span class="text-danger">*</span></label>
                        <select name="payment_method_id" class="form-select" required>
                            <option value="">Select method</option>
                            @foreach ($paymentMethods as $method)
                                <option value="{{ $method->id }}" @selected((string) old('payment_method_id', $paymentMethods->count() === 1 ? $method->id : '') === (string) $method->id)>{{ $method->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Reference</label>
                        <input type="text" name="reference" class="form-control" maxlength="150" value="{{ old('reference') }}">
                    </div>
                    <div class="col-12">
                        <label class="form-label">Purpose</label>
                        <textarea name="purpose" class="form-control" rows="2" maxlength="1000">{{ old('purpose') }}</textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Notes</label>
                        <textarea name="notes" class="form-control" rows="2" maxlength="1000">{{ old('notes') }}</textarea>
                    </div>
                </div>

                <hr>
                <div class="loan-warnings"></div>
                <div class="schedule-preview">
                    <div class="text-muted small">Select a member, loan type, amount and duration to see the repayment schedule.</div>
                </div>
            </div>
            <div class="card-footer text-end">
                <a href="{{ route('loans.index') }}" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary">Record loan</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push("page_scripts")
    @include('partials.notification')
    <script>
        $(function () {
            function formatTzs(value) {
                return Number(value).toLocaleString('en-US', { maximumFractionDigits: 0 });
            }

            function renderSchedule(rows) {
                var body = rows.map(function (r) {
                    return '<tr><td>' + r.number + '</td><td>' + r.due_date + '</td><td class="text-end">'
                        + formatTzs(r.principal) + '</td><td class="text-end">' + formatTzs(r.interest)
                        + '</td><td class="text-end">' + formatTzs(r.amount) + '</td></tr>';
                }).join('');

                return '<table class="table table-sm table-bordered"><thead><tr><th>#</th><th>Due</th><th class="text-end">Principal</th><th class="text-end">Interest</th><th class="text-end">Amount</th></tr></thead><tbody>' + body + '</tbody></table>';
            }

            function updatePreview() {
                var memberId = $('.f-member').val();
                var loanTypeId = $('.f-loan-type').val();
                var amount = $('.f-amount').val();
                var months = $('.f-months').val();
                var releasedOn = $('.f-released-on').val();

                var $type = $('.f-loan-type option:selected');
                if ($type.val()) {
                    $('.f-limits-hint').text('Amount: TZS ' + formatTzs($type.data('min-amount')) + ' – ' + formatTzs($type.data('max-amount'))
                        + '. Duration: ' + $type.data('min-months') + ' – ' + $type.data('max-months') + ' months.');
                } else {
                    $('.f-limits-hint').text('');
                }

                if (! memberId || ! loanTypeId || ! amount || ! months) {
                    $('.loan-warnings').html('');
                    $('.schedule-preview').html('<div class="text-muted small">Select a member, loan type, amount and duration to see the repayment schedule.</div>');
                    return;
                }

                $.getJSON(@json(route('loans.preview')), { member_id: memberId, loan_type_id: loanTypeId, amount: amount, duration_months: months, disbursed_on: releasedOn })
                    .done(function (data) {
                        var warnings = '';

                        if (data.has_active_loan) {
                            warnings += '<div class="alert alert-danger">This member already has a loan that is not fully repaid. Record its repayments first.</div>';
                        }
                        if (! data.within_limits) {
                            warnings += '<div class="alert alert-danger">This amount/duration is outside the loan type\'s limits.</div>';
                        }

                        $('.loan-warnings').html(warnings);
                        $('.schedule-preview').html(data.installments.length
                            ? '<h6>Repayment schedule</h6>' + renderSchedule(data.installments)
                                + '<div class="small text-muted">Total interest: TZS ' + formatTzs(data.total_interest) + '. Total payable: TZS ' + formatTzs(data.total_payable) + '.</div>'
                            : '');
                    })
                    .fail(function () {
                        $('.schedule-preview').html('<div class="text-danger small">Could not load the preview.</div>');
                    });
            }

            $(document).on('change input', '.f-member, .f-loan-type, .f-amount, .f-months, .f-released-on', updatePreview);
            updatePreview();
        });
    </script>
@endpush
