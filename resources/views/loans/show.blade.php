@extends("layouts.master")

@php
    $today = now()->toDateString();
    $overdue = $loan->isOverdue($today);
    $statusLabel = match (true) {
        $overdue => 'Overdue',
        $loan->status === 'disbursed' => 'Active',
        default => ucfirst($loan->status),
    };
    $statusBadge = match (true) {
        $overdue => 'text-bg-danger',
        $loan->status === 'disbursed' => 'text-bg-success',
        default => 'text-bg-secondary',
    };
@endphp

@section('content-title')
    Loan #{{ $loan->id }} — {{ $loan->member->name }}
@endsection

@section('content-sub-title')
    <li class="breadcrumb-item"><a href="{{ route('home') }}"><i class="bi bi-house"></i></a></li>
    <li class="breadcrumb-item"><a href="{{ route('loans.index') }}">Loans</a></li>
    <li class="breadcrumb-item active">#{{ $loan->id }}</li>
@endsection

@section("content")
<div class="col-12 d-flex justify-content-between align-items-center mb-3">
    <div>
        <span class="badge {{ $statusBadge }} fs-6">{{ $statusLabel }}</span>
    </div>
    <div class="d-flex gap-2">
        @can('Manage Loans')
            @if ($loan->payments->isEmpty())
                <form method="POST" action="{{ route('loans.destroy', $loan) }}" onsubmit="return confirm('Delete this loan and its schedule? This cannot be undone.');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-outline-danger btn-sm"><i class="bi bi-trash"></i> Delete loan</button>
                </form>
            @endif
        @endcan
        @can('Record Loan Repayments')
            @if ($loan->status === 'disbursed')
                <button type="button" class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#record-payment">
                    <i class="bi bi-cash-coin"></i> Record repayment
                </button>
            @endif
        @endcan
    </div>
</div>

<div class="col-md-3 mb-3">
    <div class="card text-center"><div class="card-body">
        <div class="text-body-secondary small text-uppercase">Loan</div>
        <div class="fs-5 fw-bold">TZS {{ formatAmount($loan->effectiveAmount()) }} / {{ $loan->effectiveDurationMonths() }} mo</div>
    </div></div>
</div>
<div class="col-md-3 mb-3">
    <div class="card text-center"><div class="card-body">
        <div class="text-body-secondary small text-uppercase">Total to pay</div>
        <div class="fs-5 fw-bold">TZS {{ formatAmount($loan->totalPayable()) }}</div>
    </div></div>
</div>
<div class="col-md-3 mb-3">
    <div class="card text-center"><div class="card-body">
        <div class="text-body-secondary small text-uppercase">Released on</div>
        <div class="fs-5 fw-bold">{{ $loan->disbursed_on?->format('j M Y') ?? '—' }}</div>
        @can('Manage Loans')
            <button type="button" class="btn btn-link btn-sm p-0" data-bs-toggle="modal" data-bs-target="#change-release-date">Correct date</button>
        @endcan
    </div></div>
</div>
<div class="col-md-3 mb-3">
    <div class="card text-center"><div class="card-body">
        <div class="text-body-secondary small text-uppercase">Outstanding</div>
        <div class="fs-5 fw-bold {{ $loan->outstandingBalance() > 0 ? ($overdue ? 'text-danger' : '') : 'text-success' }}">TZS {{ formatAmount($loan->outstandingBalance()) }}</div>
    </div></div>
</div>



<div class="col-12 mb-3">
    <div class="card"><div class="card-body d-flex flex-wrap gap-4 small">
        <div><span class="text-body-secondary">Loan type</span><br><b>{{ $loan->loanType->name }} · {{ $loan->interest_method === 'fixed' ? 'Fixed' : 'Monthly reducing' }} @ {{ formatAmount($loan->interest_rate) }}%</b></div>
        <div><span class="text-body-secondary">Payment method</span><br><b>{{ $loan->disbursementPaymentMethod?->name ?? '—' }}</b></div>
        <div><span class="text-body-secondary">Reference</span><br><b>{{ $loan->disbursement_reference ?: '—' }}</b></div>
        @if ($loan->purpose)<div><span class="text-body-secondary">Purpose</span><br><b>{{ $loan->purpose }}</b></div>@endif
        @if ($loan->disbursement_notes)<div><span class="text-body-secondary">Notes</span><br><b>{{ $loan->disbursement_notes }}</b></div>@endif
    </div></div>
</div>

<div class="col-12">
    <div class="card mb-3">
        <div class="card-header">
            <ul class="nav nav-tabs card-header-tabs" role="tablist">
                <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-schedule" type="button">Schedule</button></li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-penalties" type="button">Penalties</button></li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-payments" type="button">Payments</button></li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-timeline" type="button">Timeline</button></li>
            </ul>
        </div>
        <div class="card-body p-0">
            <div class="tab-content">
                <div class="tab-pane fade show active p-0" id="tab-schedule">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0">
                            <thead><tr><th>#</th><th>Due date</th><th class="text-end">Principal</th><th class="text-end">Interest</th><th class="text-end">Amount</th><th class="text-end">Paid</th><th class="text-end">Balance</th><th>Status</th></tr></thead>
                            <tbody>
                                @forelse ($loan->installments as $installment)
                                    <tr>
                                        <td>{{ $installment->number }}</td>
                                        <td>{{ $installment->due_date->format('j M Y') }}</td>
                                        <td class="text-end">{{ formatAmount($installment->principal) }}</td>
                                        <td class="text-end">{{ formatAmount($installment->interest) }}</td>
                                        <td class="text-end">{{ formatAmount($installment->amount) }}</td>
                                        <td class="text-end">{{ formatAmount($installment->amount_paid) }}</td>
                                        <td class="text-end">{{ formatAmount($installment->balance()) }}</td>
                                        <td>{{ $installment->isFullyPaid() ? 'Paid' : ($installment->amount_paid > 0 ? 'Partly paid' : 'Unpaid') }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="8" class="text-muted p-3">No schedule.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="tab-pane fade p-0" id="tab-penalties">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0">
                            <thead><tr><th>Charged on</th><th class="text-end">Amount</th><th class="text-end">Paid</th><th class="text-end">Balance</th></tr></thead>
                            <tbody>
                                @forelse ($loan->penalties as $penalty)
                                    <tr>
                                        <td>{{ $penalty->charged_on->format('j M Y') }}</td>
                                        <td class="text-end">{{ formatAmount($penalty->amount) }}</td>
                                        <td class="text-end">{{ formatAmount($penalty->amount_paid) }}</td>
                                        <td class="text-end">{{ formatAmount($penalty->balance()) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="text-muted p-3">No penalties charged.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="tab-pane fade p-0" id="tab-payments">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0">
                            <thead><tr><th>Paid on</th><th class="text-end">Amount</th><th>Method</th><th>Reference</th><th>Recorded by</th></tr></thead>
                            <tbody>
                                @forelse ($loan->payments as $payment)
                                    <tr>
                                        <td>{{ $payment->paid_on->format('j M Y') }}</td>
                                        <td class="text-end">{{ formatAmount($payment->amount) }}</td>
                                        <td>{{ $payment->paymentMethod?->name }}</td>
                                        <td>{{ $payment->reference ?: '—' }}</td>
                                        <td>{{ $payment->recorder?->name }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="text-muted p-3">No repayments recorded yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="tab-pane fade p-3" id="tab-timeline">
                    <ul class="list-unstyled mb-0">
                        @foreach ($loan->statusHistory as $event)
                            <li class="mb-2">
                                <strong>{{ $event->created_at->format('j M Y H:i') }}</strong> —
                                {{ $event->from_status ? ucfirst(str_replace('_', ' ', $event->from_status)).' → ' : '' }}{{ ucfirst(str_replace('_', ' ', $event->to_status)) }}
                                @if ($event->changedBy) by {{ $event->changedBy->name }} @endif
                                @if ($event->note) — {{ $event->note }} @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>

@can('Manage Loans')
    <div class="modal fade" id="change-release-date" tabindex="-1">
        <div class="modal-dialog">
            <form method="POST" action="{{ route('loans.disbursement-date', $loan) }}" class="modal-content">
                @csrf
                @method('PUT')
                <div class="modal-header">
                    <h5 class="modal-title">Correct release date</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label" for="corrected-disbursed-on">Released on <span class="text-danger">*</span></label>
                    <input type="date" id="corrected-disbursed-on" name="disbursed_on" class="form-control" max="{{ now()->toDateString() }}" value="{{ $loan->disbursed_on?->toDateString() }}" required>
                    <div class="form-text">Installment amounts stay the same. Due dates move to run monthly from this date, and penalties and status are recalculated.</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-primary">Save date</button>
                </div>
            </form>
        </div>
    </div>
@endcan
@can('Record Loan Repayments')
    @if ($loan->status === 'disbursed')
        @include('contributions.payments._form', ['mode' => 'create', 'members' => [$loan->member]])
    @endif
@endcan
@endsection

@push("page_scripts")
    @include('partials.notification')
@endpush
