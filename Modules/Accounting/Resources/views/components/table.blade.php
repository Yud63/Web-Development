{{-- <x-accounting::table caption="Danh sách bút toán" :headers="['Số', 'Ngày']" :empty="$rows->isEmpty()" empty-text="Chưa có bút toán."> các dòng <tr> </x-accounting::table> --}}
@props(['caption', 'headers', 'empty' => false, 'emptyText' => 'Chưa có dữ liệu.'])
<div class="overflow-x-auto">
    <table class="w-full border border-slate-200 bg-white text-left text-sm">
        <caption class="pb-2 text-left font-semibold">{{ $caption }}</caption>
        <thead class="bg-slate-100">
            <tr>@foreach ($headers as $header)<th scope="col" class="p-3">{{ $header }}</th>@endforeach</tr>
        </thead>
        <tbody>
            @if ($empty)
                <tr><td colspan="{{ count($headers) }}" class="p-3 text-slate-600">{{ $emptyText }}</td></tr>
            @else
                {{ $slot }}
            @endif
        </tbody>
    </table>
</div>
