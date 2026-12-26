{{-- Khung chung của phân hệ. Trang con: @extends('accounting::layout'), nội dung đặt trong @section('page'). --}}
@extends('layout')
@inject('currentUnit', 'Modules\Accounting\Support\CurrentUnit')
@inject('navigation', 'Modules\Accounting\Support\Navigation')
@php
    $navUser = auth()->user();
    $navUnits = $currentUnit->options($navUser);
    $navUnit = $currentUnit->get($navUser);
    $navItems = $navigation->for($navUser, $navUnit);
    $onOverview = request()->routeIs('modules.accounting.overview');
    $onUnits = request()->routeIs('modules.accounting.units.*');
@endphp
@section('content')
<div class="mb-8 border-b border-slate-200 pb-4">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <a class="text-lg font-bold" href="{{ route('modules.accounting.overview') }}">Kế toán</a>
        @if ($navUnits->count() > 1)
            <form method="post" action="{{ route('modules.accounting.current-unit') }}" class="flex items-center gap-2 text-sm">
                @csrf
                <label for="unit_id">Đơn vị</label>
                <select id="unit_id" name="unit_id" class="rounded border border-slate-300 bg-white px-2 py-1.5">
                    @foreach ($navUnits as $option)
                        <option value="{{ $option->id }}" @selected($option->is($navUnit))>{{ $option->code }} · {{ $option->name }}</option>
                    @endforeach
                </select>
                <button class="rounded border border-slate-300 bg-white px-3 py-1.5 hover:bg-slate-100">Chuyển</button>
            </form>
        @elseif ($navUnit)
            <p class="text-sm text-slate-600">Đơn vị: {{ $navUnit->code }} · {{ $navUnit->name }}</p>
        @endif
    </div>
    <nav aria-label="Menu Kế toán" class="mt-4 flex flex-wrap gap-x-5 gap-y-2 text-sm">
        <a href="{{ route('modules.accounting.overview') }}" @if ($onOverview) aria-current="page" @endif class="{{ $onOverview ? 'font-semibold text-indigo-700' : 'hover:underline' }}">Tổng quan</a>
        @foreach ($navItems as $item)
            @if ($item['url'])
                <a href="{{ $item['url'] }}" @if ($item['active']) aria-current="page" @endif class="{{ $item['active'] ? 'font-semibold text-indigo-700' : 'hover:underline' }}">{{ $item['label'] }}</a>
            @else
                <span class="text-slate-500">{{ $item['label'] }} <span class="text-xs">(đang làm)</span></span>
            @endif
        @endforeach
        <a href="{{ route('modules.accounting.units.index') }}" @if ($onUnits) aria-current="page" @endif class="{{ $onUnits ? 'font-semibold text-indigo-700' : 'hover:underline' }}">Đơn vị</a>
    </nav>
</div>
<x-accounting::messages />
@yield('page')
@endsection
