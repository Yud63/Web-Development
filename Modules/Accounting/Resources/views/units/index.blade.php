@extends('accounting::layout')
@section('title', 'Đơn vị kế toán')
@section('page')
<h1 class="text-2xl font-bold">Đơn vị kế toán</h1>
<x-accounting::table caption="Danh sách đơn vị" :headers="['Mã', 'Tên đơn vị', 'Vai trò của bạn']" :empty="$units->isEmpty()" empty-text="Bạn chưa được giao đơn vị nào.">
    @foreach ($units as $unit)
        <tr class="border-t">
            <td class="p-3"><a class="text-indigo-700 underline" href="{{ route('modules.accounting.units.show', $unit->id) }}">{{ $unit->code }}</a></td>
            <td class="p-3">{{ $unit->name }}</td>
            <td class="p-3">{{ $unit->members->map(fn ($member) => $member->role->label())->join(', ') ?: 'Không có' }}</td>
        </tr>
    @endforeach
</x-accounting::table>
@endsection
