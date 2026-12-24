@extends("layouts.master")

@section('content-title')
    Payments
@endsection

@section('content-sub-title')
    <li class="breadcrumb-item"><a href="{{ route('home') }}"><i class="bi bi-house"></i></a></li>
    <li class="breadcrumb-item"><a href="{{ route('contributions.register') }}">Contributions</a></li>
    <li class="breadcrumb-item active">Payments History</li>
@endsection

@php
    $initials = fn ($name) => collect(preg_split('/\s+/', trim($name ?? '')))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
@endphp

@section("content")
<div class="col-sm-12">
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Payments</h3>
            <div class="card-tools">
                @can('Record Payments')
                    <a href="{{ route('contributions.payments.create') }}" class="btn btn-primary btn-sm">
                        <i class="bi bi-plus-lg"></i> {{ __('Record payment') }}
                    </a>
                @endcan
            </div>
        </div>
        <div class="card-body">
            {{-- Filters: desktop only (phones show the latest payments) --}}
            @if ($isDefaultView)
                <p class="small text-body-secondary mb-2">{{ __('Showing the latest :count payments.', ['count' => $latestLimit]) }}<span class="d-none d-lg-inline"> {{ __('Use the filter to see more.') }}</span></p>
            @endif
            <form method="GET" class="row g-2 mb-3 d-none d-lg-flex">
                <div class="col-md-2">
                    <input type="date" name="from_date" class="form-control" value="{{ $from }}" placeholder="From">
                </div>
                <div class="col-md-2">
                    <input type="date" name="to_date" class="form-control" value="{{ $to }}" placeholder="To">
                </div>
                <div class="col-md-3">
                    <select name="member_id" class="form-select">
                        <option value="">All members</option>
                        @foreach ($members as $m)
                            <option value="{{ $m->id }}" @selected((string) $memberId === (string) $m->id)>{{ $m->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <select name="payment_type_id" class="form-select">
                        <option value="">All types</option>
                        @foreach ($paymentTypes as $type)
                            <option value="{{ $type->id }}" @selected((string) $paymentTypeId === (string) $type->id)>{{ $type->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <select name="payment_method_id" class="form-select">
                        <option value="">All methods</option>
                        @foreach ($paymentMethods as $method)
                            <option value="{{ $method->id }}" @selected((string) $paymentMethodId === (string) $method->id)>{{ $method->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-1">
                    <button type="submit" class="btn btn-success">Filter</button>
                </div>
            </form>

            <div class="table-responsive d-none d-lg-block">
                <table id="fixed-header" class="display table nowrap table-striped table-hover" style="width:100%" data-order='[[0, "desc"]]'>
                    <thead>
                        <tr>
                            <th>Paid on</th>
                            <th>Member</th>
                            <th class="text-end">Amount</th>
                            <th>Type</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($payments as $payment)
                            <tr>
                                {{-- Sort by the real date (then entry order), newest first, not by the "j M Y" text --}}
                                <td data-order="{{ $payment->paid_on->format('Y-m-d') }}-{{ str_pad($payment->id, 8, '0', STR_PAD_LEFT) }}">{{ $payment->paid_on->format('j M Y') }}</td>
                                <td><a href="{{ route('members.show', $payment->member_id) }}">{{ $payment->member?->name }}</a></td>
                                <td class="text-end">{{ formatAmount($payment->amount) }}</td>
                                <td>{{ $payment->paymentType?->name ?? '—' }}</td>
                                <td class="text-end" style="white-space: nowrap">
                                    @can('Manage Payments')
                                        <button type="button" class="btn btn-info btn-sm" data-bs-toggle="modal" data-bs-target="#edit-payment"
                                            data-action="{{ route('contributions.payments.update', $payment) }}"
                                            data-member-id="{{ $payment->member_id }}"
                                            data-payment-type-id="{{ $payment->payment_type_id }}" data-payment-method-id="{{ $payment->payment_method_id }}"
                                            data-loan-id="{{ $payment->loan_id }}"
                                            data-amount="{{ $payment->amount }}" data-paid-on="{{ $payment->paid_on->toDateString() }}"
                                            data-reference="{{ $payment->reference }}" data-notes="{{ $payment->notes }}">Edit</button>
                                        <form method="POST" action="{{ route('contributions.payments.destroy', $payment) }}" class="d-inline"
                                            onsubmit="return confirm('Delete this payment of TZS {{ formatAmount($payment->amount) }} for {{ addslashes($payment->member?->name) }}? The ledger will be rebuilt.');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-outline-danger btn-sm"><i class="bi bi-trash"></i></button>
                                        </form>
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Phone: one card per payment --}}
            <div class="rg-list d-lg-none">
                @forelse ($payments as $payment)
                    <div class="rg-mcard">
                        <div class="rg-mcard__top">
                            <span class="rg-avatar" aria-hidden="true">{{ $initials($payment->member?->name) }}</span>
                            <a href="{{ route('members.show', $payment->member_id) }}" class="rg-mcard__name">
                                <strong>{{ $payment->member?->name }}</strong>
                                <small>{{ $payment->paymentType?->name ?? '—' }} &middot; {{ $payment->paid_on->format('j M Y') }}</small>
                            </a>
                            <span class="fw-semibold">{{ formatAmount($payment->amount) }}</span>
                        </div>
                        @can('Manage Payments')
                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-info btn-sm" data-bs-toggle="modal" data-bs-target="#edit-payment"
                                    data-action="{{ route('contributions.payments.update', $payment) }}"
                                    data-member-id="{{ $payment->member_id }}"
                                    data-payment-type-id="{{ $payment->payment_type_id }}" data-payment-method-id="{{ $payment->payment_method_id }}"
                                    data-loan-id="{{ $payment->loan_id }}"
                                    data-amount="{{ $payment->amount }}" data-paid-on="{{ $payment->paid_on->toDateString() }}"
                                    data-reference="{{ $payment->reference }}" data-notes="{{ $payment->notes }}">Edit</button>
                                <form method="POST" action="{{ route('contributions.payments.destroy', $payment) }}"
                                    onsubmit="return confirm('Delete this payment of TZS {{ formatAmount($payment->amount) }} for {{ addslashes($payment->member?->name) }}? The ledger will be rebuilt.');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-outline-danger btn-sm"><i class="bi bi-trash"></i></button>
                                </form>
                            </div>
                        @endcan
                    </div>
                @empty
                    <p class="rg-empty sd-muted mb-0">{{ __('No payments yet.') }}</p>
                @endforelse
            </div>
        </div>
    </div>
</div>

@can('Record Payments')
    @include('contributions.payments._form', ['mode' => 'create', 'members' => $members])
@endcan
@can('Manage Payments')
    @include('contributions.payments._form', ['mode' => 'edit', 'members' => $members])
@endcan
@endsection

@push("page_scripts")
    @include('partials.notification')
    <script>
        document.title = document.title.concat(" | Payments");

        // Arrived from "Record payment" on the dashboard (?record=1): open the form straight away.
        window.addEventListener('load', function () {
            var params = new URLSearchParams(window.location.search);
            if (! params.has('record')) {
                return;
            }
            params.delete('record');
            var query = params.toString();
            window.history.replaceState(null, '', window.location.pathname + (query ? '?' + query : ''));
            var opener = document.querySelector('[data-bs-target="#record-payment"]');
            if (opener) {
                opener.click();
            }
        });
    </script>
@endpush
