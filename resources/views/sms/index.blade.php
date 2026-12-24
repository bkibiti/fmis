@extends('layouts.master')

@section('content-title')
    {{ __('SMS') }}
@endsection

@section('content-sub-title')
    <li class="breadcrumb-item"><a href="{{ route('home') }}"><i class="bi bi-house"></i></a></li>
    <li class="breadcrumb-item active">{{ __('SMS') }}</li>
@endsection

@section('body_class', 'ff-page-sms')

@php
    $statusLabels = ['sent' => __('Sent'), 'failed' => __('Failed'), 'test' => __('Test')];
    $chips = ['all' => __('All')] + $statusLabels;
    $tz = \App\Services\Sms\AutoReminders::TZ;
    $byDay = $messages->getCollection()->groupBy(fn ($sms) => $sms->created_at->timezone($tz)->toDateString());
@endphp

@section('content')
<div class="col-12 sms">
    @include('sms._nav')

    <div class="sms-cols">
        <aside class="sms-cols__side" aria-label="{{ __('At a glance') }}">
            @if ($noPhone > 0)
                <section class="sms-nophone">
                    <div>
                        <h2 class="sms-title">{{ trans_choice(":count member can't get SMS|:count members can't get SMS", $noPhone, ['count' => number_format($noPhone)]) }}</h2>
                        <p>{{ __('No valid phone number, so every message skips them.') }}</p>
                    </div>
                    @can('View Members')
                        <a href="{{ route('members.index') }}">{{ __('Add phone numbers') }}</a>
                    @endcan
                </section>
            @endif
            <section class="sd-card">
                <h2 class="sms-title">{{ __('This month') }}</h2>
                <dl class="sms-facts">
                    <dt>{{ __('Sent') }}</dt><dd>{{ number_format($stats['sent']) }}</dd>
                    <dt>{{ __('SMS used') }}</dt><dd>{{ number_format($stats['parts']) }}</dd>
                    <dt>{{ __('Failed') }}</dt><dd class="{{ $stats['failed'] > 0 ? 'text-danger' : '' }}">{{ number_format($stats['failed']) }}</dd>
                    @if ($stats['test'] > 0)
                        <dt>{{ __('Test mode') }}</dt><dd>{{ number_format($stats['test']) }}</dd>
                    @endif
                </dl>
            </section>
            <section class="sd-card">
                <h2 class="sms-title">{{ __('Next reminders') }}</h2>
                <p class="sd-muted">
                    @if (! $nextReminders['on'])
                        {{ __('Automatic reminders are off') }}
                    @elseif ($nextReminders['today'])
                        {{ __('Today at :time, automatically', ['time' => $nextReminders['time']]) }}
                    @else
                        {{ __('Tomorrow at :time, automatically', ['time' => $nextReminders['time']]) }}
                    @endif
                </p>
                <a href="{{ route('sms.templates') }}" class="sms-link">{{ __('See reminders') }}</a>
            </section>
        </aside>

        <section class="rg-card sms-cols__main" aria-label="{{ __('Messages') }}">
            <div class="sms-filter">
                <div class="sms-chips" role="group" aria-label="{{ __('Show') }}">
                    @foreach ($chips as $key => $label)
                        <a href="{{ route('sms.index', array_filter(['status' => $key === 'all' ? null : $key, 'q' => $search ?: null])) }}"
                           class="rg-chip {{ $filter === $key ? 'is-on' : '' }}" @if ($filter === $key) aria-current="page" @endif>{{ $label }} <span>{{ number_format($counts[$key]) }}</span></a>
                    @endforeach
                </div>
                <form method="GET" action="{{ route('sms.index') }}" class="sms-filter__search">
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
                @forelse ($byDay as $rows)
                    @php $day = $rows->first()->created_at->timezone($tz); @endphp
                    <h2 class="sms-day">{{ $day->isToday() ? __('Today') : ($day->isYesterday() ? __('Yesterday') : $day->translatedFormat($day->isCurrentYear() ? 'j F' : 'j F Y')) }}</h2>
                    @foreach ($rows as $sms)
                        <article class="sms-row">
                            <span class="ff-avatar sms-row__avatar" aria-hidden="true">@if ($sms->member){{ initials($sms->member->name) }}@else<i class="bi bi-phone"></i>@endif</span>
                            <div class="sms-row__body">
                                <div class="sms-row__top">
                                    <strong>{{ $sms->member->name ?? $sms->phone }}</strong>
                                    <span class="sms-row__actions">
                                        <time datetime="{{ $sms->created_at->toIso8601String() }}">{{ $sms->created_at->timezone($tz)->format('H:i') }}</time>
                                        @can('Send SMS')
                                            <form action="{{ route('sms.destroy', $sms) }}" method="POST" class="sms-row__delete-form"
                                                onsubmit="return confirm('{{ __('Delete this message? This cannot be undone.') }}');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="sms-row__delete" aria-label="{{ __('Delete message') }}" title="{{ __('Delete message') }}">
                                                    <i class="bi bi-trash" aria-hidden="true"></i>
                                                </button>
                                            </form>
                                        @endcan
                                    </span>
                                </div>
                                <p class="sms-row__text">{{ $sms->message }}</p>
                                @if ($sms->status === 'failed' && $sms->response)
                                    <p class="sms-row__error"><i class="bi bi-exclamation-circle" aria-hidden="true"></i> {{ $sms->response }}</p>
                                @endif
                                <p class="sms-row__meta">
                                    <span class="rg-pill sms-pill--{{ isset($statusLabels[$sms->status]) ? $sms->status : 'test' }}">{{ $statusLabels[$sms->status] ?? $sms->status }}</span>
                                    <span>{{ $sms->typeLabel() }}</span>
                                    @if ($sms->member)
                                        <span>{{ $sms->phone }}</span>
                                    @endif
                                </p>
                            </div>
                        </article>
                    @endforeach
                @empty
                    <div class="sms-empty">
                        @if ($search !== '')
                            <strong>{{ __('No messages match.') }}</strong>
                            <a href="{{ route('sms.index') }}" class="sms-link">{{ __('Show all messages') }}</a>
                        @elseif ($filter === 'failed')
                            <strong>{{ __('No failed messages') }}</strong>
                            <span class="sd-muted">{{ __('Messages that MobiShastra refuses show here.') }}</span>
                        @elseif ($filter === 'sent' && ! $live)
                            <strong>{{ __('Nothing sent yet') }}</strong>
                            <span class="sd-muted">{{ __('Real messages show here once SMS is live.') }}</span>
                        @else
                            <strong>{{ __('No messages yet') }}</strong>
                        @endif
                    </div>
                @endforelse
            </div>

            @if ($messages->total() > 10)
                <div class="rg-foot sms-pager">
                    <form method="GET" action="{{ route('sms.index') }}" class="sms-pager__size">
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
    </div>
</div>
@endsection

@push('page_scripts')
    @include('partials.notification')
    <script>document.title = document.title.concat(" | SMS");</script>
@endpush
