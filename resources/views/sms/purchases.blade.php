@extends('layouts.master')

@section('content-title')
    {{ __('SMS credit') }}
@endsection

@section('content-sub-title')
    <li class="breadcrumb-item"><a href="{{ route('home') }}"><i class="bi bi-house"></i></a></li>
    <li class="breadcrumb-item"><a href="{{ route('sms.index') }}">{{ __('SMS') }}</a></li>
    <li class="breadcrumb-item active">{{ __('SMS credit') }}</li>
@endsection

@section('body_class', 'ff-page-sms')

@section('content')
<div class="col-12 sms">
    @include('sms._nav', ['live' => $live])

    <div class="sms-halves">
        <div class="sms-stack">
            <section class="sd-card">
                <h2 class="sms-title">{{ __('SMS credit') }}</h2>
                <dl class="sms-facts">
                    <dt>{{ __('Remaining') }}</dt>
                    <dd><strong class="{{ $credit['remaining'] < 0 ? 'text-danger' : '' }}">{{ number_format($credit['remaining']) }}</strong></dd>
                    <dt>{{ __('Purchased') }}</dt><dd>{{ number_format($credit['purchased']) }}</dd>
                    <dt>{{ __('Used') }}</dt><dd>{{ number_format($credit['used']) }}</dd>
                </dl>
                <p class="sd-muted mb-0">{{ __('Used is every SMS actually sent, even after the message log is cleaned up.') }}</p>
            </section>

            <section class="sd-card">
                <h2 class="sms-title mb-1">{{ __('Purchase history') }}</h2>
                @if ($purchases->isEmpty())
                    <p class="sd-muted mb-0">{{ __('No purchases recorded yet.') }}</p>
                @else
                    <table class="sms-usage">
                        <thead>
                            <tr>
                                <th scope="col">{{ __('Date') }}</th>
                                <th scope="col">{{ __('SMS') }}</th>
                                <th scope="col">{{ __('Price') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($purchases as $purchase)
                                <tr>
                                    <th scope="row">{{ $purchase->purchased_on->translatedFormat('j M Y') }}</th>
                                    <td data-label="{{ __('SMS') }}">{{ number_format($purchase->sms_count) }}</td>
                                    <td data-label="{{ __('Price') }}">{{ number_format($purchase->price, 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </section>
        </div>

        @can('Send SMS')
            <div class="sms-stack">
                <section class="sd-card">
                    <h2 class="sms-title mb-1">{{ __('Record SMS purchase') }}</h2>
                    <p class="sd-muted mb-3">{{ __('Add SMS credit bought from the provider. It goes down as SMS are sent.') }}</p>
                    <form action="{{ route('sms.purchases.store') }}" method="POST" class="sms-form">
                        @csrf
                        <div class="row g-3">
                            <div class="col-6">
                                <label for="sms_count" class="form-label">{{ __('Number of SMS') }}</label>
                                <input type="number" id="sms_count" name="sms_count" class="form-control" min="1" step="1" required
                                    value="{{ old('sms_count') }}">
                            </div>
                            <div class="col-6">
                                <label for="price" class="form-label">{{ __('Price paid') }}</label>
                                <input type="number" id="price" name="price" class="form-control" min="0" step="0.01" required
                                    value="{{ old('price') }}">
                            </div>
                        </div>
                        <div>
                            <label for="purchased_on" class="form-label">{{ __('Date') }}</label>
                            <input type="date" id="purchased_on" name="purchased_on" class="form-control" value="{{ old('purchased_on', now()->toDateString()) }}">
                        </div>
                        <div>
                            <label for="purchase_notes" class="form-label">{{ __('Notes (optional)') }}</label>
                            <input type="text" id="purchase_notes" name="notes" class="form-control" maxlength="255" value="{{ old('notes') }}">
                        </div>
                        <div class="sms-form__foot">
                            <span></span>
                            <button type="submit" class="sd-btn">{{ __('Add credit') }}</button>
                        </div>
                    </form>
                </section>
            </div>
        @endcan
    </div>
</div>
@endsection

@push('page_scripts')
    @include('partials.notification')
    <script>document.title = document.title.concat(" | {{ __('SMS credit') }}");</script>
@endpush
