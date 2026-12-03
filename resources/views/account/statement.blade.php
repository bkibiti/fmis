@extends("layouts.master")

@section('page_css')
<style>
    .ms-card { background: #fff; border: 1px solid #E2E5EC; border-radius: 12px; padding: 16px 18px; }
    .ms-label { font-size: .75rem; font-weight: 600; text-transform: uppercase; letter-spacing: .06em; color: var(--bs-secondary-color); }
    .ms-big { font-size: 1.4rem; font-weight: 700; line-height: 1.25; }
    .ms-avatar { width: 64px; height: 64px; border-radius: 50%; background: #0E1430; color: #fff; display: flex; align-items: center; justify-content: center; font-size: 1.35rem; font-weight: 700; flex: none; }
    .ms-pill { font-size: .75rem; font-weight: 700; padding: 3px 10px; border-radius: 999px; display: inline-block; }
    .ms-pill-success { background: #E6F3EA; color: #1D6B3A; }
    .ms-pill-warning { background: #FDF0DC; color: #8A4B00; }
    .ms-pill-danger { background: #FBEDEA; color: #A12A1C; }
    .ms-pill-info { background: #E7F1FA; color: #0B5E94; }
    .ms-pill-secondary { background: #EEF0F4; color: #556072; }
    .ms-note { background: #FBF5EC; border: 1px solid #F1DCC6; border-radius: 10px; padding: 12px 14px; font-size: .875rem; line-height: 1.5; }
    .ms-tiles { display: grid; grid-template-columns: repeat(12, 1fr); gap: 6px; }
    .ms-tile { border-radius: 6px; padding: 8px 0; text-align: center; font-size: .8rem; }
    @media (max-width: 575.98px) { .ms-tiles { grid-template-columns: repeat(6, 1fr); } }
    .ms-row { display: flex; justify-content: space-between; gap: 12px; padding: 8px 0; border-bottom: 1px solid #E6E9F0; font-size: .875rem; }
    .ms-row:last-child { border-bottom: 0; }
    .ms-dark { background: #0E1430; color: #fff; border: 0; }
    .ms-dark .ms-label, .ms-dark .ms-muted { color: #C3C9DE; }
</style>
@endsection

@section('body_class', 'ff-page-statement')

@section('content-title')
    {{ __('My statement') }}
@endsection

@section('content-sub-title')
    <li class="breadcrumb-item"><a href="{{ route('home') }}"><i class="bi bi-house"></i></a></li>
    <li class="breadcrumb-item active">{{ __('My statement') }}</li>
@endsection

@section("content")
@php
    $tzs = fn ($v) => formatAmount($v);
    $loan = $summary['loan'];
    $initials = collect(preg_split('/\s+/', trim($member->name)))->filter()->map(fn ($w) => mb_substr($w, 0, 1))->take(2)->implode('');
@endphp

{{-- Simple statement for members, the same on phone and desktop --}}
@php
    $owingTotal = collect($owing)->sum('amount');
    $yearPayments = $payments->filter(fn ($p) => $p->paid_on->year === (int) $year);
    $tileFor = function (array $row) {
        $status = $row['status'];

        return match (true) {
            str_starts_with($status, 'Paid on time') => ['ok', __('Paid on time')],
            str_starts_with($status, 'Paid late') => ['late', __('Paid late')],
            str_starts_with($status, 'Partly paid') => ['part', __('Part paid')],
            str_starts_with($status, 'Unpaid') => ['part', __('Unpaid')],
            str_starts_with($status, 'Current month') => ['now', __('This month')],
            str_starts_with($status, 'Not yet due') => ['none', __('Not yet due')],
            default => ['none', '—'],
        };
    };
@endphp
<div class="col-12 ff-home ff-statement">
    <div class="ff-statement__head">
        <h1>{{ __('My statement') }}</h1>
        <form method="GET">
            <label for="ff-statement-year" class="visually-hidden">{{ __('Year') }}</label>
            <select id="ff-statement-year" name="year" class="form-select ff-year" onchange="this.form.submit()">
                @foreach ($years as $y)
                    <option value="{{ $y }}" @selected((int) $y === (int) $year)>{{ $y }}</option>
                @endforeach
            </select>
        </form>
    </div>

    <div class="ff-tiles">
        <div class="ff-tile">
            <div class="ff-tile__label">{{ __('Paid in :year', ['year' => $year]) }}</div>
            <div class="ff-tile__value ff-text-ok">{{ formatAmount($yearPayments->sum('amount')) }}</div>
        </div>
        <div class="ff-tile">
            <div class="ff-tile__label">{{ __('Still to pay') }}</div>
            <div class="ff-tile__value {{ $owingTotal > 0.5 ? 'ff-text-late' : '' }}">{{ formatAmount($owingTotal) }}</div>
        </div>
    </div>

    <section class="ff-card">
        <div class="ff-card__head"><h2>{{ __(':year at a glance', ['year' => $year]) }}</h2></div>
        <p class="ff-card__intro">{{ __('Monthly fee paid each month') }}</p>
        <div class="ff-months">
            @foreach ($statement['months'] as $index => $row)
                @php [$kind, $label] = $tileFor($row); @endphp
                <div class="ff-month ff-month--{{ $kind }}">
                    <span class="ff-month__name">{{ \Carbon\CarbonImmutable::create((int) $year, $index + 1, 1)->translatedFormat('M') }}</span>
                    @if ($row['expected'] > 0)
                        <span class="ff-month__amount">{{ formatAmount($row['paid']) }}@if ($row['balance'] > 0.5)<small> / {{ formatAmount($row['expected']) }}</small>@endif</span>
                    @else
                        <span class="ff-month__amount">—</span>
                    @endif
                    <span class="ff-month__status">{{ $label }}</span>
                </div>
            @endforeach
        </div>
    </section>

    <section class="ff-card">
        <div class="ff-card__head"><h2>{{ __('Still to pay') }}</h2></div>
        @forelse ($owing as $item)
            <div class="ff-row ff-row--plain">
                <div class="ff-row__main">
                    <div class="ff-row__title">{{ __($item['label'], $item['label_args']) }}</div>
                    <div class="ff-row__sub {{ $item['overdue'] ? 'ff-text-late fw-semibold' : '' }}">
                        {{ $item['overdue'] ? __('Overdue') : __('Due :date', ['date' => $item['when']->translatedFormat('j M')]) }}
                    </div>
                </div>
                <b>{{ formatAmount($item['amount']) }}</b>
            </div>
        @empty
            <p class="ff-empty"><i class="bi bi-check-circle" aria-hidden="true"></i> {{ __('Nothing to pay right now. Thank you!') }}</p>
        @endforelse
        @if ($owingTotal > 0.5)
            <div class="ff-total"><span>{{ __('Total') }}</span><span>TZS {{ formatAmount($owingTotal) }}</span></div>
        @endif
    </section>

    <section class="ff-card">
        <div class="ff-card__head"><h2>{{ __('My payments') }}</h2></div>
        @forelse ($yearPayments as $payment)
            <div class="ff-row ff-row--plain">
                <div class="ff-row__main">
                    <div class="ff-row__title">{{ __($payment->paymentType?->name ?? 'Payment') }}</div>
                    <div class="ff-row__sub">{{ $payment->paid_on->translatedFormat('j M Y') }}@if ($payment->paymentMethod) · {{ $payment->paymentMethod->name }}@endif</div>
                </div>
                <b class="ff-text-ok">+{{ formatAmount($payment->amount) }}</b>
            </div>
        @empty
            <p class="ff-empty">{{ __('No payments in :year.', ['year' => $year]) }}</p>
        @endforelse
    </section>
</div>

@endsection

@push("page_scripts")
    @include('partials.notification')
@endpush
