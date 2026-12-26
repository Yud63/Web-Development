@extends('accounting::layout')
@section('title', 'Kế toán')
@section('page')
<h1>Tổng quan kế toán</h1>
@if (! $unit)
    <p class="acc-panel">Bạn chưa được giao đơn vị nào. Liên hệ Kế toán trưởng để được thêm vào đơn vị.</p>
@else
    <p class="mt-2 text-slate-600">Bạn đang làm việc ở {{ $unit->name }}.</p>
    <div class="mt-1 grid gap-x-4 sm:grid-cols-2">
        <section class="acc-panel">
            <h2 class="text-sm font-medium text-slate-600">Đơn vị hiện tại</h2>
            <p class="mt-2 text-xl font-bold">{{ $unit->name }}</p>
            <a class="mt-2 inline-block text-sm" href="{{ route('modules.accounting.units.show', $unit->id) }}">Xem đơn vị {{ $unit->code }}</a>
        </section>
        <section class="acc-panel">
            <h2 class="text-sm font-medium text-slate-600">Vai trò của bạn</h2>
            <p class="mt-2 text-xl font-bold">
                {{ $unit->members->where('user_id', auth()->id())->map(fn ($member) => $member->role->label())->unique()->join(', ') ?: 'Chưa có vai trò thành viên' }}
            </p>
            <p class="mt-2 text-sm text-slate-600">Tại đơn vị {{ $unit->code }}</p>
        </section>
    </div>
    <x-accounting::table caption="Chức năng theo quyền của bạn" :headers="['Chức năng', 'Nội dung', 'Tình trạng']" :empty="$items === []">
        @foreach ($items as $item)
            <tr>
                <td class="font-semibold">
                    <span class="acc-symbol" aria-hidden="true">{{ sprintf('%02d', $loop->iteration) }}</span>
                    @if ($item['url'])
                        <a href="{{ $item['url'] }}">{{ $item['label'] }}</a>
                    @else
                        {{ $item['label'] }}
                    @endif
                </td>
                <td class="text-slate-600">{{ $item['description'] }}</td>
                <td>
                    <span class="inline-block whitespace-nowrap rounded-full px-3 py-1 text-xs font-semibold {{ $item['url'] ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-50 text-amber-900' }}">
                        {{ $item['url'] ? 'Dùng được' : 'Đang làm' }}
                    </span>
                </td>
            </tr>
        @endforeach
    </x-accounting::table>
@endif
<p class="mt-6 text-sm"><a href="/modules/accounting/examples">Trang bài mẫu của đề tài</a></p>
@endsection
