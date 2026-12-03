@extends("layouts.master")

@php
    $today = now()->toDateString();
    $overdue = $loan->isOverdue($today);
    $outstanding = $loan->outstandingBalance();
    $total = $loan->totalPayable();
    $paid = max(0, $total - $outstanding);
    $percent = $total > 0 ? (int) round($paid / $total * 100) : 0;
    $isActive = $loan->status === \App\Models\Loan::STATUS_DISBURSED;
    $statusLabel = match (true) {
        $overdue => __('Overdue'),
        $isActive => __('Active'),
        $loan->status === \App\Models\Loan::STATUS_COMPLETED => __('Fully repaid'),
        default => __(ucfirst(str_replace('_', ' ', $loan->status))),
    };
    $next = $loan->installments->sortBy('number')->first(fn ($i) => $i->balance() > 0);
    $nextLate = $next && $next->due_date->toDateString() < $today;
@endphp

@section('content-title')
    {{ $loan->loanType->name }}
@endsection

@section('content-sub-title')
    <li class="breadcrumb-item"><a href="{{ route('home') }}"><i class="bi bi-house"></i></a></li>
    <li class="breadcrumb-item"><a href="{{ route('account.loans.index') }}">{{ __('My loans') }}</a></li>
    <li class="breadcrumb-item active">#{{ $loan->id }}</li>
@endsection

@section("content")
<div class="col-12 ff-home ff-narrow">
    <a href="{{ route('account.loans.index') }}" class="ff-back d-lg-none"><i class="bi bi-chevron-left" aria-hidden="true"></i> {{ __('My loans') }}</a>

    {{-- Balance --}}
    <section class="ff-hero">
        <div class="ff-hero__top">
            <span class="ff-hero__label">{{ $loan->loanType->name }} · #{{ $loan->id }}</span>
            <span class="ff-chip {{ $overdue ? 'ff-chip--late' : ($isActive ? 'ff-chip--ok' : 'ff-chip--muted') }}">{{ $statusLabel }}</span>
        </div>
        <div class="ff-hero__label mt-3">{{ __('Balance remaining') }}</div>
        <div class="ff-hero__big">TZS {{ formatAmount($outstanding) }}</div>
        <div class="ff-bar"><div style="width: {{ $percent }}%"></div></div>
        <div class="ff-hero__lines">
            <div><span>{{ __('Paid :paid of :total', ['paid' => formatAmount($paid), 'total' => formatAmount($total)]) }}</span><b>{{ $percent }}%</b></div>
        </div>
    </section>

    {{-- Next payment --}}
    @if ($next)
        <section class="ff-card ff-next {{ $nextLate ? 'is-late' : '' }}">
            <div>
                <div class="ff-tile__label">{{ $nextLate ? __('Overdue since :date', ['date' => $next->due_date->translatedFormat('j M Y')]) : __('Next payment') }}</div>
                <div class="ff-tile__value">TZS {{ formatAmount($next->balance()) }}</div>
            </div>
            @unless ($nextLate)
                <div class="ff-next__date">
                    <span>{{ $next->due_date->translatedFormat('j') }}</span>
                    {{ $next->due_date->translatedFormat('M') }}
                </div>
            @endunless
        </section>
    @endif

    <div class="ff-tiles">
        <div class="ff-tile">
            <div class="ff-tile__label">{{ __('Loan amount') }}</div>
            <div class="ff-tile__value">{{ formatAmount($loan->effectiveAmount()) }}</div>
            <div class="ff-row__sub">{{ trans_choice(':count month|:count months', $loan->effectiveDurationMonths()) }} · {{ __('Interest :rate%', ['rate' => (float) $loan->interest_rate]) }}</div>
        </div>
        <div class="ff-tile">
            <div class="ff-tile__label">{{ __('Received on') }}</div>
            <div class="ff-tile__value">{{ $loan->disbursed_on?->translatedFormat('j M Y') ?? '—' }}</div>
        </div>
    </div>

    {{-- Repayment plan --}}
    <section class="ff-card">
        <div class="ff-card__head"><h2>{{ __('Repayment plan') }}</h2></div>
        @forelse ($loan->installments->sortBy('number') as $installment)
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
                    <div class="ff-row__sub">{{ $installment->due_date->translatedFormat('j M Y') }}</div>
                </div>
                <span class="ff-chip ff-chip--{{ $kind }}">{{ $label }}</span>
            </div>
        @empty
            <p class="ff-empty">{{ __('No repayment plan yet.') }}</p>
        @endforelse
    </section>

    {{-- Penalties --}}
    @if ($loan->penalties->isNotEmpty())
        <section class="ff-card">
            <div class="ff-card__head"><h2>{{ __('Late penalties') }}</h2></div>
            @foreach ($loan->penalties as $penalty)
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

    {{-- Repayments --}}
    <section class="ff-card">
        <div class="ff-card__head"><h2>{{ __('My repayments') }}</h2></div>
        @forelse ($loan->payments->sortByDesc('paid_on') as $payment)
            <div class="ff-row ff-row--plain">
                <div class="ff-row__main">
                    <div class="ff-row__title">{{ $payment->paid_on->translatedFormat('j M Y') }}</div>
                    <div class="ff-row__sub">{{ $payment->paymentMethod?->name ?? '—' }}@if ($payment->reference) · {{ $payment->reference }}@endif</div>
                </div>
                <b class="ff-text-ok">+{{ formatAmount($payment->amount) }}</b>
            </div>
        @empty
            <p class="ff-empty">{{ __('No repayments recorded yet.') }}</p>
        @endforelse
    </section>
</div>
@endsection

@push("page_scripts")
    @include('partials.notification')
@endpush
