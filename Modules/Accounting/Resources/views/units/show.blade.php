@extends('accounting::layout')
@section('title', $unit->name)
@section('page')
<a class="text-sm text-indigo-700 underline" href="{{ route('modules.accounting.units.index') }}">Danh sách đơn vị</a>
<h1 class="mt-2 text-2xl font-bold">{{ $unit->name }}</h1>
<dl class="mt-6 grid grid-cols-[12rem_1fr] gap-3 border bg-white p-4 text-sm">
    <dt class="text-slate-500">Mã đơn vị</dt><dd>{{ $unit->code }}</dd>
    <dt class="text-slate-500">Tiền hạch toán</dt><dd>{{ $unit->base_currency }}</dd>
    <dt class="text-slate-500">Múi giờ</dt><dd>{{ $unit->timezone }}</dd>
    <dt class="text-slate-500">Trạng thái</dt><dd>{{ $unit->is_active ? 'Đang hoạt động' : 'Ngừng hoạt động' }}</dd>
</dl>
@endsection