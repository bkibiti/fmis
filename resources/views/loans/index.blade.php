@extends("layouts.master")

@section('content-title')
    Loans
@endsection

@section('content-sub-title')
    <li class="breadcrumb-item"><a href="{{ route('home') }}"><i class="bi bi-house"></i></a></li>
    <li class="breadcrumb-item active">Loans</li>
@endsection

@section('page_css')
<style>
    .lo-card { background: #fff; border: 1px solid #E2E5EC; border-radius: 12px; padding: 16px 18px; height: 100%; }
    .lo-label { font-size: .75rem; font-weight: 600; text-transform: uppercase; letter-spacing: .06em; color: var(--bs-secondary-color); }
    .lo-big { font-size: 1.35rem; font-weight: 700; line-height: 1.25; margin: 4px 0; }
    .lo-note { font-size: .78rem; color: var(--bs-secondary-color); }
    .lo-split { display: flex; height: 22px; border-radius: 6px; overflow: hidden; gap: 2px; background: #E6E9F0; }
    .lo-dot { display: inline-block; width: 10px; height: 10px; border-radius: 3px; margin-right: 5px; }
    .lo-row { display: flex; justify-content: space-between; gap: 10px; padding: 7px 0; border-bottom: 1px solid #E6E9F0; font-size: .85rem; }
    .lo-row:last-child { border-bottom: 0; }
    .lo-stat { border-radius: 8px; padding: 10px 4px; text-align: center; }
    .lo-bars { display: flex; align-items: flex-end; gap: 8px; height: 130px; border-bottom: 1px solid #E6E9F0; }
    .lo-bar-col { flex: 1; height: 100%; display: flex; flex-direction: column; justify-content: flex-end; align-items: center; gap: 2px; }
    .lo-bar { width: 100%; background: #1A2358; border-radius: 3px 3px 0 0; }
    .lo-bar-labels { display: flex; gap: 8px; font-size: 11px; color: #8A93A5; }
    .lo-bar-labels span { flex: 1; text-align: center; }
</style>
@endsection

@section("content")
@php
    $o = $overview;
    $fmt = fn ($v) => formatAmount($v);
    $millions = fn ($v) => $v > 0 ? number_format($v / 1000000, 1) : '—';
@endphp
<div class="col-12 d-flex flex-wrap justify-content-end align-items-center gap-2 mb-3">
    <form method="GET" class="d-flex align-items-center gap-2">
        <input type="hidden" name="tab" value="{{ $tab }}">
        @if ($memberId)<input type="hidden" name="member_id" value="{{ $memberId }}">@endif
        @if ($loanTypeId)<input type="hidden" name="loan_type_id" value="{{ $loanTypeId }}">@endif
        <label for="lo-year" class="small text-body-secondary mb-0">Released in</label>
        <select id="lo-year" name="year" class="form-select form-select-sm" style="width: auto" onchange="this.form.submit()">
            <option value="all" @selected($overviewYear === null)>All years</option>
            @foreach ($overviewYears as $y)
                <option value="{{ $y }}" @selected($overviewYear === $y)>{{ $y }}</option>
            @endforeach
        </select>
    </form>
    <a href="{{ route('loans.details') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-list-columns-reverse"></i> {{ __('Loan details') }}</a>
    @can('Manage Loans')
        <a href="{{ route('loans.create') }}" class="btn btn-success btn-sm"><i class="bi bi-plus-lg"></i> Record loan</a>
    @endcan
</div>

{{-- Headline cards --}}
<div class="col-12 mb-3">
    <div class="row g-3">
        <div class="col-sm-6 col-xl">
            <div class="lo-card" style="background:#0E1430;border-color:#0E1430;color:#fff">
                <div class="lo-label" style="color:#AEB6D3">Total released</div>
                <div class="lo-big">{{ $fmt($o['released']) }}</div>
                <div class="lo-note" style="color:#AEB6D3">{{ $o['count'] }} {{ \Illuminate\Support\Str::plural('loan', $o['count']) }} · average {{ $fmt(round($o['average'], -2)) }}</div>
            </div>
        </div>
        <div class="col-sm-6 col-xl">
            <div class="lo-card" style="border-left:5px solid #2E7D32">
                <div class="lo-label">Repaid</div>
                <div class="lo-big">{{ $fmt($o['repaid']) }}</div>
                <div class="lo-note">Principal back: {{ $fmt($o['principal_back']) }} ({{ $o['principal_back_pct'] }}%)</div>
            </div>
        </div>
        <div class="col-sm-6 col-xl">
            <div class="lo-card" style="border-left:5px solid #C4512B">
                <div class="lo-label">Still to collect</div>
                <div class="lo-big">{{ $fmt($o['still_to_collect']) }}</div>
                <div class="lo-note">Principal {{ $fmt($o['principal_outstanding']) }} · interest {{ $fmt($o['interest_due']) }} · penalties {{ $fmt($o['penalties_unpaid']) }}</div>
            </div>
        </div>
        <div class="col-sm-6 col-xl">
            <div class="lo-card" style="border-left:5px solid #2A3A8C">
                <div class="lo-label">Profit earned</div>
                <div class="lo-big">{{ $fmt($o['profit_earned']) }}</div>
                <div class="progress mb-1" style="height:6px"><div class="progress-bar" style="width: {{ $o['profit_pct'] }}%; background:#2A3A8C"></div></div>
                <div class="lo-note">{{ $o['profit_pct'] }}% of <b class="text-body">{{ $fmt($o['profit_expected']) }}</b> expected</div>
            </div>
        </div>
        <div class="col-sm-6 col-xl">
            <div class="lo-card" style="background:#FBEDEA;border-color:#F3CFC7">
                <div class="lo-label" style="color:#A12A1C">Overdue</div>
                <div class="lo-big" style="color:#A12A1C">{{ $fmt($o['overdue_total']) }}</div>
                <div class="lo-note" style="color:#7A3328">{{ $o['overdue']->count() }} {{ \Illuminate\Support\Str::plural('loan', $o['overdue']->count()) }} · {{ $o['overdue_share'] }}% of what is still to collect</div>
            </div>
        </div>
    </div>
</div>

{{-- Active loans: one card per loan, overdue first (works on phones and desktop) --}}
@php
    $todayStr = now()->toDateString();
    $weekAhead = now()->addDays(7)->toDateString();
@endphp
<div class="col-lg-8 mb-3">
    <div class="lo-card">
        <div class="d-flex justify-content-between align-items-baseline mb-2">
            <h6 class="fw-bold mb-0">{{ __('Active loans') }}</h6>
            <span class="small text-body-secondary">{{ trans_choice(':count loan|:count loans', $activeLoans->count()) }} · {{ formatAmount($activeLoans->sum(fn ($l) => $l->outstandingBalance())) }}</span>
        </div>
        <div class="ff-loan-list">
            @forelse ($activeLoans as $loan)
                @php
                    $pct = $loan->installments->isNotEmpty() ? $overviewService->repaidPercent($loan) : 0;
                    $nextInstallment = $loan->installments->sortBy('number')->first(fn ($i) => $i->balance() > 0);
                    $isOverdue = $loan->isOverdue($todayStr) || ($nextInstallment && $nextInstallment->due_date->toDateString() < $todayStr);
                    $dueSoon = ! $isOverdue && $nextInstallment && $nextInstallment->due_date->toDateString() <= $weekAhead;
                    [$chipKind, $chipText] = $isOverdue ? ['late', __('Overdue')] : ($dueSoon ? ['due', __('Due soon')] : ['ok', __('On track')]);
                @endphp
                <div class="ff-loan position-relative">
                    <div class="ff-loan__top">
                        <span class="ff-avatar">{{ initials($loan->member->name) }}</span>
                        <div class="ff-row__main">
                            <a href="{{ route('loans.show', $loan) }}" class="ff-row__title d-block stretched-link text-reset text-decoration-none">{{ $loan->member->name }}</a>
                            <div class="ff-row__sub">{{ $loan->loanType->name }} · {{ formatAmount($loan->effectiveAmount()) }}@if ($loan->disbursed_on) · {{ $loan->disbursed_on->translatedFormat('j M Y') }}@endif</div>
                        </div>
                        <span class="ff-chip ff-chip--{{ $chipKind }}">{{ $chipText }}</span>
                        @can('Manage Loans')
                            @if ($loan->payments_count === 0)
                                <form method="POST" action="{{ route('loans.destroy', $loan) }}" class="position-relative" style="z-index: 2;" onsubmit="return confirm('Delete this loan and its schedule? This cannot be undone.');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-link text-danger p-0" title="Delete loan"><i class="bi bi-trash"></i></button>
                                </form>
                            @endif
                        @endcan
                    </div>
                    <div class="ff-progress ff-progress--navy"><div style="width: {{ $pct }}%"></div></div>
                    <div class="ff-loan__foot">
                        <span>{{ __(':percent% repaid', ['percent' => $pct]) }} · {{ __('owes :amount', ['amount' => formatAmount($loan->outstandingBalance())]) }}</span>
                        @if ($nextInstallment)
                            <span class="{{ $isOverdue ? 'ff-text-late fw-semibold' : '' }}">
                                {{ $isOverdue ? __('Late since :date', ['date' => $nextInstallment->due_date->translatedFormat('j M')]) : __('Next :date', ['date' => $nextInstallment->due_date->translatedFormat('j M')]) }}
                                · {{ formatAmount($nextInstallment->balance()) }}
                            </span>
                        @endif
                    </div>
                </div>
            @empty
                <p class="ff-empty mb-0">{{ __('No active loans.') }}</p>
            @endforelse
        </div>

        @if ($completedLoans->isNotEmpty())
            <details class="ff-completed mt-3">
                <summary>{{ __('Fully repaid loans') }} ({{ $completedLoans->count() }})</summary>
                @foreach ($completedLoans as $loan)
                    <div class="ff-row position-relative">
                        <span class="ff-avatar ff-avatar--ok"><i class="bi bi-check2" aria-hidden="true"></i></span>
                        <div class="ff-row__main">
                            <a href="{{ route('loans.show', $loan) }}" class="ff-row__title d-block stretched-link text-reset text-decoration-none">{{ $loan->member->name }}</a>
                            <div class="ff-row__sub">{{ $loan->loanType->name }} · {{ formatAmount($loan->effectiveAmount()) }}@if ($loan->disbursed_on) · {{ $loan->disbursed_on->translatedFormat('M Y') }}@endif</div>
                        </div>
                        @can('Manage Loans')
                            @if ($loan->payments_count === 0)
                                <form method="POST" action="{{ route('loans.destroy', $loan) }}" class="position-relative" style="z-index: 2;" onsubmit="return confirm('Delete this loan and its schedule? This cannot be undone.');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-link text-danger p-0" title="Delete loan"><i class="bi bi-trash"></i></button>
                                </form>
                            @endif
                        @endcan
                        <i class="bi bi-chevron-right ff-list__chev" aria-hidden="true"></i>
                    </div>
                @endforeach
            </details>
        @endif
    </div>
</div>

<div class="col-lg-4 mb-3">
    <div class="lo-card d-flex flex-column gap-3">
        <h6 class="fw-bold mb-0">Loan status</h6>
        <div class="row g-2">
            <div class="col-4"><div class="lo-stat" style="background:#EEF1FA"><div class="fs-4 fw-bold" style="color:#1F3A68">{{ $counts['active'] }}</div><div class="small text-body-secondary">Active</div></div></div>
            <div class="col-4"><div class="lo-stat" style="background:#FBEDEA"><div class="fs-4 fw-bold" style="color:#D32F2F">{{ $counts['overdue'] }}</div><div class="small text-body-secondary">Overdue</div></div></div>
            <div class="col-4"><div class="lo-stat" style="background:#EEF6F0"><div class="fs-4 fw-bold" style="color:#2E7D32">{{ $counts['completed'] }}</div><div class="small text-body-secondary">Completed</div></div></div>
        </div>
        <div>
            <div class="d-flex justify-content-between align-items-baseline border-top pt-2 mb-1">
                <b class="small">Due in the next 30 days</b>
                <span class="small text-body-secondary">{{ $o['soon']->count() }} {{ \Illuminate\Support\Str::plural('installment', $o['soon']->count()) }} · <b class="text-body">{{ $fmt($o['soon_total']) }}</b></span>
            </div>
            @forelse ($o['soon']->take(4) as $item)
                <div class="lo-row">
                    <span><b>{{ $item['due_date']->format('j M') }}</b> · <a href="{{ route('loans.show', $item['loan']) }}" class="text-body">{{ $item['member'] }}</a>{{ $item['last'] ? ' (last)' : '' }}</span>
                    <b>{{ $fmt($item['amount']) }}</b>
                </div>
            @empty
                <div class="small text-body-secondary">Nothing due in the next 30 days.</div>
            @endforelse
            @if ($o['soon']->count() > 4)
                <div class="small text-body-secondary pt-1">+ {{ $o['soon']->count() - 4 }} more</div>
            @endif
        </div>
        @if ($o['overdue']->isNotEmpty())
            <div class="rounded-2 p-2 px-3 small" style="background:#FBEDEA">
                <b style="color:#A12A1C">Overdue loans</b>
                @foreach ($o['overdue'] as $row)
                    <div class="d-flex justify-content-between gap-2">
                        <a href="{{ route('loans.show', $row['loan']) }}" class="text-body">{{ $row['loan']->member->name }}@if ($row['since']) · since {{ $row['since']->format('j M') }}@endif</a>
                        <span>{{ $fmt($row['outstanding']) }}</span>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>

@endsection

@push("page_scripts")
    @include('partials.notification')
@endpush
