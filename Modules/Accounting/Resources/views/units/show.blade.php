@extends('accounting::layout')
@section('title', $unit->name)
@section('page')
<a class="text-sm text-indigo-700 underline" href="{{ route('modules.accounting.units.index') }}">Danh sách đơn vị</a>
<h1 class="mt-2 text-2xl font-bold">{{ $unit->name }}</h1>
<dl class="acc-panel grid gap-3 sm:grid-cols-[12rem_minmax(0,1fr)]">
    <dt class="text-slate-500">Mã đơn vị</dt><dd class="font-semibold">{{ $unit->code }}</dd>
    <dt class="text-slate-500">Tiền hạch toán</dt><dd class="font-semibold">{{ $unit->base_currency }}</dd>
    <dt class="text-slate-500">Múi giờ</dt><dd class="font-semibold">{{ $unit->timezone }}</dd>
    <dt class="text-slate-500">Trạng thái</dt><dd class="font-semibold">{{ $unit->is_active ? 'Đang hoạt động' : 'Ngừng hoạt động' }}</dd>
</dl>
@endsection