@extends('accounting::layout')
@section('title', 'Kế toán')
@section('page')
<h1 class="text-2xl font-bold">Tổng quan</h1>
@if (! $unit)
    <p class="mt-4 text-slate-600">Bạn chưa được giao đơn vị nào. Liên hệ Kế toán trưởng để được thêm vào đơn vị.</p>
@else
    <p class="mt-2 text-slate-600">Bạn đang làm việc ở {{ $unit->name }}.</p>
    <div class="mt-6">
        <x-accounting::table caption="Chức năng theo quyền của bạn" :headers="['Chức năng', 'Nội dung', 'Tình trạng']" :empty="$items === []">
            @foreach ($items as $item)
                <tr class="border-t border-slate-200">
                    <td class="p-3">
                        @if ($item['url'])<a class="text-indigo-700 underline" href="{{ $item['url'] }}">{{ $item['label'] }}</a>@else{{ $item['label'] }}@endif
                    </td>
                    <td class="p-3">{{ $item['description'] }}</td>
                    <td class="p-3">{{ $item['url'] ? 'Dùng được' : 'Đang làm' }}</td>
                </tr>
            @endforeach
        </x-accounting::table>
    </div>
@endif
<p class="mt-6 text-sm"><a class="text-indigo-700 underline" href="/modules/accounting/examples">Trang bài mẫu của đề tài</a></p>
@endsection
