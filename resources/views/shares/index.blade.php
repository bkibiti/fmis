@extends('layouts.master')

@section('content-title')
    {{ __('Shares') }}
@endsection

@section('content-sub-title')
    <li class="breadcrumb-item"><a href="{{ route('home') }}"><i class="bi bi-house"></i></a></li>
    <li class="breadcrumb-item active">{{ __('Shares') }}</li>
@endsection

@php $s = $summary; @endphp

@section('content')
<div class="col-12 ff-home ff-statement">
    <div class="ff-statement__head">
        <div>
            <div class="ff-row__sub">{{ __('1 share = TZS :price', ['price' => formatAmount($s['price'])]) }}</div>
        </div>
        <form method="GET">
            <label for="shares-year" class="visually-hidden">{{ __('Year') }}</label>
            <select id="shares-year" name="year" class="form-select ff-year" onchange="this.form.submit()">
                @foreach ($years as $y)
                    <option value="{{ $y }}" @selected($y === $year)>{{ $y }}</option>
                @endforeach
            </select>
        </form>
    </div>

    <div class="ff-tiles ff-tiles--4 ff-tiles--5">
        <div class="ff-tile">
            <div class="ff-tile__label">{{ __('Total shares') }}</div>
            <div class="ff-tile__value">{{ number_format($s['shares']) }}</div>
        </div>
        <div class="ff-tile">
            <div class="ff-tile__label">{{ __('Value of shares') }}</div>
            <div class="ff-tile__value">{{ formatAmount($s['value']) }}</div>
        </div>
        <div class="ff-tile">
            <div class="ff-tile__label">{{ $s['is_final'] ? __('Loan profit :year', ['year' => $year]) : __('Loan profit so far') }}</div>
            <div class="ff-tile__value">{{ formatAmount($s['profit']) }}</div>
            <div class="ff-row__sub">{{ __('Group keeps :kept', ['kept' => formatAmount($s['kept'])]) }}</div>
        </div>
        <div class="ff-tile">
            <div class="ff-tile__label">{{ __('For members (:percent%)', ['percent' => rtrim(rtrim(number_format($s['percent'], 2), '0'), '.')]) }}</div>
            <div class="ff-tile__value ff-text-ok">{{ formatAmount($s['pool']) }}</div>
        </div>
        <div class="ff-tile">
            <div class="ff-tile__label">{{ __('Profit per share (held all year)') }}</div>
            <div class="ff-tile__value">{{ formatAmount($s['per_share_full_year']) }}</div>
        </div>
    </div>

    <section class="ff-card">
        <div class="ff-card__head">
            <h2>{{ __('Members\' shares') }}</h2>
            <span>{{ trans_choice(':count member|:count members', $s['members']->count()) }}</span>
        </div>
        <div class="ff-share-row ff-share-row--head d-none d-md-grid">
            <span>{{ __('Member') }}</span>
            <span>{{ __('Shares') }}</span>
            <span>{{ __('Value') }}</span>
            <span>{{ __('Share-months') }}</span>
            <span>{{ __('Est. profit') }}</span>
        </div>
        @forelse ($s['members'] as $row)
            <div class="ff-share-row">
                <span class="ff-share-row__name">
                    @can('View Members')<a href="{{ route('members.show', $row['member_id']) }}">{{ $row['name'] }}</a>@else{{ $row['name'] }}@endcan
                    <small class="d-md-none">{{ number_format($row['shares']) }} {{ __('shares') }} · {{ formatAmount($row['value']) }}</small>
                </span>
                <span class="d-none d-md-block">{{ number_format($row['shares']) }}</span>
                <span class="d-none d-md-block">{{ formatAmount($row['value']) }}</span>
                <span class="d-none d-md-block">{{ number_format($row['share_months']) }} <small>({{ number_format($row['percent'], 1) }}%)</small></span>
                <b class="ff-text-ok">{{ formatAmount($row['profit']) }}</b>
            </div>
        @empty
            <p class="ff-empty">{{ __('No shares bought yet. Record a payment with the type "Shares".') }}</p>
        @endforelse
        @if ($s['members']->isNotEmpty())
            <div class="ff-total"><span>{{ __('Total') }}</span><span>{{ formatAmount($s['members']->sum('profit')) }}</span></div>
        @endif
    </section>
</div>
@endsection

@push('page_scripts')
    @include('partials.notification')
@endpush
