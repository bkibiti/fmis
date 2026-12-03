{{-- Bottom tab bar, phones only (hidden from 992px up, where the sidebar shows). --}}
@php
    if (isMemberOnlyUser()) {
        $tabs = [
            ['route' => 'home', 'active' => ['home'], 'icon' => 'bi-house', 'iconOn' => 'bi-house-fill', 'label' => __('Home')],
            ['route' => 'account.statement', 'active' => ['account.statement*'], 'icon' => 'bi-receipt', 'iconOn' => 'bi-receipt', 'label' => __('Statement')],
            ['route' => 'account.loans.index', 'active' => ['account.loans.*'], 'icon' => 'bi-cash-coin', 'iconOn' => 'bi-cash-coin', 'label' => __('My loans')],
            ['route' => 'account.profile', 'active' => ['account.profile*', 'change-pass-form'], 'icon' => 'bi-person', 'iconOn' => 'bi-person-fill', 'label' => __('Profile')],
        ];
    } else {
        $tabs = array_values(array_filter([
            ['route' => 'home', 'active' => ['home'], 'icon' => 'bi-house', 'iconOn' => 'bi-house-fill', 'label' => __('Home')],
            auth()->user()->can('View Contributions')
                ? ['route' => 'shares.index', 'active' => ['shares.*'], 'icon' => 'bi-pie-chart', 'iconOn' => 'bi-pie-chart-fill', 'label' => __('Shares')] : null,
            auth()->user()->can('View Contributions')
                ? ['route' => 'contributions.payments.index', 'active' => ['contributions.*'], 'icon' => 'bi-wallet2', 'iconOn' => 'bi-wallet-fill', 'label' => __('Payments')] : null,
            auth()->user()->can('View Loans')
                ? ['route' => 'loans.index', 'active' => ['loans.*'], 'icon' => 'bi-cash-coin', 'iconOn' => 'bi-cash-coin', 'label' => __('Loans')] : null,
            ['route' => 'more', 'active' => ['more', 'members.*', 'expense.*', 'other-income.*', 'reports.*', 'reminders.*', 'roles.*', 'users.*', 'configurations.*', 'contribution-settings.*', 'payment-methods.*', 'payment-types.*', 'loan-types.*', 'fine-types.*', 'expense-categories.*', 'account.*', 'change-pass-form'], 'icon' => 'bi-grid', 'iconOn' => 'bi-grid-fill', 'label' => __('More')],
        ]));
    }
@endphp
<nav class="ff-tabbar d-lg-none" aria-label="{{ __('Main') }}">
    @foreach ($tabs as $tab)
        @php $isActive = request()->routeIs(...$tab['active']); @endphp
        <a href="{{ route($tab['route']) }}" class="ff-tab {{ $isActive ? 'is-active' : '' }}" @if ($isActive) aria-current="page" @endif>
            <span class="ff-tab__icon"><i class="bi {{ $isActive ? $tab['iconOn'] : $tab['icon'] }}" aria-hidden="true"></i></span>
            <span class="ff-tab__label">{{ $tab['label'] }}</span>
        </a>
    @endforeach
</nav>
