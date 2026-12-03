@extends('layouts.master')

@section('content-title')
    {{ __('Message log') }}
@endsection

@section('content-sub-title')
    <li class="breadcrumb-item"><a href="{{ route('home') }}"><i class="bi bi-house"></i></a></li>
    <li class="breadcrumb-item"><a href="{{ route('sms.index') }}">{{ __('SMS') }}</a></li>
    <li class="breadcrumb-item active">{{ __('Message log') }}</li>
@endsection

@section('body_class', 'ff-page-sms')

@php
    $statusPill = [
        'sent' => ['sent', __('Sent')],
        'failed' => ['failed', __('Failed')],
        'test' => ['test', __('Test')],
    ];
    $chips = ['all' => __('All'), 'sent' => __('Sent'), 'failed' => __('Failed'), 'test' => __('Test')];
@endphp

@section('content')
<div class="col-12 sms">
    <header class="sd-head">
        <div>
            <h1>{{ __('Message log') }}</h1>
            <p class="sd-muted">{{ __('Every SMS the app has sent, newest first') }}</p>
        </div>
    </header>

    @include('sms._nav')

    <section class="rg-card">
        <div class="rg-toolbar">
            <div class="rg-chips" role="group" aria-label="{{ __('Show') }}">
                @foreach ($chips as $key => $label)
                    <a href="{{ route('sms.log', array_filter(['status' => $key === 'all' ? null : $key, 'q' => $search ?: null])) }}"
                       class="rg-chip {{ $filter === $key ? 'is-on' : '' }}" @if ($filter === $key) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </div>
            <form method="GET" class="rg-toolbar__left">
                @if ($filter !== 'all')
                    <input type="hidden" name="status" value="{{ $filter }}">
                @endif
                <label class="rg-search">
                    <i class="bi bi-search" aria-hidden="true"></i>
                    <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('Search name, phone or text') }}" aria-label="{{ __('Search messages') }}">
                </label>
            </form>
        </div>

        <div class="sms-list">
            @forelse ($messages as $sms)
                @php [$pillClass, $pillText] = $statusPill[$sms->status] ?? ['test', $sms->status]; @endphp
                <article class="sms-row">
                    <div class="sms-row__top">
                        <div class="sms-row__who">
                            <strong>{{ $sms->member->name ?? $sms->phone }}</strong>
                            <small>
                                @if ($sms->member) {{ $sms->phone }} · @endif
                                {{ $sms->typeLabel() }} · {{ $sms->created_at->timezone('Africa/Dar_es_Salaam')->format('d M Y, H:i') }}
                            </small>
                        </div>
                        <span class="rg-pill sms-pill--{{ $pillClass }}">{{ $pillText }}</span>
                    </div>
                    <p class="sms-row__text">{{ $sms->message }}</p>
                    @if ($sms->status === 'failed' && $sms->response)
                        <p class="sms-row__error"><i class="bi bi-exclamation-circle" aria-hidden="true"></i> {{ $sms->response }}</p>
                    @endif
                </article>
            @empty
                <p class="rg-empty sd-muted mb-0">
                    {{ $search !== '' || $filter !== 'all' ? __('No messages match.') : __('No messages yet.') }}
                </p>
            @endforelse
        </div>

        @if ($messages->hasPages())
            <div class="rg-foot">{{ $messages->links('pagination::bootstrap-5') }}</div>
        @endif
    </section>
</div>
@endsection

@push('page_scripts')
    @include('partials.notification')
    <script>document.title = document.title.concat(" | {{ __('Message log') }}");</script>
@endpush
