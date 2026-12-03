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

@php
    $installments = $loan->installments->sortBy('number');
    $dueDate = $installments->last()?->due_date;
    $nextInstallment = $installments->first(fn ($i) => $i->balance() > 0);
    $outstanding = $loan->outstandingBalance();
@endphp

{{-- Key figures: 2 per row on phones --}}
<div class="col-12 mb-3">
    <div class="ld-cards">
        <div class="ld-card">
            <div class="ld-card__label">{{ __('Loan') }}</div>
            <div class="ld-card__value">{{ formatAmount($loan->effectiveAmount()) }}</div>
            <div class="ld-card__sub">{{ trans_choice(':count month|:count months', $loan->effectiveDurationMonths()) }} · {{ __('Interest :rate%', ['rate' => (float) $loan->interest_rate]) }}</div>
        </div>
        <div class="ld-card">
            <div class="ld-card__label">{{ __('Total to pay') }}</div>
            <div class="ld-card__value">{{ formatAmount($loan->totalPayable()) }}</div>
        </div>
        <div class="ld-card">
            <div class="ld-card__label">{{ __('Released on') }}</div>
            <div class="ld-card__value">{{ $loan->disbursed_on?->translatedFormat('j M Y') ?? '—' }}</div>
            @can('Manage Loans')
                <button type="button" class="btn btn-link btn-sm p-0" data-bs-toggle="modal" data-bs-target="#change-release-date">{{ __('Correct date') }}</button>
            @endcan
        </div>
        <div class="ld-card {{ $overdue ? 'ld-card--late' : '' }}">
            <div class="ld-card__label">{{ __('Due date') }}</div>
            <div class="ld-card__value">{{ $dueDate?->translatedFormat('j M Y') ?? '—' }}</div>
            @if ($nextInstallment && $nextInstallment->due_date->ne($dueDate))
                <div class="ld-card__sub">{{ __('Next :date', ['date' => $nextInstallment->due_date->translatedFormat('j M')]) }} · {{ formatAmount($nextInstallment->balance()) }}</div>
            @elseif ($overdue)
                <div class="ld-card__sub">{{ __('Overdue') }}</div>
            @endif
        </div>
        <div class="ld-card ld-card--wide {{ $outstanding > 0 ? ($overdue ? 'ld-card--late' : '') : 'ld-card--ok' }}">
            <div class="ld-card__label">{{ __('Outstanding') }}</div>
            <div class="ld-card__value">TZS {{ formatAmount($outstanding) }}</div>
        </div>
    </div>
</div>

{{-- Repayment plan --}}
<div class="col-lg-6 mb-3">
    <section class="ff-card h-100">
        <div class="ff-card__head"><h2>{{ __('Repayment plan') }}</h2></div>
        @forelse ($installments as $installment)
            @php
                $balance = $installment->balance();
                $late = $balance > 0 && $installment->due_date->toDateString() < $today;
                [$kind, $label] = match (true) {
                    $installment->isFullyPaid() => ['ok', __('Paid')],
                    $late => ['late', __('Overdue')],
                    $installment->amount_paid > 0 => ['due', __(':amount left', ['amount' => formatAmount($balance)])],
                    default => ['muted', __('Not yet paid')],
                };
            @endphp
            <div class="ff-row">
                <span class="ff-step ff-step--{{ $kind }}">{{ $installment->number }}</span>
                <div class="ff-row__main">
                    <div class="ff-row__title">{{ formatAmount($installment->amount) }}</div>
                    <div class="ff-row__sub">{{ $installment->due_date->translatedFormat('j M Y') }} · {{ __('principal :p + interest :i', ['p' => formatAmount($installment->principal), 'i' => formatAmount($installment->interest)]) }}</div>
                </div>
                <span class="ff-chip ff-chip--{{ $kind }}">{{ $label }}</span>
            </div>
        @empty
            <p class="ff-empty">{{ __('No repayment plan yet.') }}</p>
        @endforelse
    </section>
</div>

<div class="col-lg-6 mb-3 d-flex flex-column gap-3">
    {{-- Repayments --}}
    <section class="ff-card">
        <div class="ff-card__head">
            <h2>{{ __('Repayments') }}</h2>
            <span>{{ formatAmount($loan->payments->sum('amount')) }}</span>
        </div>
        @forelse ($loan->payments->sortByDesc('paid_on') as $payment)
            <div class="ff-row ff-row--plain">
                <div class="ff-row__main">
                    <div class="ff-row__title">{{ $payment->paid_on->translatedFormat('j M Y') }}</div>
                    @if ($payment->reference)<div class="ff-row__sub">{{ $payment->reference }}</div>@endif
                </div>
                <b class="ff-text-ok">+{{ formatAmount($payment->amount) }}</b>
            </div>
        @empty
            <p class="ff-empty">{{ __('No repayments recorded yet.') }}</p>
        @endforelse
    </section>

    {{-- Penalties (only when there are any) --}}
    @if ($loan->penalties->isNotEmpty())
        <section class="ff-card">
            <div class="ff-card__head">
                <h2>{{ __('Late penalties') }}</h2>
                <span>{{ formatAmount($loan->penalties->sum('amount')) }}</span>
            </div>
            @foreach ($loan->penalties->sortBy('charged_on') as $penalty)
                <div class="ff-row ff-row--plain">
                    <div class="ff-row__main">
                        <div class="ff-row__title">{{ formatAmount($penalty->amount) }}</div>
                        <div class="ff-row__sub">{{ $penalty->charged_on->translatedFormat('j M Y') }}</div>
                    </div>
                    @if ($penalty->balance() > 0.5)
                        <span class="ff-chip ff-chip--late">{{ __(':amount left', ['amount' => formatAmount($penalty->balance())]) }}</span>
                    @else
                        <span class="ff-chip ff-chip--ok">{{ __('Paid') }}</span>
                    @endif
                </div>
            @endforeach
        </section>
    @endif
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
