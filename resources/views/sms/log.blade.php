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

        @if ($messages->total() > 0)
            <div class="rg-foot sms-pager">
                <form method="GET" class="sms-pager__size">
                    @if ($filter !== 'all') <input type="hidden" name="status" value="{{ $filter }}"> @endif
                    @if ($search !== '') <input type="hidden" name="q" value="{{ $search }}"> @endif
                    <label for="per_page" class="sd-muted mb-0">{{ __('Per page') }}</label>
                    <select id="per_page" name="per_page" class="form-select form-select-sm" onchange="this.form.submit()">
                        @foreach ([10, 25, 50, 100] as $n)
                            <option value="{{ $n }}" @selected($perPage === $n)>{{ $n }}</option>
                        @endforeach
                    </select>
                    <span class="sd-muted d-sm-none">{{ __(':from–:to of :total', ['from' => $messages->firstItem(), 'to' => $messages->lastItem(), 'total' => number_format($messages->total())]) }}</span>
                </form>
                @if ($messages->hasPages())
                    {{ $messages->onEachSide(1)->links('pagination::bootstrap-5') }}
                @endif
            </div>
        @endif
    </section>

    @can('Send SMS')
        <section class="sd-card">
            <h2 class="sms-title mb-1">{{ __('Clean up old messages') }}</h2>
            <p class="sd-muted">{{ __('Delete log entries you no longer need. This cannot be undone.') }}</p>
            <form action="{{ route('sms.log.cleanup') }}" method="POST" class="sms-cleanup" id="sms-cleanup">
                @csrf
                @method('DELETE')
                <label for="older_than" class="visually-hidden">{{ __('Older than') }}</label>
                <select id="older_than" name="older_than" class="form-select">
                    @foreach ($cleanup as $months => $count)
                        <option value="{{ $months }}" data-count="{{ $count }}" @selected($months === 12)>
                            {{ __('Older than :period', ['period' => $months >= 12 ? trans_choice(':count year|:count years', $months / 12) : __(':count months', ['count' => $months])]) }}
                            ({{ number_format($count) }})
                        </option>
                    @endforeach
                </select>
                <button type="submit" class="sd-btn sms-btn-danger"><i class="bi bi-trash" aria-hidden="true"></i> {{ __('Delete') }}</button>
            </form>
        </section>
    @endcan
</div>
@endsection

@push('page_scripts')
    @include('partials.notification')
    <script>
        document.title = document.title.concat(" | {{ __('Message log') }}");

        (function () {
            var form = document.getElementById('sms-cleanup');
            if (! form) return;
            var t = @json(['none' => __('No messages are that old.'), 'confirm' => __('Delete :count messages from the log? This cannot be undone.')]);
            form.addEventListener('submit', function (e) {
                var count = Number(form.older_than.selectedOptions[0].dataset.count || 0);
                if (! count) { e.preventDefault(); alert(t.none); return; }
                if (! confirm(t.confirm.replace(':count', count.toLocaleString('en-US')))) e.preventDefault();
            });
        })();
    </script>
@endpush
