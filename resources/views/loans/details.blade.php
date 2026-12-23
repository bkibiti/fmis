@extends("layouts.master")

@section('content-title')
    {{ __('Loan details') }}
@endsection

@section('content-sub-title')
    <li class="breadcrumb-item"><a href="{{ route('home') }}"><i class="bi bi-house"></i></a></li>
    <li class="breadcrumb-item"><a href="{{ route('loans.index') }}">{{ __('Loans') }}</a></li>
    <li class="breadcrumb-item active">{{ __('Details') }}</li>
@endsection

@section('page_css')
<style>
    .lr-card { background: #fff; border: 1px solid #E2E5EC; border-radius: 12px; padding: 14px 16px; height: 100%; }
    .lr-label { font-size: .72rem; font-weight: 600; text-transform: uppercase; letter-spacing: .06em; color: var(--bs-secondary-color); }
    .lr-big { font-size: 1.2rem; font-weight: 700; line-height: 1.25; margin-top: 4px; }
    .lr-note { font-size: .75rem; color: var(--bs-secondary-color); }
    .lr-pills { display: flex; gap: 6px; overflow-x: auto; scrollbar-width: none; }
    .lr-pills a { flex: none; padding: 6px 12px; border-radius: 999px; border: 1px solid #E2E5EC; background: #fff; color: var(--ff-ink); font-size: .85rem; font-weight: 600; text-decoration: none; }
    .lr-pills a.active { background: var(--ff-navy); border-color: var(--ff-navy); color: #fff; }
    .lr-pills a span { opacity: .7; font-weight: 500; margin-left: 4px; }
    .lr-chip--active { background: #E8ECF6; color: var(--ff-navy); }
    .lr-table { font-size: .85rem; margin-bottom: 0; }
    .lr-table th { font-size: .72rem; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; color: var(--bs-secondary-color); white-space: nowrap; background: #F7F8FB; }
    .lr-table td { vertical-align: middle; white-space: nowrap; }
    .lr-table tfoot td { font-weight: 700; background: #F7F8FB; }
    .lr-table tbody tr { cursor: pointer; }
    .lr-sub { display: block; font-size: .75rem; color: var(--bs-secondary-color); }
    .lr-figures { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px 12px; margin-top: 12px; padding-top: 10px; border-top: 1px solid var(--ff-line); }
    .lr-figures span { display: block; font-size: .72rem; color: var(--ff-muted); }
    .lr-figures b { font-size: .9rem; }
</style>
@endsection

@php
    $chip = fn ($status) => match ($status) {
        'overdue' => 'ff-chip--late',
        'completed' => 'ff-chip--ok',
        default => 'lr-chip--active',
    };
    $filterUrl = fn (array $change) => route('loans.details', array_filter([
        'status' => $status,
        'year' => $year,
        ...$change,
    ], fn ($value) => $value !== null && $value !== 'all'));
@endphp

@section("content")
{{-- Filters --}}
<div class="col-12 d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <nav class="lr-pills" aria-label="{{ __('Loan status') }}">
        <a href="{{ $filterUrl(['status' => 'all']) }}" class="{{ $status === 'all' ? 'active' : '' }}">{{ __('All') }}<span>{{ $counts['all'] }}</span></a>
        @foreach ($tabs as $key => $label)
            <a href="{{ $filterUrl(['status' => $key]) }}" class="{{ $status === $key ? 'active' : '' }}">{{ __($label) }}<span>{{ $counts[$key] }}</span></a>
        @endforeach
    </nav>
    <div class="d-flex align-items-center gap-2 flex-grow-1 flex-md-grow-0">
        <input type="search" id="lr-search" class="form-control form-control-sm" placeholder="{{ __('Search member') }}" autocomplete="off" aria-label="{{ __('Search member') }}">
        <form method="GET">
            @if ($status !== 'all')<input type="hidden" name="status" value="{{ $status }}">@endif
            <select name="year" class="form-select form-select-sm" style="width: auto" onchange="this.form.submit()" aria-label="{{ __('Released in') }}">
                <option value="all" @selected($year === null)>{{ __('All years') }}</option>
                @foreach ($years as $y)
                    <option value="{{ $y }}" @selected($year === $y)>{{ $y }}</option>
                @endforeach
            </select>
        </form>
    </div>
</div>

{{-- Totals for the loans shown --}}
<div class="col-12 mb-3">
    <div class="row g-2 g-md-3">
        <div class="col-6 col-xl">
            <div class="lr-card">
                <div class="lr-label">{{ __('Released') }}</div>
                <div class="lr-big">{{ formatAmount($totals['amount']) }}</div>
                <div class="lr-note">{{ trans_choice(':count loan|:count loans', $rows->count()) }}</div>
            </div>
        </div>
        <div class="col-6 col-xl">
            <div class="lr-card">
                <div class="lr-label">{{ __('Interest paid') }}</div>
                <div class="lr-big ff-text-ok">{{ formatAmount($totals['interest_paid']) }}</div>
                <div class="lr-note">{{ __('of :amount charged', ['amount' => formatAmount($totals['interest'])]) }}</div>
            </div>
        </div>
        <div class="col-6 col-xl">
            <div class="lr-card">
                <div class="lr-label">{{ __('Penalties') }}</div>
                <div class="lr-big">{{ formatAmount($totals['penalties']) }}</div>
                <div class="lr-note">{{ __('paid :paid · unpaid :unpaid', ['paid' => formatAmount($totals['penalties_paid']), 'unpaid' => formatAmount($totals['penalties_unpaid'])]) }}</div>
            </div>
        </div>
        <div class="col-6 col-xl">
            <div class="lr-card">
                <div class="lr-label">{{ __('Total paid') }}</div>
                <div class="lr-big">{{ formatAmount($totals['paid']) }}</div>
                <div class="lr-note">{{ __('principal back :amount', ['amount' => formatAmount($totals['principal_paid'])]) }}</div>
            </div>
        </div>
        <div class="col-12 col-xl">
            <div class="lr-card" style="border-left: 5px solid #C4512B">
                <div class="lr-label">{{ __('Still owed') }}</div>
                <div class="lr-big">{{ formatAmount($totals['outstanding']) }}</div>
                <div class="lr-note">{{ __('installments and unpaid penalties') }}</div>
            </div>
        </div>
    </div>
</div>

{{-- Desktop: one table row per loan --}}
<div class="col-12 mb-3 d-none d-lg-block">
    <div class="lr-card p-0 overflow-hidden">
        <div class="table-responsive">
            <table class="table table-hover lr-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>{{ __('Member') }}</th>
                        <th>{{ __('Released') }}</th>
                        <th>{{ __('Due date') }}</th>
                        <th class="text-end">{{ __('Amount') }}</th>
                        <th class="text-end">{{ __('Interest paid') }}</th>
                        <th class="text-end">{{ __('Penalties') }}</th>
                        <th class="text-end">{{ __('Total paid') }}</th>
                        <th class="text-end">{{ __('Still owed') }}</th>
                        <th>{{ __('Status') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        @php $loan = $row['loan']; @endphp
                        <tr class="lr-item" data-search="{{ \Illuminate\Support\Str::lower($loan->member->name) }}" onclick="window.location='{{ route('loans.show', $loan) }}'">
                            <td class="text-body-secondary">{{ $loan->id }}</td>
                            <td>
                                <a href="{{ route('loans.show', $loan) }}" class="fw-semibold text-reset text-decoration-none">{{ $loan->member->name }}</a>
                                <span class="lr-sub">{{ $loan->loanType->name }}</span>
                            </td>
                            <td>{{ $loan->disbursed_on?->format('j M Y') ?? '—' }}</td>
                            <td>
                                {{ $row['due_date']?->format('j M Y') ?? '—' }}
                                @if ($row['late_since'])
                                    <span class="lr-sub ff-text-late">{{ trans_choice(':count day late|:count days late', $row['days_late']) }}</span>
                                @endif
                            </td>
                            <td class="text-end">{{ formatAmount($row['amount']) }}</td>
                            <td class="text-end">
                                {{ formatAmount($row['interest_paid']) }}
                                <span class="lr-sub">{{ __('of :amount', ['amount' => formatAmount($row['interest'])]) }}</span>
                            </td>
                            <td class="text-end">
                                @if ($row['penalties'] > 0)
                                    {{ formatAmount($row['penalties']) }}
                                    <span class="lr-sub">{{ trans_choice(':count day|:count days', $row['penalty_days']) }} · {{ $row['penalties_unpaid'] > 0 ? __('unpaid :amount', ['amount' => formatAmount($row['penalties_unpaid'])]) : __('paid') }}</span>
                                @else
                                    <span class="text-body-secondary">—</span>
                                @endif
                            </td>
                            <td class="text-end">
                                {{ formatAmount($row['paid']) }}
                                <span class="lr-sub">{{ $row['repaid_percent'] }}%</span>
                            </td>
                            <td class="text-end fw-semibold {{ $row['status'] === 'overdue' ? 'ff-text-late' : '' }}">{{ $row['outstanding'] > 0 ? formatAmount($row['outstanding']) : '—' }}</td>
                            <td><span class="ff-chip {{ $chip($row['status']) }}">{{ __($tabs[$row['status']]) }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="text-center text-body-secondary py-4">{{ __('No loans found.') }}</td></tr>
                    @endforelse
                    <tr class="lr-no-match d-none"><td colspan="10" class="text-center text-body-secondary py-4">{{ __('No matching members.') }}</td></tr>
                </tbody>
                @if ($rows->isNotEmpty())
                    <tfoot>
                        <tr>
                            <td colspan="4">{{ __('Total') }}</td>
                            <td class="text-end">{{ formatAmount($totals['amount']) }}</td>
                            <td class="text-end">{{ formatAmount($totals['interest_paid']) }}</td>
                            <td class="text-end">{{ formatAmount($totals['penalties']) }}</td>
                            <td class="text-end">{{ formatAmount($totals['paid']) }}</td>
                            <td class="text-end">{{ formatAmount($totals['outstanding']) }}</td>
                            <td></td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </div>
</div>

{{-- Phone: one card per loan --}}
<div class="col-12 mb-3 d-lg-none">
    <div class="ff-loan-list">
        @forelse ($rows as $row)
            @php $loan = $row['loan']; @endphp
            <a href="{{ route('loans.show', $loan) }}" class="ff-loan lr-item" data-search="{{ \Illuminate\Support\Str::lower($loan->member->name) }}">
                <div class="ff-loan__top">
                    <span class="ff-avatar">{{ initials($loan->member->name) }}</span>
                    <div class="ff-row__main">
                        <div class="ff-row__title">{{ $loan->member->name }}</div>
                        <div class="ff-row__sub">#{{ $loan->id }} · {{ formatAmount($row['amount']) }}@if ($loan->disbursed_on) · {{ $loan->disbursed_on->format('j M Y') }}@endif</div>
                    </div>
                    <span class="ff-chip {{ $chip($row['status']) }}">{{ __($tabs[$row['status']]) }}</span>
                </div>
                <div class="ff-progress ff-progress--navy"><div style="width: {{ $row['repaid_percent'] }}%"></div></div>
                <div class="lr-figures">
                    <div><span>{{ __('Interest paid') }}</span><b>{{ formatAmount($row['interest_paid']) }}</b> <small class="text-body-secondary">/ {{ formatAmount($row['interest']) }}</small></div>
                    <div><span>{{ __('Penalties') }}</span><b>{{ $row['penalties'] > 0 ? formatAmount($row['penalties']) : '—' }}</b>@if ($row['penalties_unpaid'] > 0) <small class="ff-text-late">{{ __('unpaid :amount', ['amount' => formatAmount($row['penalties_unpaid'])]) }}</small>@endif</div>
                    <div><span>{{ __('Total paid') }}</span><b>{{ formatAmount($row['paid']) }}</b> <small class="text-body-secondary">{{ $row['repaid_percent'] }}%</small></div>
                    <div><span>{{ __('Still owed') }}</span><b class="{{ $row['status'] === 'overdue' ? 'ff-text-late' : '' }}">{{ $row['outstanding'] > 0 ? formatAmount($row['outstanding']) : '—' }}</b></div>
                    <div style="grid-column: 1 / -1">
                        <span>{{ __('Due date') }}</span>
                        <b>{{ $row['due_date']?->format('j M Y') ?? '—' }}</b>
                        @if ($row['late_since'])
                            <small class="ff-text-late fw-semibold">· {{ trans_choice(':count day late|:count days late', $row['days_late']) }}</small>
                        @endif
                    </div>
                </div>
            </a>
        @empty
            <p class="ff-empty">{{ __('No loans found.') }}</p>
        @endforelse
        <p class="ff-empty lr-no-match d-none">{{ __('No matching members.') }}</p>
    </div>
</div>
@endsection

@push("page_scripts")
    @include('partials.notification')
    <script>
        (function () {
            const input = document.getElementById('lr-search');
            const items = Array.from(document.querySelectorAll('.lr-item'));
            const empty = document.querySelectorAll('.lr-no-match');
            input.addEventListener('input', function () {
                const term = input.value.trim().toLowerCase();
                let shown = 0;
                items.forEach(function (item) {
                    const match = item.dataset.search.includes(term);
                    item.classList.toggle('d-none', ! match);
                    if (match) { shown++; }
                });
                empty.forEach(function (el) { el.classList.toggle('d-none', shown > 0 || items.length === 0); });
            });
        })();
    </script>
@endpush
