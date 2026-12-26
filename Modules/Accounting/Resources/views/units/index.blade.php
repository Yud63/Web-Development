@extends('accounting::layout')
@section('title', 'Đơn vị kế toán')
@section('page')
<h1 class="text-2xl font-bold">Đơn vị kế toán</h1>
@if ($units->isEmpty())
    <p class="mt-6 text-slate-600">Bạn chưa được giao đơn vị nào.</p>
@else
    <table class="mt-6 w-full border bg-white text-left text-sm">
        <thead class="bg-slate-100">
            <tr><th class="p-3">Mã</th><th class="p-3">Tên đơn vị</th><th class="p-3">Vai trò của bạn</th></tr>
        </thead>
        <tbody>
            @foreach ($units as $unit)
                <tr class="border-t">
                    <td class="p-3"><a class="text-indigo-700 underline" href="{{ route('modules.accounting.units.show', $unit->id) }}">{{ $unit->code }}</a></td>
                    <td class="p-3">{{ $unit->name }}</td>
                    <td class="p-3">{{ $unit->members->map(fn ($member) => $member->role->label())->join(', ') ?: 'Không có' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif
@endsection