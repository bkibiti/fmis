@extends('layouts.master')

@section('content-title')
    {{ __('Test SMS') }}
@endsection

@section('content-sub-title')
    <li class="breadcrumb-item"><a href="{{ route('home') }}"><i class="bi bi-house"></i></a></li>
    <li class="breadcrumb-item"><a href="{{ route('sms.index') }}">{{ __('SMS') }}</a></li>
    <li class="breadcrumb-item active">{{ __('Test SMS') }}</li>
@endsection

@section('body_class', 'ff-page-sms')

@section('content')
<div class="col-12 sms">
    <header class="sd-head">
        <div>
            <h1>{{ __('Test SMS') }}</h1>
            <p class="sd-muted">{{ __('Send one message to check the set-up') }} · {{ __('Sender ID') }}: <strong>{{ $status['sender_id'] ?: __('Not set') }}</strong></p>
        </div>
        <div class="sd-head__actions">@include('sms._mode', ['live' => $status['live']])</div>
    </header>

    @include('sms._nav')

    <div class="sms-narrow">
        <section class="sd-card">
            <form action="{{ route('sms.test') }}" method="POST" class="sms-form">
                @csrf
                <div>
                    <label for="test_phone" class="form-label">{{ __('Phone number') }}</label>
                    <input type="tel" id="test_phone" name="test_phone" class="form-control" placeholder="07XXXXXXXX" required
                        value="{{ old('test_phone') }}">
                </div>
                <div>
                    <label for="test_message" class="form-label">{{ __('Message') }}</label>
                    <textarea id="test_message" name="test_message" class="form-control" rows="4" maxlength="480" required>{{ old('test_message', 'Habari, huu ni ujumbe wa majaribio kutoka '.($groupName ?: 'kikundi').'.') }}</textarea>
                    <div class="form-text"><span id="sms-count">0</span> {{ __('characters') }} · <span id="sms-parts">1</span> SMS</div>
                </div>
                @unless ($status['live'])
                    <p class="sd-muted mb-0"><i class="bi bi-info-circle" aria-hidden="true"></i> {{ __('Test mode: messages are written to the log file and not sent.') }}</p>
                @endunless
                <div class="text-end">
                    <button type="submit" class="sd-btn sd-btn--primary"><i class="bi bi-send" aria-hidden="true"></i> {{ __('Send test SMS') }}</button>
                </div>
            </form>
        </section>

        @if ($recentTests->isNotEmpty())
            <section class="rg-card">
                <div class="rg-toolbar"><h2 class="sms-title mb-0">{{ __('Recent tests') }}</h2></div>
                <div class="sms-list">
                    @foreach ($recentTests as $sms)
                        <article class="sms-row">
                            <div class="sms-row__top">
                                <div class="sms-row__who">
                                    <strong>{{ $sms->phone }}</strong>
                                    <small>{{ $sms->created_at->timezone('Africa/Dar_es_Salaam')->format('d M Y, H:i') }}</small>
                                </div>
                                <span class="rg-pill sms-pill--{{ $sms->status }}">{{ __(ucfirst($sms->status)) }}</span>
                            </div>
                            @if ($sms->status === 'failed' && $sms->response)
                                <p class="sms-row__error"><i class="bi bi-exclamation-circle" aria-hidden="true"></i> {{ $sms->response }}</p>
                            @endif
                        </article>
                    @endforeach
                </div>
            </section>
        @endif
    </div>
</div>
@endsection

@push('page_scripts')
    @include('partials.notification')
    <script>
        document.title = document.title.concat(" | {{ __('Test SMS') }}");

        (function () {
            var box = document.getElementById('test_message');
            function count() {
                var n = box.value.length;
                document.getElementById('sms-count').textContent = n;
                document.getElementById('sms-parts').textContent = n <= 160 ? 1 : Math.ceil(n / 153);
            }
            box.addEventListener('input', count);
            count();
        })();
    </script>
@endpush
