{{--
    Staff dashboard (desktop; on phones it opens under "Show full dashboard").
    Uses the dashboard's variables: $m, $p, $c, $l, $e, $status, $shares, $year, $years.
--}}
@php
    $user = auth()->user();
    $isCurrent = (bool) $c['current_label'];
    $monthName = now('Africa/Dar_es_Salaam')->translatedFormat('F');
    $monthCollected = $isCurrent ? $c['current_collected'] : $c['collected'];
    $monthExpected = $isCurrent ? $c['current_expected'] : $c['expected'];
    $monthPercent = $monthExpected > 0 ? (int) min(100, round($monthCollected / $monthExpected * 100)) : 0;
    $fund = max(0, $m['fund']);
    $cashShare = $fund > 0 ? max(0, $m['cash']) / $fund * 100 : 0;
    $pct = fn ($v) => rtrim(rtrim(number_format($v, 2), '0'), '.');

    $actions = collect([
        [fn () => route('contributions.payments.create'), 'bi-plus-lg', __('Record payment'), ['Record Payments'], true, __("Record\npayment")],
        [fn () => route('loans.create'), 'bi-cash-coin', __('New loan'), ['Manage Loans'], false, __("New\nloan")],
        [fn () => route('expense.create'), 'bi-receipt', __('Add expense'), ['Add Expenses'], false, __("Add\nexpense")],
    ])->filter(fn ($a) => $user->canAny($a[3]));


    // Needs attention: overdue loans first, then the members who owe the most.
    $attention = collect();
    foreach ($l['overdue']->take(3) as $overdueLoan) {
        $attention->push([
            'name' => $overdueLoan['member'],
            'detail' => $overdueLoan['since']
                ? __('Loan overdue since :date', ['date' => $overdueLoan['since']->translatedFormat('j M')])
                : __('Loan overdue'),
            'amount' => $overdueLoan['outstanding'],
            'url' => $user->can('View Loans') ? route('loans.show', $overdueLoan['id']) : null,
            'kind' => 'late',
        ]);
    }
    foreach (($c['arrears_members'] ?? collect())->take(6 - $attention->count()) as $row) {
        $attention->push([
            'name' => $row['member'],
            'detail' => $row['fees'] > 0.5 ? __('Monthly fees in arrears') : __('Penalty or fine unpaid'),
            'amount' => $row['owed'],
            'url' => $user->can('View Members') ? route('members.show', $row['id']) : null,
            'kind' => 'due',
        ]);
    }

    $countKinds = ['Active' => ['info', __(':count active')], 'Overdue' => ['late', __(':count overdue')], 'Completed' => ['ok', __(':count repaid')]];
@endphp

<div class="col-12 sd">
    {{-- Header --}}
    <header class="sd-head">
        <div>
            <p class="sd-muted">{{ __('Hello, :name', ['name' => \Illuminate\Support\Str::of($user->name)->explode(' ')->first()]) }} · {{ now('Africa/Dar_es_Salaam')->translatedFormat('l, j M Y') }}</p>
            <h1>{{ __('Group status') }}</h1>
        </div>
        <div class="sd-head__actions">
            <form method="GET" class="d-flex align-items-center gap-2">
                <label for="dashboard-year" class="visually-hidden">{{ __('Year') }}</label>
                <select id="dashboard-year" name="year" class="form-select sd-year" onchange="this.form.submit()">
                    @foreach ($years as $y)
                        <option value="{{ $y }}" @selected($y === $year)>{{ $y }}</option>
                    @endforeach
                </select>
            </form>
            {{-- Desktop: buttons --}}
            @foreach ($actions as [$url, $icon, $label, $perms, $primary])
                <a href="{{ $url() }}" class="sd-btn d-none d-lg-inline-flex {{ $primary ? 'sd-btn--primary' : '' }}"><i class="bi {{ $icon }}" aria-hidden="true"></i> {{ $label }}</a>
            @endforeach
        </div>
    </header>

    {{-- Phones: app-style icon tiles --}}
    @if ($actions->isNotEmpty())
        <nav class="ff-actions sd-tiles d-lg-none" aria-label="{{ __('Quick actions') }}" style="grid-template-columns: repeat({{ $actions->count() }}, minmax(0, 1fr))">
            @foreach ($actions as [$url, $icon, $label, $perms, $primary, $tileLabel])
                <a href="{{ $url() }}" class="ff-action">
                    <span class="ff-action__icon {{ $primary ? 'is-primary' : '' }}"><i class="bi {{ $icon }}" aria-hidden="true"></i></span>
                    <span class="ff-action__label">{{ $tileLabel }}</span>
                </a>
            @endforeach
        </nav>
    @endif

    {{-- Key figures --}}
    <div class="sd-kpis">
        <section class="sd-card sd-card--navy">
            <p class="sd-label">{{ __('Group fund') }}</p>
            <p class="sd-big">TZS {{ formatAmount($m['fund']) }}</p>
            <div class="sd-split" aria-hidden="true">
                <div style="width: {{ round($cashShare, 1) }}%; background: #5BC08A"></div>
                <div style="width: {{ round(100 - $cashShare, 1) }}%; background: var(--ff-orange)"></div>
            </div>
            <div class="sd-split__legend">
                <span>M-Koba <b>{{ formatAmount(max(0, $m['cash'])) }}</b></span>
                <span>{{ __('On loan') }} <b>{{ formatAmount($m['outside']) }}</b></span>
            </div>
        </section>

        <section class="sd-card">
            <p class="sd-label">{{ __(':period contributions', ['period' => $isCurrent ? $monthName : $year]) }}</p>
            <p class="sd-big">{{ formatAmount($monthCollected) }}</p>
            <p class="sd-muted">{{ __('of :amount expected', ['amount' => formatAmount($monthExpected)]) }}</p>
            <div class="ff-progress"><div style="width: {{ $monthPercent }}%"></div></div>
            <p class="sd-muted mt-2">
                {!! __(':paid of :total up to date · :owing owe', [
                    'paid' => '<b class="text-body">'.$c['up_to_date'].'</b>',
                    'total' => '<b class="text-body">'.$c['members'].'</b>',
                    'owing' => '<b class="ff-text-late">'.$c['in_arrears'].'</b>',
                ]) !!}
            </p>
        </section>

        <section class="sd-card">
            <p class="sd-label">{{ __('Loans outstanding') }}</p>
            <p class="sd-big">{{ formatAmount($l['outstanding']) }}</p>
            <div class="sd-chips">
                @foreach ($l['counts'] as $label => $count)
                    @php [$kind, $text] = $countKinds[$label] ?? ['info', $label.' :count']; @endphp
                    <span class="ff-chip ff-chip--{{ $kind === 'info' ? 'muted' : $kind }}">{{ str_replace(':count', $count, $text) }}</span>
                @endforeach
            </div>
            <p class="sd-muted mt-2">{!! __('Next 30 days: :count repayments · :amount', ['count' => '<b class="text-body">'.$l['soon_count'].'</b>', 'amount' => '<b class="text-body">'.formatAmount($l['soon_total']).'</b>']) !!}</p>
        </section>

        <section class="sd-card">
            <p class="sd-label">{{ __('Members\' shares') }}</p>
            <p class="sd-big">{{ number_format($shares['shares']) }} <small>{{ __('shares') }}</small></p>
            <p class="sd-muted">{{ __('Value TZS :value', ['value' => formatAmount($shares['value'])]) }}</p>
            <div class="sd-goodbox">{{ __('Profit per share (held all year)') }} ≈ <b>TZS {{ formatAmount($shares['per_share_full_year']) }}</b></div>
        </section>
    </div>

    {{-- Main area: follow-ups and the year's money (wide), profit and expenses (narrow) --}}
    <div class="sd-main">
        <div class="sd-col">
        <section class="sd-card">
            <div class="sd-card__head">
                <h2>{{ __('Needs attention') }}</h2>
                @can('View Members')<a href="{{ route('members.index') }}">{{ __('See all') }} →</a>@endcan
            </div>
            @forelse ($attention as $row)
                @php $tag = $row['url'] ? 'a' : 'div'; @endphp
                <{{ $tag }} @if ($row['url']) href="{{ $row['url'] }}" @endif class="ff-row">
                    <span class="ff-avatar">{{ initials($row['name']) }}</span>
                    <div class="ff-row__main">
                        <div class="ff-row__title">{{ $row['name'] }}</div>
                        <div class="ff-row__sub">{{ $row['detail'] }}</div>
                    </div>
                    <span class="ff-chip ff-chip--{{ $row['kind'] }}">{{ formatAmount($row['amount']) }}</span>
                </{{ $tag }}>
            @empty
                <p class="ff-empty"><i class="bi bi-check-circle" aria-hidden="true"></i> {{ __('Everyone is up to date.') }}</p>
            @endforelse
        </section>


        @php $ym = $status['year_money']; @endphp
        <section class="sd-card">
            <div class="sd-card__head"><h2>{{ __('Money in and out · :year', ['year' => $year]) }}</h2></div>
            <div class="sd-line"><span>{{ __('Monthly fees') }}</span><b>+ {{ formatAmount($ym['fees']) }}</b></div>
            @if ($ym['shares'] > 0)
                <div class="sd-line"><span>{{ __('Shares') }}</span><b>+ {{ formatAmount($ym['shares']) }}</b></div>
            @endif
            <div class="sd-line"><span>{{ __('Fines and penalties') }}</span><b>+ {{ formatAmount($ym['fines']) }}</b></div>
            @foreach ($ym['other_payments'] as $payment)
                <div class="sd-line"><span>{{ __($payment['name']) }}</span><b>+ {{ formatAmount($payment['total']) }}</b></div>
            @endforeach
            <div class="sd-line"><span>{{ __('Loan interest and penalties') }}</span><b>+ {{ formatAmount($ym['loan_profit']) }}</b></div>
            @if ($ym['other_income'] > 0)
                <div class="sd-line"><span>{{ __('Other income') }}</span><b>+ {{ formatAmount($ym['other_income']) }}</b></div>
            @endif
            <div class="sd-line"><span>{{ __('Expenses') }}</span><b class="ff-text-late">− {{ formatAmount($ym['expenses']) }}</b></div>
            <div class="sd-line sd-line--total"><span>{{ __('Net for :year', ['year' => $year]) }}</span><b>{{ formatAmount($ym['net']) }}</b></div>
        </section>
        </div>
        <div class="sd-col">
        <section class="sd-card">
            <div class="sd-card__head">
                <h2>{{ __('Loan profit · :year', ['year' => $shares['year']]) }}</h2>
                @can('View Contributions')<a href="{{ route('shares.index') }}">{{ __('Shares') }} →</a>@endcan
            </div>
            <p class="sd-big ff-text-ok">{{ formatAmount($shares['profit']) }}</p>
            <p class="sd-muted mb-2">{{ __('Interest and penalties paid') }}</p>
            <div class="sd-line"><span>{{ __('For members (:percent%)', ['percent' => $pct($shares['percent'])]) }}</span><b>{{ formatAmount($shares['pool']) }}</b></div>
            <div class="sd-line"><span>{{ __('Stays with the group (:percent%)', ['percent' => $pct(100 - $shares['percent'])]) }}</span><b>{{ formatAmount($shares['kept']) }}</b></div>
            <div class="sd-line"><span>{{ __('Interest still expected') }}</span><b>{{ formatAmount($p['interest_due']) }}</b></div>
        </section>

        <section class="sd-card">
            <div class="sd-card__head">
                <h2>{{ __('Expenses · :year', ['year' => $year]) }}</h2>
                @canany(['View Expense Management', 'View Expenses', 'Edit Expenses'])<a href="{{ route('expense.index') }}">{{ __('See all') }} →</a>@endcanany
            </div>
            <p class="sd-big">{{ formatAmount($e['total']) }}</p>
            @forelse ($e['categories']->take(4) as $cat)
                <div class="sd-bar">
                    <div class="sd-bar__top"><span>{{ $cat['name'] }}</span><b>{{ formatAmount($cat['total']) }}</b></div>
                    <div class="sd-bar__track"><div style="width: {{ $cat['percent'] }}%"></div></div>
                </div>
            @empty
                <p class="ff-empty">{{ __('No expenses recorded in :year.', ['year' => $year]) }}</p>
            @endforelse
        </section>
        </div>
    </div>
</div>
