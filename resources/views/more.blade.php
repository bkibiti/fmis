@extends('layouts.master')

@section('content-title')
    {{ __('More') }}
@endsection

@section('content-sub-title')
    <li class="breadcrumb-item"><a href="{{ route('home') }}"><i class="bi bi-house"></i></a></li>
    <li class="breadcrumb-item active">{{ __('More') }}</li>
@endsection

@php
    $user = auth()->user();

    // [section => [[route, icon, label, permissions (any of; empty = everyone)]]]
    $groups = [
        'My account' => $user->member ? [
            ['account.statement', 'bi-receipt', 'My statement', []],
            ['account.loans.index', 'bi-cash-coin', 'My loans', []],
            ['account.profile', 'bi-person', 'My profile', []],
        ] : [],
        'Money' => [
            ['contributions.payments.index', 'bi-wallet2', 'Payments history', ['View Contributions']],
            ['contributions.register', 'bi-table', 'Contributions register', ['View Contributions']],
            ['shares.index', 'bi-pie-chart', 'Shares', ['View Shares']],
            ['loans.details', 'bi-list-columns-reverse', 'Loan details', ['View Loans']],
            ['members.index', 'bi-people', 'Members', ['View Members']],
            ['expense.create', 'bi-plus-circle', 'Record expense', ['Add Expenses']],
            ['expense.index', 'bi-wallet2', 'Expense history', ['View Expense Management', 'View Expenses', 'Edit Expenses']],
            ['other-income.index', 'bi-piggy-bank', 'Other income', ['View Other Income']],
            ['reports.index', 'bi-file-earmark-bar-graph', 'Reports', ['View Reports']],
        ],
        'Messages' => [
            ['sms.index', 'bi-chat-dots', 'SMS', ['View SMS']],
        ],
        'Setup' => [
            ['contribution-settings.index', 'bi-sliders', 'Contribution settings', ['View Contribution Settings']],
            ['loan-types.index', 'bi-bank', 'Loan types', ['View Loan Types']],
            ['fine-types.index', 'bi-exclamation-octagon', 'Fine types', ['View Fine Types']],
            ['payment-methods.index', 'bi-credit-card', 'Payment methods', ['View Payment Methods']],
            ['payment-types.index', 'bi-tags', 'Payment types', ['View Payment Types']],
            ['expense-categories.index', 'bi-folder2', 'Expense categories', ['View Expense Categories']],
            ['reminders.index', 'bi-alarm', 'Reminders', ['View Reminders']],
        ],
        'Users & settings' => [
            ['users.index', 'bi-person-gear', 'Users', ['View Users']],
            ['roles.index', 'bi-shield-lock', 'Roles', ['View Roles']],
            ['configurations.index', 'bi-gear', 'Group settings', ['View Settings']],
        ],
    ];

    $groups = collect($groups)
        ->map(fn ($items) => collect($items)->filter(fn ($item) => $item[3] === [] || $user->canAny($item[3]))->values())
        ->filter(fn ($items) => $items->isNotEmpty());
@endphp

@section('content')
<div class="col-12 ff-more">
    <div class="ff-more__profile">
        <span class="ff-avatar ff-avatar--lg">{{ initials($user->name) }}</span>
        <div class="flex-grow-1 min-w-0">
            <div class="fw-bold text-truncate">{{ $user->name }}</div>
            <div class="small text-body-secondary text-truncate">{{ $user->getRoleNames()->implode(', ') ?: $user->email }}</div>
        </div>
    </div>

    @foreach ($groups as $title => $items)
        <h2 class="ff-section-title">{{ __($title) }}</h2>
        <div class="ff-list">
            @foreach ($items as [$route, $icon, $label])
                <a href="{{ route($route) }}" class="ff-list__row">
                    <span class="ff-list__icon"><i class="bi {{ $icon }}" aria-hidden="true"></i></span>
                    <span class="flex-grow-1">{{ __($label) }}</span>
                    @if ($route === 'reminders.index' && notifications() > 0)
                        <span class="ff-badge">{{ notifications() }}</span>
                    @endif
                    <i class="bi bi-chevron-right ff-list__chev" aria-hidden="true"></i>
                </a>
            @endforeach
        </div>
    @endforeach

    <h2 class="ff-section-title">{{ __('Account') }}</h2>
    <div class="ff-list">
        <a href="{{ route('change-pass-form') }}" class="ff-list__row">
            <span class="ff-list__icon"><i class="bi bi-key" aria-hidden="true"></i></span>
            <span class="flex-grow-1">{{ __('Change password') }}</span>
            <i class="bi bi-chevron-right ff-list__chev" aria-hidden="true"></i>
        </a>
        <button type="button" class="ff-list__row d-none" id="more-install-app">
            <span class="ff-list__icon"><i class="bi bi-download" aria-hidden="true"></i></span>
            <span class="flex-grow-1 text-start">{{ __('Install app on this phone') }}</span>
        </button>
    </div>

    <button type="button" class="ff-logout"
        onclick="document.getElementById('logout-form').submit();">
        <i class="bi bi-box-arrow-right" aria-hidden="true"></i> {{ __('Log out') }}
    </button>
</div>
@endsection
