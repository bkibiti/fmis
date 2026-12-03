@extends("layouts.master")

@section('page_css')
<style>
    .dashboard-card { background-color: #fff; border: 1px solid rgba(0,0,0,.08); border-radius: 12px; box-shadow: none; }
    .dashboard-card > .card-header { background-color: transparent; border-bottom: 1px solid rgba(0,0,0,.06); }
    .dashboard-label, .gs-label { color: var(--bs-secondary-color); font-size: .75rem; font-weight: 600; text-transform: uppercase; letter-spacing: .06em; }
    .gs-card { background: #fff; border: 1px solid #E2E5EC; border-radius: 12px; padding: 18px 20px; }
    .gs-hero { background: #0E1430; border-color: #0E1430; color: #fff; }
    .gs-hero .gs-label, .gs-hero .gs-note { color: #AEB6D3; }
    .gs-big { font-size: 1.6rem; font-weight: 700; margin: 6px 0 4px; line-height: 1.2; }
    .gs-note { font-size: .8rem; color: var(--bs-secondary-color); }
    .gs-split { display: flex; height: 24px; border-radius: 6px; overflow: hidden; gap: 2px; background: #E6E9F0; }
    .gs-dot { width: 11px; height: 11px; border-radius: 3px; display: inline-block; }
    .gs-tile { border-radius: 8px; padding: 10px 12px; }
    .gs-bars { display: flex; align-items: flex-end; gap: 6px; height: 90px; border-bottom: 1px solid #E6E9F0; }
    .gs-bar-col { flex: 1; height: 100%; display: flex; align-items: flex-end; }
    .gs-bar { width: 100%; border-radius: 3px 3px 0 0; min-height: 0; }
    .gs-bar-labels { gap: 6px; font-size: 11px; color: #8A93A5; }
    .gs-bar-labels span { flex: 1; text-align: center; }
    .gs-pill { display: inline-flex; align-items: center; gap: 6px; background: #F4F5F8; border-radius: 999px; padding: 4px 6px 4px 12px; font-size: .85rem; }
    .gs-count { min-width: 22px; height: 22px; padding: 0 6px; border-radius: 999px; display: inline-flex; align-items: center; justify-content: center; font-size: .75rem; font-weight: 700; }
    .gs-table th { font-weight: 600; color: var(--bs-secondary-color); background: transparent !important; }
</style>
@endsection

@section('body_class', $me ? 'ff-page-home ff-member-home' : 'ff-page-home')

@section('content-title')
    Dashboard
@endsection

@section('content-sub-title')
    <li class="breadcrumb-item"><a href="{{ route('home') }}"><i class="bi bi-house"></i></a></li>
    <li class="breadcrumb-item active">Dashboard</li>
@endsection

@section("content")
@php
    $m = $status['money'];
    $p = $status['profit'];
    $c = $status['contributions'];
    $l = $status['loans'];
    $f = $status['fines'];
    $e = $status['expenses'];
    $countColors = ['Active' => '#1F3A68', 'Overdue' => '#D32F2F', 'Completed' => '#2E7D32'];
@endphp

@if ($me)
    {{-- Members: the simple summary, on phone and desktop --}}
    @include('partials.mobile_home')
@else
    {{-- Staff: the full group dashboard, on phone and desktop --}}
    <div class="col-12">
        <div class="row">
            @include('partials.staff_dashboard')
        </div>
    </div>
@endif

@endsection

@push("page_scripts")
    @include('partials.notification')
@endpush
