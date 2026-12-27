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
<style>
.acc-shell{width:min(1480px,94vw);margin-inline:calc(50% - min(740px,47vw));display:grid;grid-template-columns:264px minmax(0,1fr);min-height:78vh;background:#f3f6fa;color:#172033;border-radius:18px;overflow:hidden;box-shadow:0 8px 32px #14284212;outline:1px solid #dce4ef;overflow-wrap:anywhere}
.acc-shell :focus-visible{outline:3px solid #60a5fa;outline-offset:2px}
.acc-side{background:#0b1f3a;color:white;padding:22px 14px}
.acc-brand,.acc-menu>a,.acc-menu>span,.acc-user,.acc-top,.acc-head{display:flex;align-items:center;gap:12px}
.acc-brand{padding:0 9px 20px;border-bottom:1px solid #ffffff24;font-size:19px;font-weight:700}
.acc-brand small,.acc-user small{display:block;font-size:12px;font-weight:400;color:#baccdf}
.acc-brand svg,.acc-user svg,.acc-symbol{width:40px;height:40px;padding:9px;border-radius:12px;background:#2563eb;flex:none}
.acc-menu{display:grid;gap:5px;margin-top:20px}
.acc-menu>a,.acc-menu>span{padding:13px 12px;font-size:14px;border-radius:9px;color:#dde9fb}
.acc-menu svg{width:19px;height:19px;flex:none}
.acc-menu a:hover{background:#193a63}
.acc-menu a[aria-current]{background:#2563eb;color:white;font-weight:600}
.acc-menu small{color:#b6c9df;display:block;font-size:12px}
.acc-user{border-top:1px solid #ffffff24;margin-top:24px;padding:20px 8px 0;font-size:14px}
.acc-user svg{background:#193a63}
.acc-top,.acc-head{justify-content:space-between;flex-wrap:wrap}
.acc-top{padding:18px 28px;background:white;border-bottom:1px solid #e2e8f0;font-size:14px}
.acc-top form{display:flex;align-items:center;gap:8px;flex-wrap:wrap;min-width:0}
.acc-top select{max-width:100%;min-width:0;border:1px solid #cbd5e1;border-radius:8px;padding:8px}
.acc-top button,.acc-action{background:#1d4ed8;color:white;border-radius:8px;padding:10px 16px;font-size:14px;font-weight:600}
.acc-top button:hover,.acc-action:hover{background:#1e40af}
.acc-page{padding:clamp(16px,2.4vw,38px)}
.acc-page h1{font-size:clamp(23px,2vw,31px);font-weight:700;letter-spacing:-.025em}
.acc-panel,.acc-scroll{background:white;border:1px solid #dfe7f0;border-radius:14px;box-shadow:0 4px 16px #102a4c06}
.acc-panel{padding:20px;margin-top:20px}
.acc-scroll{overflow-x:auto;margin-top:22px}
.acc-scroll table{width:100%;text-align:left;font-size:14px;min-width:540px}
.acc-scroll caption{padding:18px;text-align:left;font-size:17px;font-weight:700}
.acc-scroll th,.acc-scroll td{padding:16px;border-top:1px solid #e2e8f0}
.acc-scroll th{background:#f7f9fc;color:#475569;font-weight:600}
.acc-scroll tbody tr:hover{background:#f5f9ff}
.acc-symbol{display:inline-grid;place-items:center;background:#eaf1ff;color:#1d4ed8;font-weight:700;width:34px;height:34px;padding:0;margin-right:10px}
.acc-scroll a,.acc-page a:not(.acc-action){color:#1d4ed8;text-decoration:underline;text-underline-offset:3px}
.acc-side summary{display:block;cursor:pointer;color:#c9dbef;font-size:13px;margin:15px 12px 0}
@media (max-width:960px){
.acc-shell{display:block;width:calc(100% + 24px);margin-inline:-12px}
.acc-side{padding:14px 16px}.acc-brand{border:0;padding:0 90px 0 0}
.acc-side summary{display:block;cursor:pointer;margin:-40px 0 0 auto;width:76px;padding:8px;border-radius:8px;background:#193a63;text-align:center}
.acc-user{margin-top:14px;padding-top:12px}.acc-top{padding:16px}
}
</style>
<div class="acc-shell">
    <aside class="acc-side">
        <a class="acc-brand" href="{{ route('modules.accounting.overview') }}">
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M3 21h18M5 21V4l7-2 7 2v17M9 7h2m2 0h2M9 11h2m2 0h2M9 15h2m2 0h2"/></svg>
            <span>Kế toán<small>ERP.Core</small></span>
        </a>
        <details id="accounting-menu">
            <summary>Menu</summary>
            <nav aria-label="Menu Kế toán" class="acc-menu">
                <a href="{{ route('modules.accounting.overview') }}" @if ($onOverview) aria-current="page" @endif>
                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z"/></svg>
                    Tổng quan
                </a>
                @foreach ($navItems as $item)
                    @php
                        $icon = match ($item['label']) {
                            'Bút toán' => 'M3 7h17l-4-4M21 17H4l4 4',
                            'Công nợ' => 'M5 2h14v20l-4-2-3 2-3-2-4 2zM8 7h8M8 12h6',
                            'Chi trả' => 'M2 5h20v14H2zM2 10h20M6 15h4',
                            'Đối soát ngân hàng' => 'M2 9l10-6 10 6zM5 11v7m7-7v7m7-7v7M2 21h20',
                            'Khóa kỳ và báo cáo' => 'M3 3v18h18M8 17v-5m5 5V6m5 11V9',
                            default => 'M4 4h16v16H4zM8 8h8m-8 4h8m-8 4h5',
                        };
                    @endphp
                    @if ($item['url'])
                        <a href="{{ $item['url'] }}" @if ($item['active']) aria-current="page" @endif>
                            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="{{ $icon }}"/></svg>
                            {{ $item['label'] }}
                        </a>
                    @else
                        <span>
                            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="{{ $icon }}"/></svg>
                            <span>{{ $item['label'] }} <small>Đang làm</small></span>
                        </span>
                    @endif
                @endforeach
                <a href="{{ route('modules.accounting.units.index') }}" @if ($onUnits) aria-current="page" @endif>
                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M2 21h20M4 21V3h10v18M14 9h6v12M7 7h4m-4 5h4m-4 5h4"/></svg>
                    Đơn vị
                </a>
            </nav>
        </details>
        <script>
            (() => {
                const menu = document.getElementById('accounting-menu');
                const mobile = window.matchMedia('(max-width: 960px)');
                const syncMenu = () => { menu.open = !mobile.matches; };

                syncMenu();
                mobile.addEventListener('change', syncMenu);
            })();
        </script>
        <div class="acc-user">
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>
            <span>{{ $navUser->name }}<small>{{ $navUser->email }}</small></span>
        </div>
    </aside>
    <div class="min-w-0">
        <div class="acc-top">
        @if ($navUnits->count() > 1)
            <form method="post" action="{{ route('modules.accounting.current-unit') }}" class="flex items-center gap-2 text-sm">
                @csrf
                <label for="unit_id">Đơn vị</label>
                <select id="unit_id" name="unit_id" class="rounded border border-slate-300 bg-white px-2 py-1.5">
                    @foreach ($navUnits as $option)
                        <option value="{{ $option->id }}" @selected($option->is($navUnit))>{{ $option->code }} · {{ $option->name }}</option>
                    @endforeach
                </select>
                <button type="submit">Chuyển</button>
            </form>
        @elseif ($navUnit)
            <p class="text-sm text-slate-600">Đơn vị: {{ $navUnit->code }} · {{ $navUnit->name }}</p>
        @else
            <p>Chưa có đơn vị</p>
        @endif
            <a class="font-semibold text-blue-700" href="{{ route('modules.accounting.units.index') }}">Danh sách đơn vị →</a>
        </div>
        <div class="acc-page">
            <x-accounting::messages />
            @yield('page')
        </div>
    </div>
</div>
@endsection
