@extends('layouts.master')

@section('content-title')
    {{ __('Usage and set-up') }}
@endsection

@section('content-sub-title')
    <li class="breadcrumb-item"><a href="{{ route('home') }}"><i class="bi bi-house"></i></a></li>
    <li class="breadcrumb-item"><a href="{{ route('sms.index') }}">{{ __('SMS') }}</a></li>
    <li class="breadcrumb-item active">{{ __('Usage and set-up') }}</li>
@endsection

@section('body_class', 'ff-page-sms')

@section('content')
<div class="col-12 sms">
    @include('sms._nav', ['live' => $status['live']])

    @if (! $status['live'])
        <section class="sms-notice">
            <h2 class="sms-title">{{ __('SMS is in test mode') }}</h2>
            <p>{{ __('Messages are saved in the list but never reach a phone. Members start to get them once the system administrator switches SMS on.') }}</p>
            <details>
                <summary>{{ __('Steps for the administrator') }}</summary>
                <p>
                    {{ __('To send real SMS, set') }} <code>MSHASTRA_USER</code>, <code>MSHASTRA_PASSWORD</code>, <code>MSHASTRA_SENDER_ID</code>
                    {{ __('and') }} <code>MSHASTRA_LIVE=true</code> {{ __('in the server .env file, then run') }} <code>php artisan config:clear</code>.
                </p>
            </details>
        </section>
    @elseif (! $status['configured'])
        <div class="alert alert-danger mb-0">{{ __('SMS is live but the MobiShastra login or sender ID is missing from .env.') }}</div>
    @endif

    <div class="sms-halves">
        <div class="sms-stack">
            <section class="sd-card">
                <h2 class="sms-title">{{ __('Account') }}</h2>
                <dl class="sms-facts">
                    <dt>{{ __('Provider') }}</dt><dd>MobiShastra</dd>
                    <dt>{{ __('Sender ID') }}</dt><dd>{{ $status['sender_id'] ?: __('Not set') }}</dd>
                    <dt>{{ __('SMS credit') }}</dt>
                    <dd>
                        @if (! $status['live'])
                            {{ __('Shown when SMS is live') }}
                        @elseif ($status['balance'] !== null)
                            {{ $status['balance'] }}
                        @else
                            {{ __('Could not read the balance') }}
                        @endif
                    </dd>
                </dl>
                @if ($status['balance_error'])
                    <p class="sms-row__error">{{ __('MobiShastra says') }}: {{ $status['balance_error'] }}</p>
                @endif
            </section>

            <section class="sd-card">
                <h2 class="sms-title">{{ __('Monthly usage') }}</h2>
                @if ($months->isEmpty())
                    <p class="sd-muted">{{ __('No SMS sent yet.') }}</p>
                @else
                    <table class="sms-usage">
                        <thead>
                            <tr>
                                <th scope="col">{{ __('Month') }}</th>
                                <th scope="col">{{ __('Sent') }}</th>
                                <th scope="col">{{ __('SMS used') }}</th>
                                <th scope="col">{{ __('Failed') }}</th>
                                <th scope="col">{{ __('Test') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($months as $month)
                                <tr>
                                    <th scope="row">{{ $month['period']->translatedFormat('M Y') }}</th>
                                    <td data-label="{{ __('Sent') }}">{{ number_format($month['sent']) }}</td>
                                    <td data-label="{{ __('SMS used') }}">{{ number_format($month['parts']) }}</td>
                                    <td class="{{ $month['failed'] > 0 ? 'text-danger' : '' }}" data-label="{{ __('Failed') }}">{{ number_format($month['failed']) }}</td>
                                    <td data-label="{{ __('Test') }}">{{ number_format($month['test']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        @if ($months->count() > 1)
                            <tfoot>
                                <tr>
                                    <th scope="row">{{ __('Total') }}</th>
                                    <td data-label="{{ __('Sent') }}">{{ number_format($totals['sent']) }}</td>
                                    <td data-label="{{ __('SMS used') }}">{{ number_format($totals['parts']) }}</td>
                                    <td data-label="{{ __('Failed') }}">{{ number_format($totals['failed']) }}</td>
                                    <td data-label="{{ __('Test') }}">{{ number_format($totals['test']) }}</td>
                                </tr>
                            </tfoot>
                        @endif
                    </table>
                @endif
            </section>
        </div>

        @can('Send SMS')
            <div class="sms-stack">
                <section class="sd-card">
                    <h2 class="sms-title mb-1">{{ __('Send a test SMS') }}</h2>
                    <p class="sd-muted mb-3">{{ __('One message to one phone, to check that it works.') }}</p>
                    <form action="{{ route('sms.test') }}" method="POST" class="sms-form">
                        @csrf
                        <div>
                            <label for="test_phone" class="form-label">{{ __('Phone number') }}</label>
                            <input type="tel" id="test_phone" name="test_phone" class="form-control" placeholder="07XXXXXXXX" required maxlength="20"
                                value="{{ old('test_phone') }}">
                        </div>
                        <div>
                            <label for="test_message" class="form-label">{{ __('Message') }}</label>
                            <textarea id="test_message" name="test_message" class="form-control" rows="3" maxlength="480" required>{{ old('test_message', 'Habari, huu ni ujumbe wa majaribio kutoka '.($groupName ?: 'kikundi').'.') }}</textarea>
                        </div>
                        <div class="sms-form__foot">
                            <span class="sd-muted"><span id="sms-count">0</span> {{ __('characters') }} · <span id="sms-parts">1</span> SMS</span>
                            <button type="submit" class="sd-btn">{{ __('Send test SMS') }}</button>
                        </div>
                    </form>
                </section>

                <section class="sd-card">
                    <h2 class="sms-title mb-1">{{ __('Clean up old messages') }}</h2>
                    <p class="sd-muted">{{ __('Deleting cannot be undone. The monthly counts are kept.') }}</p>
                    <form action="{{ route('sms.log.cleanup') }}" method="POST" class="sms-cleanup" id="sms-cleanup">
                        @csrf
                        @method('DELETE')
                        <label for="older_than" class="visually-hidden">{{ __('Older than') }}</label>
                        <select id="older_than" name="older_than" class="form-select">
                            @foreach ($cleanup as $key => $period)
                                <option value="{{ $key }}" data-count="{{ $period['count'] }}" @selected($key === '12m')>
                                    {{ __('Older than :period', ['period' => $period['label']]) }}
                                    ({{ number_format($period['count']) }})
                                </option>
                            @endforeach
                        </select>
                        <button type="submit" class="sd-btn sms-btn-danger">{{ __('Delete') }}</button>
                    </form>
                </section>
            </div>
        @endcan
    </div>
</div>
@endsection

@push('page_scripts')
    @include('partials.notification')
    @include('sms._message_tools')
    <script>
        document.title = document.title.concat(" | {{ __('Usage and set-up') }}");

        (function () {
            var box = document.getElementById('test_message');
            if (! box) return;
            function count() {
                document.getElementById('sms-count').textContent = box.value.length;
                document.getElementById('sms-parts').textContent = smsTools.parts(box.value);
            }
            box.addEventListener('input', count);
            count();

            var form = document.getElementById('sms-cleanup');
            var button = form.querySelector('button');
            var t = @json(['none' => __('Nothing to delete'), 'delete' => __('Delete'), 'confirm' => __('Delete :count messages from the log? This cannot be undone.')]);
            function old() { return Number(form.older_than.selectedOptions[0].dataset.count || 0); }
            function label() {
                button.disabled = old() === 0;
                button.textContent = old() === 0 ? t.none : t.delete;
            }
            form.older_than.addEventListener('change', label);
            form.addEventListener('submit', function (e) {
                if (! confirm(t.confirm.replace(':count', old().toLocaleString('en-US')))) e.preventDefault();
            });
            label();
        })();
    </script>
@endpush
