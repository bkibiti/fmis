@extends('layouts.master')

@section('content-title')
    {{ __('SMS') }}
@endsection

@section('content-sub-title')
    <li class="breadcrumb-item"><a href="{{ route('home') }}"><i class="bi bi-house"></i></a></li>
    <li class="breadcrumb-item active">{{ __('SMS') }}</li>
@endsection

@section('body_class', 'ff-page-sms')

@section('content')
<div class="col-12 sms">
    <header class="sd-head">
        <div>
            <h1>{{ __('SMS') }}</h1>
            <p class="sd-muted">{{ __('Messages to members through MobiShastra') }} · {{ __('Sender ID') }}: <strong>{{ $status['sender_id'] ?: __('Not set') }}</strong></p>
        </div>
        <div class="sd-head__actions">@include('sms._mode', ['live' => $status['live']])</div>
    </header>

    @include('sms._nav')

    <div class="sd-kpis">
        <div class="sd-card sd-card--navy">
            <p class="sd-label">{{ __('SMS credit') }}</p>
            <p class="sd-big">
                @if (! $status['live'])
                    —
                @elseif ($status['balance'] !== null)
                    {{ $status['balance'] }}
                @else
                    <span class="fs-6">{{ __('Could not read the balance') }}</span>
                    @if ($status['balance_error'])
                        <span class="d-block small fw-normal" style="color:#DCE3F2">{{ __('MobiShastra says') }}: {{ $status['balance_error'] }}</span>
                    @endif
                @endif
            </p>
            <p class="rg-note">{{ $status['live'] ? __('From your MobiShastra account') : __('Shown when SMS is live') }}</p>
        </div>
        <div class="sd-card">
            <p class="sd-label">{{ __('Sent this month') }}</p>
            <p class="sd-big">{{ number_format($stats['sent']) }}</p>
            <p class="sd-muted">{{ __(':count SMS used', ['count' => number_format($stats['parts'])]) }}@if ($stats['test'] > 0) · {{ __(':count in test mode', ['count' => number_format($stats['test'])]) }}@endif</p>
        </div>
        <div class="sd-card">
            <p class="sd-label">{{ __('Failed this month') }}</p>
            <p class="sd-big {{ $stats['failed'] > 0 ? 'text-danger' : '' }}">{{ number_format($stats['failed']) }}</p>
            <p class="sd-muted">
                @if ($stats['failed'] > 0)
                    <a href="{{ route('sms.log', ['status' => 'failed']) }}">{{ __('See why') }}</a>
                @else
                    {{ __('Not accepted by MobiShastra') }}
                @endif
            </p>
        </div>
    </div>

    @if (! $status['live'])
        <div class="alert alert-warning mb-0">
            {{ __('Test mode: messages are written to the log file and not sent.') }}
            {{ __('To send real SMS, set') }} <code>MSHASTRA_USER</code>, <code>MSHASTRA_PASSWORD</code>, <code>MSHASTRA_SENDER_ID</code>
            {{ __('and') }} <code>MSHASTRA_LIVE=true</code> {{ __('in the server .env file, then run') }} <code>php artisan config:clear</code>.
        </div>
    @elseif (! $status['configured'])
        <div class="alert alert-danger mb-0">{{ __('SMS is live but the MobiShastra login or sender ID is missing from .env.') }}</div>
    @endif

    <div class="sms-tiles">
        @can('Send SMS')
            <a href="{{ route('sms.send') }}" class="sms-tile sms-tile--main">
                <span class="sms-tile__icon"><i class="bi bi-chat-text" aria-hidden="true"></i></span>
                <span class="sms-tile__text">
                    <strong>{{ __('Send message') }}</strong>
                    <small>{{ __('To all members, those in arrears, or chosen members') }}</small>
                </span>
                <i class="bi bi-chevron-right sms-tile__chev" aria-hidden="true"></i>
            </a>
        @endcan
        <a href="{{ route('sms.log') }}" class="sms-tile">
            <span class="sms-tile__icon"><i class="bi bi-list-ul" aria-hidden="true"></i></span>
            <span class="sms-tile__text">
                <strong>{{ __('Message log') }}</strong>
                <small>
                    @if ($lastMessage)
                        {{ __('Last SMS') }}: {{ $lastMessage->member->name ?? $lastMessage->phone }}, {{ $lastMessage->created_at->timezone('Africa/Dar_es_Salaam')->format('d M, H:i') }}
                    @else
                        {{ __('No messages yet') }}
                    @endif
                </small>
            </span>
            <i class="bi bi-chevron-right sms-tile__chev" aria-hidden="true"></i>
        </a>
        <a href="{{ route('sms.templates') }}" class="sms-tile">
            <span class="sms-tile__icon"><i class="bi bi-alarm" aria-hidden="true"></i></span>
            <span class="sms-tile__text">
                <strong>{{ __('Automatic reminders') }}</strong>
                <small>{{ __('When they go out, and their wording') }}</small>
            </span>
            <i class="bi bi-chevron-right sms-tile__chev" aria-hidden="true"></i>
        </a>
        @can('Send SMS')
            <a href="{{ route('sms.test.form') }}" class="sms-tile">
                <span class="sms-tile__icon"><i class="bi bi-send" aria-hidden="true"></i></span>
                <span class="sms-tile__text">
                    <strong>{{ __('Test SMS') }}</strong>
                    <small>{{ __('Send one message to check the set-up') }}</small>
                </span>
                <i class="bi bi-chevron-right sms-tile__chev" aria-hidden="true"></i>
            </a>
        @endcan
    </div>
</div>
@endsection

@push('page_scripts')
    @include('partials.notification')
    <script>document.title = document.title.concat(" | SMS");</script>
@endpush
