@php
    $membersActive = request()->routeIs('members.*');
    $expensesActive = request()->routeIs('expense.*');
    $usersActive = request()->routeIs('roles.*', 'users.*');
    $mastersActive = request()->routeIs('expense-categories.*', 'reminders.*', 'contribution-settings.*', 'payment-methods.*', 'payment-types.*', 'loan-types.*');
    $contributionsActive = request()->routeIs('contributions.*');
    $loansActive = request()->routeIs('loans.*');
    $accountActive = request()->routeIs('account.*');
    $myMember = auth()->user()->member;
@endphp

<li class="nav-item">
    <a href="{{ route('home') }}" class="nav-link {{ request()->routeIs('home') ? 'active' : '' }}">
        <i class="nav-icon bi bi-speedometer2"></i>
        <p>{{ __('Dashboard') }}</p>
    </a>
</li>

@can('Record Payments')
    <li class="nav-item">
        <a href="{{ route('collect.index') }}" class="nav-link {{ request()->routeIs('collect.*') ? 'active' : '' }}">
            <i class="nav-icon bi bi-wallet2"></i>
            <p>{{ __('Collect') }}</p>
        </a>
    </li>
@endcan

@if ($myMember)
    <li class="nav-item {{ $accountActive ? 'menu-open' : '' }}">
        <a href="#" class="nav-link {{ $accountActive ? 'active' : '' }}">
            <i class="nav-icon bi bi-person-circle"></i>
            <p>{{ __('My Account') }} <i class="nav-arrow bi bi-chevron-right"></i></p>
        </a>
        <ul class="nav nav-treeview">
            <li class="nav-item">
                <a href="{{ route('account.statement') }}" class="nav-link {{ request()->routeIs('account.statement*') ? 'active' : '' }}">
                    <i class="nav-icon bi bi-circle"></i>
                    <p>{{ __('My Statement') }}</p>
                </a>
            </li>
            <li class="nav-item">
                <a href="{{ route('account.loans.index') }}" class="nav-link {{ request()->routeIs('account.loans.*') ? 'active' : '' }}">
                    <i class="nav-icon bi bi-circle"></i>
                    <p>{{ __('My Loans') }}</p>
                </a>
            </li>
            <li class="nav-item">
                <a href="{{ route('account.profile') }}" class="nav-link {{ request()->routeIs('account.profile') ? 'active' : '' }}">
                    <i class="nav-icon bi bi-circle"></i>
                    <p>{{ __('My Profile') }}</p>
                </a>
            </li>
        </ul>
    </li>
@endif



@canany(['View Contributions', 'Record Payments', 'Manage Payments'])
    <li class="nav-item {{ $contributionsActive ? 'menu-open' : '' }}">
        <a href="#" class="nav-link {{ $contributionsActive ? 'active' : '' }}">
            <i class="nav-icon bi bi-cash-stack"></i>
            <p>{{ __('Contributions') }} <i class="nav-arrow bi bi-chevron-right"></i></p>
        </a>
        <ul class="nav nav-treeview">
            @can('View Contributions')
                <li class="nav-item">
                    <a href="{{ route('contributions.register') }}" class="nav-link {{ request()->routeIs('contributions.register') ? 'active' : '' }}">
                        <i class="nav-icon bi bi-circle"></i>
                        <p>{{ __('Register') }}</p>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="{{ route('contributions.payments.index') }}" class="nav-link {{ request()->routeIs('contributions.payments.*') ? 'active' : '' }}">
                        <i class="nav-icon bi bi-circle"></i>
                        <p>{{ __('Payments History') }}</p>
                    </a>
                </li>
            @endcan
        </ul>
    </li>
@endcanany

@can('View Shares')
    <li class="nav-item">
        <a href="{{ route('shares.index') }}" class="nav-link {{ request()->routeIs('shares.*') ? 'active' : '' }}">
            <i class="nav-icon bi bi-pie-chart"></i>
            <p>{{ __('Shares') }}</p>
        </a>
    </li>
@endcan

@can('View Loans')
    <li class="nav-item {{ $loansActive ? 'menu-open' : '' }}">
        <a href="#" class="nav-link {{ $loansActive ? 'active' : '' }}">
            <i class="nav-icon bi bi-cash-coin"></i>
            <p>{{ __('Loans') }} <i class="nav-arrow bi bi-chevron-right"></i></p>
        </a>
        <ul class="nav nav-treeview">
            <li class="nav-item">
                <a href="{{ route('loans.index') }}" class="nav-link {{ $loansActive && ! request()->routeIs('loans.details') ? 'active' : '' }}">
                    <i class="nav-icon bi bi-circle"></i>
                    <p>{{ __('Overview') }}</p>
                </a>
            </li>
            <li class="nav-item">
                <a href="{{ route('loans.details') }}" class="nav-link {{ request()->routeIs('loans.details') ? 'active' : '' }}">
                    <i class="nav-icon bi bi-circle"></i>
                    <p>{{ __('Loan details') }}</p>
                </a>
            </li>
        </ul>
    </li>
@endcan

@canany(['View Expense Management', 'View Expenses', 'Add Expenses', 'Edit Expenses'])
    <li class="nav-item {{ $expensesActive ? 'menu-open' : '' }}">
        <a href="#" class="nav-link {{ $expensesActive ? 'active' : '' }}">
            <i class="nav-icon bi bi-wallet2"></i>
            <p>{{ __('Expenses') }} <i class="nav-arrow bi bi-chevron-right"></i></p>
        </a>
        <ul class="nav nav-treeview">
            @can('Add Expenses')
                <li class="nav-item">
                    <a href="{{ route('expense.create') }}" class="nav-link {{ request()->routeIs('expense.create') ? 'active' : '' }}">
                        <i class="nav-icon bi bi-circle"></i>
                        <p>{{ __('Record expense') }}</p>
                    </a>
                </li>
            @endcan
            @canany(['View Expense Management', 'View Expenses', 'Edit Expenses'])
                <li class="nav-item">
                    <a href="{{ route('expense.index') }}" class="nav-link {{ request()->routeIs('expense.index', 'expense.search') ? 'active' : '' }}">
                        <i class="nav-icon bi bi-circle"></i>
                        <p>{{ __('Expense History') }}</p>
                    </a>
                </li>
            @endcanany
        </ul>
    </li>
@endcanany

@can('View Other Income')
    <li class="nav-item">
        <a href="{{ route('other-income.index') }}" class="nav-link {{ request()->routeIs('other-income.*') ? 'active' : '' }}">
            <i class="nav-icon bi bi-piggy-bank"></i>
            <p>{{ __('Other Income') }}</p>
        </a>
    </li>
@endcan

@can('View Reports')
    <li class="nav-item">
        <a href="{{ route('reports.index') }}" class="nav-link {{ request()->routeIs('reports.*') ? 'active' : '' }}">
            <i class="nav-icon bi bi-file-earmark-bar-graph"></i>
            <p>{{ __('Reports') }}</p>
        </a>
    </li>
@endcan

@can('View SMS')
    <li class="nav-item {{ request()->routeIs('sms.*') ? 'menu-open' : '' }}">
        <a href="#" class="nav-link {{ request()->routeIs('sms.*') ? 'active' : '' }}">
            <i class="nav-icon bi bi-chat-dots"></i>
            <p>{{ __('SMS') }} <i class="nav-arrow bi bi-chevron-right"></i></p>
        </a>
        <ul class="nav nav-treeview">
            <li class="nav-item">
                <a href="{{ route('sms.index') }}" class="nav-link {{ request()->routeIs('sms.index') ? 'active' : '' }}">
                    <i class="nav-icon bi bi-circle"></i>
                    <p>{{ __('Overview') }}</p>
                </a>
            </li>
            @can('Send SMS')
                <li class="nav-item">
                    <a href="{{ route('sms.send') }}" class="nav-link {{ request()->routeIs('sms.send*') ? 'active' : '' }}">
                        <i class="nav-icon bi bi-circle"></i>
                        <p>{{ __('Send message') }}</p>
                    </a>
                </li>
            @endcan
            <li class="nav-item">
                <a href="{{ route('sms.log') }}" class="nav-link {{ request()->routeIs('sms.log') ? 'active' : '' }}">
                    <i class="nav-icon bi bi-circle"></i>
                    <p>{{ __('Message log') }}</p>
                </a>
            </li>
            <li class="nav-item">
                <a href="{{ route('sms.templates') }}" class="nav-link {{ request()->routeIs('sms.templates*') ? 'active' : '' }}">
                    <i class="nav-icon bi bi-circle"></i>
                    <p>{{ __('Automatic reminders') }}</p>
                </a>
            </li>
            @can('Send SMS')
                <li class="nav-item">
                    <a href="{{ route('sms.test.form') }}" class="nav-link {{ request()->routeIs('sms.test*') ? 'active' : '' }}">
                        <i class="nav-icon bi bi-circle"></i>
                        <p>{{ __('Test SMS') }}</p>
                    </a>
                </li>
            @endcan
        </ul>
    </li>
@endcan

@canany(['View User Management', 'View Users', 'Manage Users', 'View Roles', 'Manage Roles'])
    <li class="nav-item {{ $usersActive ? 'menu-open' : '' }}">
        <a href="#" class="nav-link {{ $usersActive ? 'active' : '' }}">
            <i class="nav-icon bi bi-person-gear"></i>
            <p>{{ __('Users') }} <i class="nav-arrow bi bi-chevron-right"></i></p>
        </a>
        <ul class="nav nav-treeview">
            @can('View Roles')
                <li class="nav-item">
                    <a href="{{ route('roles.index') }}" class="nav-link {{ request()->routeIs('roles.*') ? 'active' : '' }}">
                        <i class="nav-icon bi bi-circle"></i>
                        <p>{{ __('Roles') }}</p>
                    </a>
                </li>
            @endcan
            @can('View Users')
                <li class="nav-item">
                    <a href="{{ route('users.index') }}" class="nav-link {{ request()->routeIs('users.*') ? 'active' : '' }}">
                        <i class="nav-icon bi bi-circle"></i>
                        <p>{{ __('Users') }}</p>
                    </a>
                </li>
            @endcan
        </ul>
    </li>
@endcanany

@canany(['View Masters', 'View Expense Categories', 'Manage Expense Categories', 'View Reminders', 'View Contribution Settings', 'View Payment Methods', 'View Payment Types', 'View Loan Types', 'View Fine Types'])
    <li class="nav-item {{ $mastersActive ? 'menu-open' : '' }}">
        <a href="#" class="nav-link {{ $mastersActive ? 'active' : '' }}">
            <i class="nav-icon bi bi-list-ul"></i>
            <p>{{ __('Masters') }} <i class="nav-arrow bi bi-chevron-right"></i></p>
        </a>
        <ul class="nav nav-treeview">
            @can('View Members')
    <li class="nav-item">
        <a href="{{ route('members.index') }}" class="nav-link {{ $membersActive ? 'active' : '' }}">
            <i class="nav-icon bi bi-people"></i>
            <p>{{ __('Members') }}</p>
        </a>
    </li>
@endcan
            @can('View Contribution Settings')
                <li class="nav-item">
                    <a href="{{ route('contribution-settings.index') }}" class="nav-link {{ request()->routeIs('contribution-settings.*') ? 'active' : '' }}">
                        <i class="nav-icon bi bi-circle"></i>
                        <p>{{ __('Contribution Settings') }}</p>
                    </a>
                </li>
            @endcan
            @can('View Payment Methods')
                <li class="nav-item">
                    <a href="{{ route('payment-methods.index') }}" class="nav-link {{ request()->routeIs('payment-methods.*') ? 'active' : '' }}">
                        <i class="nav-icon bi bi-circle"></i>
                        <p>{{ __('Payment Methods') }}</p>
                    </a>
                </li>
            @endcan
            @can('View Payment Types')
                <li class="nav-item">
                    <a href="{{ route('payment-types.index') }}" class="nav-link {{ request()->routeIs('payment-types.*') ? 'active' : '' }}">
                        <i class="nav-icon bi bi-circle"></i>
                        <p>{{ __('Payment Types') }}</p>
                    </a>
                </li>
            @endcan
            @can('View Loan Types')
                <li class="nav-item">
                    <a href="{{ route('loan-types.index') }}" class="nav-link {{ request()->routeIs('loan-types.*') ? 'active' : '' }}">
                        <i class="nav-icon bi bi-circle"></i>
                        <p>{{ __('Loan Types') }}</p>
                    </a>
                </li>
            @endcan
            @can('View Fine Types')
                <li class="nav-item">
                    <a href="{{ route('fine-types.index') }}" class="nav-link {{ request()->routeIs('fine-types.*') ? 'active' : '' }}">
                        <i class="nav-icon bi bi-circle"></i>
                        <p>{{ __('Fine Types') }}</p>
                    </a>
                </li>
            @endcan
            @can('View Expense Categories')
                <li class="nav-item">
                    <a href="{{ route('expense-categories.index') }}" class="nav-link {{ request()->routeIs('expense-categories.*') ? 'active' : '' }}">
                        <i class="nav-icon bi bi-circle"></i>
                        <p>{{ __('Expense Categories') }}</p>
                    </a>
                </li>
            @endcan
            @can('View Reminders')
                <li class="nav-item">
                    <a href="{{ route('reminders.index') }}" class="nav-link {{ request()->routeIs('reminders.*') ? 'active' : '' }}">
                        <i class="nav-icon bi bi-circle"></i>
                        <p>{{ __('Reminders') }}</p>
                    </a>
                </li>
            @endcan
        </ul>
    </li>
@endcanany

@can('View Settings')
    <li class="nav-item">
        <a href="{{ route('configurations.index') }}" class="nav-link {{ request()->routeIs('configurations.*') ? 'active' : '' }}">
            <i class="nav-icon bi bi-gear"></i>
            <p>{{ __('Settings') }}</p>
        </a>
    </li>
@endcan
