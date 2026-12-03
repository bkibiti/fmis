@extends('layouts.master')

@section('content-title')
    {{ __('Shares') }}
@endsection

@section('content-sub-title')
    <li class="breadcrumb-item"><a href="{{ route('home') }}"><i class="bi bi-house"></i></a></li>
    <li class="breadcrumb-item active">{{ __('Shares') }}</li>
@endsection

@section('body_class', 'ff-page-shares')

@php
    $s = $summary;
    $pct = fn ($v) => rtrim(rtrim(number_format($v, 2), '0'), '.');
    $holders = $s['members']->count();
    $maxPercent = max(1, $s['members']->max('percent') ?? 1);
@endphp

@section('content')
<div class="col-12 sh">
    {{-- Header --}}
    <header class="sh-head">
        <div>
            <h1>{{ __('Shares') }}</h1>
            <p class="sd-muted">{{ __('1 share = TZS :price', ['price' => formatAmount($s['price'])]) }}<span class="d-none d-md-inline"> · {{ __('Loan profit is shared by shares and the months they are held') }}</span></p>
        </div>
        <div class="sh-head__actions">
            <form method="GET">
                <label for="shares-year" class="visually-hidden">{{ __('Year') }}</label>
                <select id="shares-year" name="year" class="form-select sd-year" onchange="this.form.submit()">
                    @foreach ($years as $y)
                        <option value="{{ $y }}" @selected($y === $year)>{{ $y }}</option>
                    @endforeach
                </select>
            </form>
            @can('Record Payments')
                <a href="{{ route('contributions.payments.create', ['type' => 'shares']) }}" class="sd-btn sd-btn--primary d-none d-md-inline-flex"><i class="bi bi-plus-lg" aria-hidden="true"></i> {{ __('Buy shares') }}</a>
            @endcan
            @can('View Settings')
                <a href="{{ route('configurations.index') }}" class="sd-btn d-none d-md-inline-flex"><i class="bi bi-gear" aria-hidden="true"></i> {{ __('Settings') }}</a>
            @endcan
        </div>
    </header>

    {{-- Key figures --}}
    <div class="sh-top">
        <section class="sd-card sd-card--navy sh-hero">
            <p class="sd-label">{{ __('Total shares') }}</p>
            <p class="sh-hero__big">TZS {{ formatAmount($s['value']) }}</p>
            <p class="sh-hero__sub">{{ __('Number of shares: :count', ['count' => number_format($s['shares'])]) }}</p>
            <div class="sh-hero__tiles">
                <div><span>{{ __('Members with shares') }}</span><b>{{ number_format($holders) }}</b></div>
                <div><span>{{ __('Bought in :year', ['year' => $year]) }}</span><b>{{ number_format($s['bought_in_year']) }}</b></div>
                <div><span>{{ __('Average per member') }}</span><b>{{ $holders > 0 ? number_format($s['shares'] / $holders) : 0 }}</b></div>
            </div>
        </section>

        <section class="sd-card">
            <p class="sd-label">{{ $s['is_final'] ? __('Loan profit :year', ['year' => $year]) : __('Loan profit · :year', ['year' => $year]) }}</p>
            <p class="sd-big ff-text-ok">TZS {{ formatAmount($s['profit']) }}</p>
            <div class="sh-split" aria-hidden="true">
                <div style="flex: {{ max(0.01, $s['percent']) }}; background: var(--ff-orange)"></div>
                <div style="flex: {{ max(0.01, 100 - $s['percent']) }}; background: var(--ff-navy)"></div>
            </div>
            <div class="sh-split__legend">
                <span><i style="background: var(--ff-orange)"></i>{{ __('Members (:percent%)', ['percent' => $pct($s['percent'])]) }}<b>{{ formatAmount($s['pool']) }}</b></span>
                <span class="text-end"><i style="background: var(--ff-navy)"></i>{{ __('Group (:percent%)', ['percent' => $pct(100 - $s['percent'])]) }}<b>{{ formatAmount($s['kept']) }}</b></span>
            </div>
        </section>

        <section class="sd-card">
            <p class="sd-label">{{ __('Profit per share') }}</p>
            <p class="sd-big">TZS {{ formatAmount($s['per_share_full_year']) }}</p>
            <p class="sd-muted">{{ __('for a share held all year') }}</p>
            @unless ($s['is_final'])
                <div class="sh-note">{{ __('Estimate until 31 December') }}</div>
            @endunless
        </section>
    </div>

    @can('Record Payments')
        <a href="{{ route('contributions.payments.create', ['type' => 'shares']) }}" class="ff-btn ff-btn--accent w-100 d-md-none sh-buy"><i class="bi bi-plus-lg" aria-hidden="true"></i> {{ __('Buy shares') }}</a>
    @endcan

    {{-- Members' shares + recent purchases --}}
    <div class="sh-main">
        <section class="sd-card">
            <div class="sh-list-head">
                <h2>{{ __('Members\' shares') }}</h2>
                <label class="sh-search">
                    <i class="bi bi-search" aria-hidden="true"></i>
                    <span class="visually-hidden">{{ __('Search member') }}</span>
                    <input type="search" id="share-search" placeholder="{{ __('Search member') }}" autocomplete="off">
                </label>
            </div>

            <div class="sh-row sh-row--head d-none d-md-grid">
                <span>#</span>
                <span>{{ __('Member') }}</span>
                <span>{{ __('Shares') }}</span>
                <span class="text-end">{{ __('Value') }}</span>
                <span class="text-end">{{ __('Est. profit') }}</span>
            </div>

            <div id="share-rows">
                @forelse ($s['members'] as $row)
                    @php $tag = auth()->user()->can('View Members') ? 'a' : 'div'; @endphp
                    <{{ $tag }} @if ($tag === 'a') href="{{ route('members.show', $row['member_id']) }}" @endif class="sh-row" data-search="{{ \Illuminate\Support\Str::lower($row['name']) }}">
                        <span class="sh-row__rank d-none d-md-block">{{ $loop->iteration }}</span>
                        <span class="sh-row__member">
                            <span class="ff-avatar">{{ initials($row['name']) }}</span>
                            <span class="sh-row__name">
                                {{ $row['name'] }}
                                <small class="d-md-none">{{ __('Shares') }} {{ number_format($row['shares']) }} · TZS {{ formatAmount($row['value']) }}</small>
                            </span>
                        </span>
                        <span class="sh-row__bar">
                            <span class="sh-row__bar-top"><b class="d-none d-md-inline">{{ number_format($row['shares']) }}</b><span>{{ number_format($row['percent'], 1) }}%</span></span>
                            <span class="sh-track"><span style="width: {{ round($row['percent'] / $maxPercent * 100, 1) }}%"></span></span>
                        </span>
                        <span class="text-end d-none d-md-block">{{ formatAmount($row['value']) }}</span>
                        <b class="sh-row__profit">{{ formatAmount($row['profit']) }}</b>
                    </{{ $tag }}>
                @empty
                    <p class="ff-empty">{{ __('No shares bought yet. Record a payment with the type "Shares".') }}</p>
                @endforelse
                <p class="ff-empty d-none" id="share-no-match">{{ __('No matching members.') }}</p>
            </div>

            @if ($s['members']->isNotEmpty())
                <div class="sh-row sh-row--total">
                    <span class="d-none d-md-block"></span>
                    <span>{{ __('Total') }}</span>
                    <span class="d-none d-md-block">{{ number_format($s['shares']) }}</span>
                    <span class="text-end d-none d-md-block">{{ formatAmount($s['value']) }}</span>
                    <span class="sh-row__profit">{{ formatAmount($s['members']->sum('profit')) }}</span>
                </div>
            @endif
        </section>

        <section class="sd-card sh-recent">
            <h2>{{ __('Recent purchases') }}</h2>
            @forelse ($s['recent'] as $buy)
                <div class="ff-row">
                    <span class="sh-recent__icon"><i class="bi bi-plus-lg" aria-hidden="true"></i></span>
                    <div class="ff-row__main">
                        <div class="ff-row__title">{{ $buy['name'] }}</div>
                        <div class="ff-row__sub">{{ $buy['paid_on']->translatedFormat('j M Y') }} · {{ __('shares :count', ['count' => number_format($buy['shares'])]) }}</div>
                    </div>
                    <b>{{ formatAmount($buy['amount']) }}</b>
                </div>
            @empty
                <p class="ff-empty">{{ __('No shares bought yet.') }}</p>
            @endforelse
        </section>
    </div>
</div>
@endsection

@push('page_scripts')
    @include('partials.notification')
    <script>
        (function () {
            const input = document.getElementById('share-search');
            if (! input) { return; }
            const rows = Array.from(document.querySelectorAll('#share-rows .sh-row'));
            const none = document.getElementById('share-no-match');
            input.addEventListener('input', function () {
                const term = input.value.trim().toLowerCase();
                let shown = 0;
                rows.forEach(function (row) {
                    const match = row.dataset.search.includes(term);
                    row.classList.toggle('d-none', ! match);
                    if (match) { shown++; }
                });
                none.classList.toggle('d-none', shown > 0 || rows.length === 0);
            });
        })();
    </script>
@endpush
