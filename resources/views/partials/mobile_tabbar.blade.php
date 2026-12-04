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
        $user = auth()->user();
        $moreActive = ['more', 'shares.*', 'sms.*', 'contributions.payments.*', 'members.*', 'expense.*', 'other-income.*', 'reports.*', 'reminders.*', 'roles.*', 'users.*', 'configurations.*', 'contribution-settings.*', 'payment-methods.*', 'payment-types.*', 'loan-types.*', 'fine-types.*', 'expense-categories.*', 'account.*', 'change-pass-form'];
        $more = ['route' => 'more', 'active' => $moreActive, 'icon' => 'bi-grid', 'iconOn' => 'bi-grid-fill', 'label' => __('More')];
        $home = ['route' => 'home', 'active' => ['home'], 'icon' => 'bi-house', 'iconOn' => 'bi-house-fill', 'label' => __('Home')];
        $loans = $user->can('View Loans')
            ? ['route' => 'loans.index', 'active' => ['loans.*'], 'icon' => 'bi-cash-coin', 'iconOn' => 'bi-cash-coin', 'label' => __('Loans')] : null;

        if ($user->can('Record Payments')) {
            // Treasurers: Collect is the big button in the middle. Payments history and Shares
            // are under More.
            $tabs = array_values(array_filter([
                $home,
                $loans,
                ['route' => 'collect.index', 'active' => ['collect.*'], 'icon' => 'bi-plus-lg', 'iconOn' => 'bi-plus-lg', 'label' => __('Collect'), 'center' => true],
                $user->can('View Contributions')
                    ? ['route' => 'contributions.register', 'active' => ['contributions.register'], 'icon' => 'bi-table', 'iconOn' => 'bi-table', 'label' => __('Register')] : null,
                $more,
            ]));
        } else {
            $tabs = array_values(array_filter([
                $home,
                $user->can('View Shares')
                    ? ['route' => 'shares.index', 'active' => ['shares.*'], 'icon' => 'bi-pie-chart', 'iconOn' => 'bi-pie-chart-fill', 'label' => __('Shares')] : null,
                $user->can('View Contributions')
                    ? ['route' => 'contributions.payments.index', 'active' => ['contributions.*'], 'icon' => 'bi-wallet2', 'iconOn' => 'bi-wallet-fill', 'label' => __('Payments')] : null,
                $loans,
                $more,
            ]));
        }
    }
@endphp
<nav class="ff-tabbar d-lg-none" aria-label="{{ __('Main') }}">
    @foreach ($tabs as $tab)
        @php $isActive = request()->routeIs(...$tab['active']); @endphp
        <a href="{{ route($tab['route']) }}" class="ff-tab {{ $isActive ? 'is-active' : '' }} {{ ! empty($tab['center']) ? 'ff-tab--center' : '' }}" @if ($isActive) aria-current="page" @endif>
            <span class="ff-tab__icon"><i class="bi {{ $isActive ? $tab['iconOn'] : $tab['icon'] }}" aria-hidden="true"></i></span>
            <span class="ff-tab__label">{{ $tab['label'] }}</span>
        </a>
    @endforeach
</nav>
