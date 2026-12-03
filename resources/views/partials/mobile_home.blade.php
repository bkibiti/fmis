{{--
    Phone home screen (below 992px). Uses the dashboard's variables: $status, $m, $c, $l, $year,
    and $me (set only for a member-only login).
--}}
@php
    $firstName = \Illuminate\Support\Str::of(auth()->user()->name)->explode(' ')->first();
    $monthName = now('Africa/Dar_es_Salaam')->translatedFormat('F');
@endphp

<div class="col-12 ff-home {{ $me ? 'ff-member-dash' : 'd-lg-none' }}">
    @if ($me)
        @php
            $s = $me['summary'];
            $due = $s['due'];
            $loan = $s['loan'];

            // One line per thing owed by month end.
            $parts = [];
            if ($due['arrears'] > 0.5) {
                $parts[] = [__('Arrears (fees, penalties, fines)'), $due['arrears']];
            }
            if ($due['current_fee'] > 0.5) {
                $parts[] = [__(':month monthly fee', ['month' => $monthName]), $due['current_fee']];
            }
            if (($due['loan_overdue'] ?? 0) > 0.5) {
                $parts[] = [__('Loan (overdue)'), $due['loan_overdue']];
            }
            foreach ($due['loan_upcoming'] ?? [] as $installment) {
                $parts[] = [__('Loan installment · :date', ['date' => $installment['due_date']->translatedFormat('j M')]), $installment['amount']];
            }

            $fund = max(0, $m['fund']);
            $cashShare = $fund > 0 ? max(0, $m['cash']) / $fund * 100 : 0;
        @endphp

        <div class="ff-greet">
            <p>{{ __('Welcome,') }}</p>
            <h1>{{ $me['member']->name }}</h1>
        </div>

        {{-- Simple group fund status --}}
        <section class="ff-card">
            <div class="ff-card__head">
                <h2>{{ __('Group fund') }}</h2>
            </div>
            <div class="ff-fund__total">TZS {{ formatAmount($m['fund']) }}</div>
            <div class="ff-split" aria-hidden="true">
                <div style="width: {{ round($cashShare, 1) }}%; background: #1D6B3A"></div>
                <div style="width: {{ round(100 - $cashShare, 1) }}%; background: var(--ff-orange)"></div>
            </div>
            <div class="ff-fund__legend">
                <span><i style="background: #1D6B3A"></i>M-Koba <b>{{ formatAmount(max(0, $m['cash'])) }}</b></span>
                <span><i style="background: var(--ff-orange)"></i>{{ __('On loan') }} <b>{{ formatAmount($m['outside']) }}</b></span>
            </div>
            @if ($shares['shares'] > 0)
                <p class="ff-fund__note">
                    {{ __('Group shares: :count (TZS :value)', ['count' => number_format($shares['shares']), 'value' => formatAmount($shares['value'])]) }}<br>
                    {{ __('Profit so far ≈ TZS :amount per share held all year', ['amount' => formatAmount($shares['per_share_full_year'])]) }}
                </p>
            @endif
            @if ($me['month_members'] > 0)
                <p class="ff-fund__note">
                    {!! __(':paid of :total members have paid for :month', [
                        'paid' => '<b>'.$me['month_paid'].'</b>',
                        'total' => '<b>'.$me['month_members'].'</b>',
                        'month' => e($monthName),
                    ]) !!}
                </p>
            @endif
        </section>

        {{-- What I owe --}}
        <section class="ff-hero">
            <div class="ff-hero__label">{{ __('To pay by :date', ['date' => $due['month_end']->translatedFormat('j M')]) }}</div>
            <div class="ff-hero__big">TZS {{ formatAmount($due['total']) }}</div>
            <div class="ff-hero__lines">
                @forelse ($parts as [$label, $amount])
                    <div><span>{{ $label }}</span><b>{{ formatAmount($amount) }}</b></div>
                @empty
                    <div><span>{{ __('You are fully paid up. Thank you!') }}</span></div>
                @endforelse
            </div>
        </section>

        <a href="{{ route('account.loans.index') }}" class="ff-tile">
            <div class="ff-tile__label">{{ __('My loan balance') }}</div>
            <div class="ff-tile__value">{{ $loan ? formatAmount($loan['outstanding']) : __('No loan') }}</div>
        </a>

        {{-- My shares --}}
        <section class="ff-card ff-shares">
            <div class="ff-card__head ff-card__head--icon">
                <i class="bi bi-pie-chart-fill" aria-hidden="true"></i>
                <h2>{{ __('My shares') }}</h2>
            </div>
            @if ($me['shares']['shares'] > 0)
                <div class="ff-shares__grid">
                    <div><span>{{ __('Shares') }}</span><b>{{ number_format($me['shares']['shares']) }}</b></div>
                    <div><span>{{ __('Value') }}</span><b>{{ formatAmount($me['shares']['value']) }}</b></div>
                    <div><span>{{ __('My profit so far') }}</span><b class="ff-text-ok">{{ formatAmount($me['shares']['profit']) }}</b></div>
                </div>
            @else
                <p class="ff-empty">{{ __('You have no shares yet. 1 share = TZS :price; they earn a part of the loan profit at the end of the year.', ['price' => formatAmount($shares['price'])]) }}</p>
            @endif
        </section>

        <section class="ff-card">
            <div class="ff-card__head">
                <h2>{{ __('My last payments') }}</h2>
                <a href="{{ route('account.statement') }}">{{ __('See all') }}</a>
            </div>
            @forelse ($me['recent'] as $payment)
                <div class="ff-row">
                    <span class="ff-avatar ff-avatar--ok"><i class="bi bi-check2" aria-hidden="true"></i></span>
                    <div class="ff-row__main">
                        <div class="ff-row__title">{{ __($payment->paymentType?->name ?? 'Payment') }}</div>
                        <div class="ff-row__sub">{{ $payment->paid_on->translatedFormat('j M Y') }}</div>
                    </div>
                    <span class="ff-amount ff-amount--in">{{ formatAmount($payment->amount) }}</span>
                </div>
            @empty
                <p class="ff-empty">{{ __('No payments recorded yet.') }}</p>
            @endforelse
        </section>
    @else
        @php
            $isCurrent = (bool) $c['current_label'];
            $monthCollected = $isCurrent ? $c['current_collected'] : $c['collected'];
            $monthExpected = $isCurrent ? $c['current_expected'] : $c['expected'];
            $monthPercent = $monthExpected > 0 ? (int) min(100, round($monthCollected / $monthExpected * 100)) : 0;

            $actions = collect([
                ['contributions.payments.index', 'bi-plus-lg', __("Record\npayment"), ['Record Payments'], true],
                ['loans.create', 'bi-cash-coin', __("New\nloan"), ['Manage Loans'], false],
                ['expense.create', 'bi-receipt', __("Add\nexpense"), ['Add Expenses'], false],
                ['contributions.register', 'bi-table', __("Contribution\nregister"), ['View Contributions'], false],
                ['reports.index', 'bi-file-earmark-bar-graph', __('Reports'), ['View Reports'], false],
            ])->filter(fn ($a) => auth()->user()->canAny($a[3]))->take(4);

            $attention = collect();
            foreach ($l['overdue']->take(3) as $overdueLoan) {
                $attention->push([
                    'name' => $overdueLoan['member'],
                    'detail' => $overdueLoan['since']
                        ? __('Loan overdue since :date', ['date' => $overdueLoan['since']->translatedFormat('j M')])
                        : __('Loan overdue'),
                    'amount' => $overdueLoan['outstanding'],
                    'url' => auth()->user()->can('View Loans') ? route('loans.show', $overdueLoan['id']) : null,
                    'kind' => 'late',
                ]);
            }
            foreach (($c['arrears_members'] ?? collect())->take(5 - $attention->count()) as $row) {
                $attention->push([
                    'name' => $row['member'],
                    'detail' => $row['fees'] > 0.5 ? __('Monthly fees in arrears') : __('Penalty or fine unpaid'),
                    'amount' => $row['owed'],
                    'url' => auth()->user()->can('View Members') ? route('members.show', $row['id']) : null,
                    'kind' => 'due',
                ]);
            }
        @endphp

        <div class="ff-greet">
            <p>{{ __('Hello, :name', ['name' => $firstName]) }}</p>
            <h1>{{ groupName() }}</h1>
        </div>

        <section class="ff-hero">
            <img class="ff-hero__mark" src="{{ asset('images/ff-mark-white.png') }}" alt="">
            <div class="ff-hero__label">{{ __('Cash available') }}</div>
            <div class="ff-hero__big">TZS {{ formatAmount($m['cash']) }}</div>
            <div class="ff-hero__tiles">
                <div>
                    <div class="ff-hero__label">{{ $isCurrent ? __('Collected this month') : __('Collected in :year', ['year' => $year]) }}</div>
                    <div class="ff-hero__value">{{ formatAmount($monthCollected) }}</div>
                </div>
                <div>
                    <div class="ff-hero__label">{{ __('Loans outstanding') }}</div>
                    <div class="ff-hero__value">{{ formatAmount($l['outstanding']) }}</div>
                </div>
            </div>
        </section>

        @if ($actions->isNotEmpty())
            <nav class="ff-actions" aria-label="{{ __('Quick actions') }}">
                @foreach ($actions as [$route, $icon, $label, $perms, $primary])
                    <a href="{{ route($route) }}" class="ff-action">
                        <span class="ff-action__icon {{ $primary ? 'is-primary' : '' }}"><i class="bi {{ $icon }}" aria-hidden="true"></i></span>
                        <span class="ff-action__label">{{ $label }}</span>
                    </a>
                @endforeach
            </nav>
        @endif

        <section class="ff-card">
            <div class="ff-card__head">
                <h2>{{ __(':period contributions', ['period' => $isCurrent ? $monthName : $year]) }}</h2>
                <span>{{ __(':count of :total up to date', ['count' => $c['up_to_date'], 'total' => $c['members']]) }}</span>
            </div>
            <div class="ff-progress" role="progressbar" aria-valuenow="{{ $monthPercent }}" aria-valuemin="0" aria-valuemax="100" aria-label="{{ __('Collected') }}">
                <div style="width: {{ $monthPercent }}%"></div>
            </div>
            <div class="ff-card__foot">
                <span>{{ __('Collected') }} {{ formatAmount($monthCollected) }}</span>
                <span>{{ __('Expected') }} {{ formatAmount($monthExpected) }}</span>
            </div>
        </section>

        <a href="{{ auth()->user()->can('View Contributions') ? route('shares.index') : '#' }}" class="ff-card ff-shares text-decoration-none">
            <div class="ff-card__head ff-card__head--icon">
                <i class="bi bi-pie-chart-fill" aria-hidden="true"></i>
                <h2>{{ __('Shares') }}</h2>
            </div>
            <div class="ff-shares__grid">
                <div><span>{{ __('Total shares') }}</span><b>{{ number_format($shares['shares']) }}</b></div>
                <div><span>{{ __('Value') }}</span><b>{{ formatAmount($shares['value']) }}</b></div>
                <div><span>{{ __('Profit per share') }}</span><b class="ff-text-ok">{{ formatAmount($shares['per_share_full_year']) }}</b></div>
            </div>
        </a>

        <section class="ff-card">
            <div class="ff-card__head">
                <h2>{{ __('Needs attention') }}</h2>
                @can('View Members')<a href="{{ route('members.index') }}">{{ __('See all') }}</a>@endcan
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

        <button type="button" class="ff-btn ff-btn--outline w-100" aria-expanded="false" aria-controls="ff-details"
            data-show="{{ __('Show full dashboard') }}" data-hide="{{ __('Hide full dashboard') }}"
            onclick="const d = document.getElementById('ff-details'); const open = d.classList.toggle('is-open'); this.setAttribute('aria-expanded', open); this.querySelector('span').textContent = open ? this.dataset.hide : this.dataset.show;">
            <i class="bi bi-bar-chart" aria-hidden="true"></i> <span>{{ __('Show full dashboard') }}</span>
        </button>
    @endif
</div>
