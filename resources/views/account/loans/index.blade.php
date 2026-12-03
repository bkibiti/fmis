@extends("layouts.master")

@section('content-title')
    {{ __('My loans') }}
@endsection

@section('content-sub-title')
    <li class="breadcrumb-item"><a href="{{ route('home') }}"><i class="bi bi-house"></i></a></li>
    <li class="breadcrumb-item active">{{ __('My loans') }}</li>
@endsection

@php
    $today = now()->toDateString();
    $current = $loans->filter(fn ($l) => $l->status === \App\Models\Loan::STATUS_DISBURSED);
    $others = $loans->reject(fn ($l) => $l->status === \App\Models\Loan::STATUS_DISBURSED);
@endphp

@section("content")
<div class="col-12 ff-home ff-narrow">
    @forelse ($current as $loan)
        @php
            $outstanding = $loan->outstandingBalance();
            $total = $loan->totalPayable();
            $paid = max(0, $total - $outstanding);
            $percent = $total > 0 ? (int) round($paid / $total * 100) : 0;
            $overdue = $loan->isOverdue($today);
            $next = $loan->installments->sortBy('number')->first(fn ($i) => $i->balance() > 0);
            $nextLate = $next && $next->due_date->toDateString() < $today;
        @endphp
        <a href="{{ route('account.loans.show', $loan) }}" class="ff-hero ff-hero--link">
            <div class="ff-hero__top">
                <span class="ff-hero__label">{{ $loan->loanType->name }} · {{ formatAmount($loan->effectiveAmount()) }}</span>
                <span class="ff-chip {{ $overdue ? 'ff-chip--late' : 'ff-chip--ok' }}">{{ $overdue ? __('Overdue') : __('Active') }}</span>
            </div>
            <div class="ff-hero__label mt-3">{{ __('Balance remaining') }}</div>
            <div class="ff-hero__big">TZS {{ formatAmount($outstanding) }}</div>
            <div class="ff-bar"><div style="width: {{ $percent }}%"></div></div>
            <div class="ff-hero__lines">
                <div><span>{{ __('Paid :paid of :total', ['paid' => formatAmount($paid), 'total' => formatAmount($total)]) }}</span><b>{{ $percent }}%</b></div>
                @if ($next)
                    <div>
                        <span>{{ $nextLate ? __('Overdue since :date', ['date' => $next->due_date->translatedFormat('j M')]) : __('Next payment · :date', ['date' => $next->due_date->translatedFormat('j M Y')]) }}</span>
                        <b>{{ formatAmount($next->balance()) }}</b>
                    </div>
                @endif
            </div>
            <div class="ff-hero__more">{{ __('See details') }} <i class="bi bi-chevron-right" aria-hidden="true"></i></div>
        </a>
    @empty
        <section class="ff-card text-center py-4">
            <i class="bi bi-cash-coin fs-1 text-body-secondary" aria-hidden="true"></i>
            <p class="ff-empty mb-0">{{ __('You have no active loan.') }}</p>
        </section>
    @endforelse

    @if ($others->isNotEmpty())
        <section class="ff-card">
            <div class="ff-card__head"><h2>{{ __('Past loans') }}</h2></div>
            @foreach ($others as $loan)
                <a href="{{ route('account.loans.show', $loan) }}" class="ff-row">
                    <span class="ff-avatar ff-avatar--ok"><i class="bi bi-check2" aria-hidden="true"></i></span>
                    <div class="ff-row__main">
                        <div class="ff-row__title">{{ $loan->loanType->name }} · {{ formatAmount($loan->effectiveAmount()) }}</div>
                        <div class="ff-row__sub">
                            {{ $loan->status === \App\Models\Loan::STATUS_COMPLETED ? __('Fully repaid') : __(ucfirst(str_replace('_', ' ', $loan->status))) }}
                            @if ($loan->disbursed_on) · {{ $loan->disbursed_on->translatedFormat('M Y') }}@endif
                        </div>
                    </div>
                    <i class="bi bi-chevron-right ff-list__chev" aria-hidden="true"></i>
                </a>
            @endforeach
        </section>
    @endif
</div>
@endsection

@push("page_scripts")
    @include('partials.notification')
@endpush
