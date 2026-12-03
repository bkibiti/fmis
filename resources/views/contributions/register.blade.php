@extends("layouts.master")

@section('content-title')
    {{ __('Contributions Register') }}
@endsection

@section('content-sub-title')
    <li class="breadcrumb-item"><a href="{{ route('home') }}"><i class="bi bi-house"></i></a></li>
    <li class="breadcrumb-item active">{{ __('Contributions Register') }}</li>
@endsection

@section('body_class', 'ff-page-register')

@php
    // Short amount for a month tile: 50000 -> 50k, 2500 -> 2.5k
    $short = fn ($n) => $n >= 1000 ? rtrim(rtrim(number_format($n / 1000, 1), '0'), '.').'k' : (string) (int) $n;

    // One month tile: CSS modifier, label inside the tile and a hover text
    $tile = function (array $c) use ($short) {
        $s = $c['status'];
        $penalty = $c['penalty_total'] > 0 ? ' · '.__('Penalties').': TZS '.formatAmount($c['penalty_total']) : '';
        $info = __('Paid').': TZS '.formatAmount($c['paid']).' · '.__('Balance').': TZS '.formatAmount($c['balance']).$penalty;

        return match (true) {
            str_starts_with($s, 'Paid on time') => ['ok', $short($c['paid']), __('Paid on time').' · '.$info],
            str_starts_with($s, 'Paid late') => ['late', $short($c['paid']), __('Paid late').' · '.$info],
            str_starts_with($s, 'Partly paid') => ['part', $short($c['paid']), __('Part paid').' · '.$info],
            str_starts_with($s, 'Unpaid') => ['unpaid', '0', __('Unpaid').' · '.$info],
            str_starts_with($s, 'Current month') => ['now', $c['paid'] > 0 ? $short($c['paid']) : __('Due'), __('Due this month').' · '.$info],
            default => ['none', '·', __('Not yet due')],
        };
    };

    // Progress: what has come in against what was due up to now (future months left out)
    $dueSoFar = 0; $paidSoFar = 0;
    foreach ($rows as $r) {
        foreach ($r['months'] as $c) {
            if (! str_starts_with($c['status'], 'Not yet due') && $c['status'] !== 'No setting') {
                $dueSoFar += $c['expected'];
                $paidSoFar += min($c['paid'], $c['expected']);
            }
        }
    }
    $pct = $dueSoFar > 0 ? (int) round($paidSoFar / $dueSoFar * 100) : 0;

    $memberCount = $rows->count();
    $owing = $summary['in_arrears'];
    $isThisYear = $year === now()->year;
    $thisMonth = now()->month;
    $paidThisMonth = $rows->filter(fn ($r) => str_starts_with($r['months'][$thisMonth - 1]['status'] ?? '', 'Paid'))->count();

    $initials = fn ($name) => collect(preg_split('/\s+/', trim($name)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
    $state = fn ($r) => $r['arrears'] > 0 ? 'owe' : 'clear';
    $pill = fn ($r) => match (true) {
        $r['arrears'] > 0 => ['owe', __('Owes :amount', ['amount' => formatAmount($r['arrears'])])],
        $r['credit'] > 0 => ['credit', __('Credit :amount', ['amount' => formatAmount($r['credit'])])],
        default => ['clear', __('Up to date')],
    };
@endphp

@section("content")
<div class="col-12 rg">
    {{-- Header --}}
    <header class="sd-head">
        <div>
            <p class="sd-label">{{ __('Contributions') }}</p>
            <h1>{{ __('Register') }} {{ $year }}</h1>
            <p class="sd-muted">{{ __(':count members', ['count' => $memberCount]) }}</p>
        </div>
        <div class="sd-head__actions">
            <nav class="rg-years" aria-label="{{ __('Year') }}">
                @foreach ($years as $y)
                    <a href="{{ route('contributions.register', ['year' => $y]) }}" class="{{ $y === $year ? 'is-on' : '' }}" @if ($y === $year) aria-current="page" @endif>{{ $y }}</a>
                @endforeach
            </nav>
            @can('Record Payments')
                <button type="button" class="sd-btn sd-btn--primary d-none d-lg-inline-flex" data-bs-toggle="modal" data-bs-target="#record-payment">
                    <i class="bi bi-plus-lg" aria-hidden="true"></i> {{ __('Record payment') }}
                </button>
            @endcan
        </div>
    </header>

    {{-- Summary --}}
    <div class="sd-kpis">
        <div class="sd-card sd-card--navy">
            <p class="sd-label">{{ __('Collected :year', ['year' => $year]) }}</p>
            <p class="sd-big">TZS {{ formatAmount($summary['collected']) }}</p>
            <div class="rg-progress" role="img" aria-label="{{ __(':pct% of what is due so far', ['pct' => $pct]) }}"><div style="width: {{ min(100, $pct) }}%"></div></div>
            <p class="rg-note">{{ __(':pct% of TZS :amount due so far', ['pct' => $pct, 'amount' => formatAmount($dueSoFar)]) }}</p>
        </div>
        <div class="sd-card">
            <p class="sd-label">{{ __('Arrears') }}</p>
            <p class="sd-big text-danger">TZS {{ formatAmount($summary['arrears']) }}</p>
            <p class="sd-muted">{{ __('Owed by :count of :total members', ['count' => $owing, 'total' => $memberCount]) }}</p>
        </div>
        <div class="sd-card">
            <p class="sd-label">{{ __('Penalties') }}</p>
            <p class="sd-big">TZS {{ formatAmount($summary['penalties']) }}</p>
            <p class="sd-muted">{{ __('From late and missed months') }}</p>
        </div>
        <div class="sd-card">
            @if ($isThisYear)
                <p class="sd-label">{{ __(now()->format('F')) }}</p>
                <p class="sd-big">{{ __(':count of :total paid', ['count' => $paidThisMonth, 'total' => $memberCount]) }}</p>
                <p class="sd-muted">{{ __('Members who have paid this month') }}</p>
            @else
                <p class="sd-label">{{ __('Up to date') }}</p>
                <p class="sd-big">{{ __(':count of :total', ['count' => $memberCount - $owing, 'total' => $memberCount]) }}</p>
                <p class="sd-muted">{{ __('Members with no arrears') }}</p>
            @endif
        </div>
    </div>

    {{-- Register --}}
    <section class="rg-card">
        <div class="rg-toolbar">
            <div class="rg-toolbar__left">
                <label class="rg-search">
                    <i class="bi bi-search" aria-hidden="true"></i>
                    <input type="search" id="rg-search" placeholder="{{ __('Search name or mobile') }}" aria-label="{{ __('Search members') }}" value="{{ $search }}">
                </label>
                <div class="rg-chips" role="group" aria-label="{{ __('Show') }}">
                    <button type="button" class="rg-chip" data-filter="all">{{ __('All') }} <span>{{ $memberCount }}</span></button>
                    <button type="button" class="rg-chip" data-filter="owe">{{ __('In arrears') }} <span>{{ $owing }}</span></button>
                    <button type="button" class="rg-chip" data-filter="clear">{{ __('Up to date') }} <span>{{ $memberCount - $owing }}</span></button>
                </div>
            </div>
            <div class="rg-legend d-none d-lg-flex">
                <span><i class="rg-key rg-key--ok"></i>{{ __('On time') }}</span>
                <span><i class="rg-key rg-key--late"></i>{{ __('Late') }}</span>
                <span><i class="rg-key rg-key--part"></i>{{ __('Part paid') }}</span>
                <span><i class="rg-key rg-key--unpaid"></i>{{ __('Unpaid') }}</span>
                <span><i class="rg-key rg-key--now"></i>{{ __('Due now') }}</span>
            </div>
        </div>

        {{-- Desktop: heatmap table --}}
        <div class="table-responsive d-none d-lg-block">
            <table id="fixed-header" class="table rg-table mb-0" style="width:100%">
                <thead>
                    <tr>
                        <th>{{ __('Member') }}</th>
                        @foreach (['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'] as $m)
                            <th class="text-center">{{ __($m) }}</th>
                        @endforeach
                        <th class="text-end">{{ __('Paid') }}</th>
                        <th class="text-end">{{ __('Status') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        @php [$pillClass, $pillText] = $pill($row); @endphp
                        <tr data-state="{{ $state($row) }}">
                            <td data-search="{{ $row['member']->name }} {{ $row['member']->phone }}">
                                <a href="{{ route('members.show', $row['member']->id) }}" class="rg-member">
                                    <span class="rg-avatar" aria-hidden="true">{{ $initials($row['member']->name) }}</span>
                                    <span><strong>{{ $row['member']->name }}</strong><small>{{ $row['member']->phone }}</small></span>
                                </a>
                            </td>
                            @foreach ($row['months'] as $cell)
                                @php [$mod, $label, $title] = $tile($cell); @endphp
                                <td class="rg-td"><span class="rg-cell rg-cell--{{ $mod }}" title="{{ $title }}">{{ $label }}</span></td>
                            @endforeach
                            <td class="text-end fw-semibold" data-order="{{ $row['paid_this_year'] }}">{{ formatAmount($row['paid_this_year']) }}</td>
                            <td class="text-end" data-order="{{ $row['arrears'] }}"><span class="rg-pill rg-pill--{{ $pillClass }}">{{ $pillText }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{-- Phone: one card per member --}}
        <div class="rg-list d-lg-none">
            @foreach ($rows as $row)
                @php [$pillClass, $pillText] = $pill($row); @endphp
                <a href="{{ route('members.show', $row['member']->id) }}" class="rg-mcard" data-state="{{ $state($row) }}" data-search="{{ mb_strtolower($row['member']->name.' '.$row['member']->phone) }}">
                    <div class="rg-mcard__top">
                        <span class="rg-avatar" aria-hidden="true">{{ $initials($row['member']->name) }}</span>
                        <span class="rg-mcard__name"><strong>{{ $row['member']->name }}</strong><small>{{ __('Paid') }} TZS {{ formatAmount($row['paid_this_year']) }}</small></span>
                        <span class="rg-pill rg-pill--{{ $pillClass }}">{{ $pillText }}</span>
                    </div>
                    <div class="rg-strip">
                        @foreach ($row['months'] as $cell)
                            @php [$mod, , $title] = $tile($cell); @endphp
                            <span><i class="rg-dot rg-cell--{{ $mod }}" title="{{ $title }}"></i>{{ mb_substr(__($cell['label']), 0, 1) }}</span>
                        @endforeach
                    </div>
                </a>
            @endforeach
            <p class="rg-empty sd-muted" hidden>{{ __('No members match.') }}</p>
        </div>
    </section>

    @can('Record Payments')
        <button type="button" class="rg-fab d-lg-none" data-bs-toggle="modal" data-bs-target="#record-payment">
            <i class="bi bi-plus-lg" aria-hidden="true"></i> {{ __('Record payment') }}
        </button>
    @endcan
</div>

@can('Record Payments')
    @include('contributions.payments._form', ['mode' => 'create', 'members' => $rows->pluck('member')])
@endcan
@endsection

@push("page_scripts")
    @include('partials.notification')
    <script>
        document.title = document.title.concat(" | {{ __('Contributions Register') }}");

        (function () {
            var filter = (window.innerWidth < 992 && {{ $owing }} > 0) ? 'owe' : 'all';
            var chips = document.querySelectorAll('.rg-chip');
            var search = document.getElementById('rg-search');
            var table = null;

            // Desktop table: 25 members a page; our own search box and chips replace the DataTables filter.
            if ($.fn.dataTable && ! $.fn.dataTable.isDataTable('#fixed-header')) {
                $.fn.dataTable.ext.search.push(function (settings, data, index) {
                    if (settings.nTable.id !== 'fixed-header' || filter === 'all') return true;
                    return settings.aoData[index].nTr.getAttribute('data-state') === filter;
                });
                table = $('#fixed-header').DataTable({
                    pageLength: 25,
                    lengthMenu: [10, 25, 50, 100],
                    order: [[0, 'asc']],
                    columnDefs: [{ targets: [1,2,3,4,5,6,7,8,9,10,11,12], orderable: false }],
                    dom: 'rt<"rg-foot"lip>',
                    autoWidth: false,
                });
            }

            function apply() {
                chips.forEach(function (c) { c.classList.toggle('is-on', c.dataset.filter === filter); });
                var q = (search.value || '').trim().toLowerCase();
                if (table) table.search(q).draw();

                var shown = 0;
                document.querySelectorAll('.rg-mcard').forEach(function (card) {
                    var ok = (filter === 'all' || card.dataset.state === filter) && (! q || card.dataset.search.indexOf(q) !== -1);
                    card.hidden = ! ok;
                    if (ok) shown++;
                });
                document.querySelector('.rg-empty').hidden = shown > 0;
            }

            chips.forEach(function (c) { c.addEventListener('click', function () { filter = c.dataset.filter; apply(); }); });
            search.addEventListener('input', apply);
            apply();
        })();
    </script>
@endpush
