@extends("layouts.master")

@section('content-title')
    Settings
@endsection

@section('content-sub-title')
    <li class="breadcrumb-item"><a href="{{ route('home') }}"><i class="bi bi-house"></i></a></li>
    <li class="breadcrumb-item active">Settings</li>
@endsection

@section("content")

<div class="col-lg-8">
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Group settings</h3>
        </div>

        <form action="{{ route('configurations.update') }}" method="POST">
            @csrf
            <div class="card-body">
                <div class="row mb-3">
                    <label class="col-md-4 col-form-label text-md-end">Group name <span class="text-danger">*</span></label>
                    <div class="col-md-8">
                        <input type="text" name="group_name" class="form-control" maxlength="150" required
                            value="{{ old('group_name', $settings['group_name'] ?? '') }}">
                    </div>
                </div>

                <div class="row mb-3">
                    <label class="col-md-4 col-form-label text-md-end">Share price (TZS) <span class="text-danger">*</span></label>
                    <div class="col-md-8">
                        <input type="number" name="share_price" class="form-control" min="1" step="1" required
                            value="{{ old('share_price', $settings['share_price'] ?? 1000) }}">
                        <div class="form-text">Price of one share (hisa). Changing it only affects shares bought from now on.</div>
                    </div>
                </div>

                <div class="row mb-3">
                    <label class="col-md-4 col-form-label text-md-end">Loan profit shared to members</label>
                    <div class="col-md-8">
                        @foreach ($profitRates as $rateYear => $ratePercent)
                            <div class="input-group mb-2" style="max-width: 280px">
                                <span class="input-group-text" style="min-width: 70px">{{ $rateYear }}</span>
                                <input type="number" name="share_profit[{{ $rateYear }}]" class="form-control" min="0" max="100" step="0.01" required
                                    value="{{ old('share_profit.'.$rateYear, rtrim(rtrim(number_format($ratePercent, 2, '.', ''), '0'), '.')) }}">
                                <span class="input-group-text">%</span>
                            </div>
                        @endforeach
                        <div class="form-text">Per year: the percentage of that year's loan profit shared out to members by their shares. The rest stays with the group.</div>
                    </div>
                </div>

            </div>

            <div class="card-footer text-end">
                <button type="submit" class="btn btn-primary">Save</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push("page_scripts")
    @include('partials.notification')
    <script>
        document.title = document.title.concat(" | Settings");
    </script>
@endpush
