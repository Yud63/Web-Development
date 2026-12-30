@extends('accounting::layout')
@section('title', 'Bút toán')
@section('page')
<style>
.entry-index{min-width:0}
.entry-index .entry-index-filter{min-width:0}
@media(max-width:800px){
    .entry-index .entry-index-filter{align-items:stretch}
    .entry-index .entry-index-filter label,.entry-index .entry-index-filter button,.entry-index .entry-index-filter>a{width:100%;min-width:0}
    .entry-index .entry-index-filter>a{text-align:center}
    .entry-index .acc-scroll{overflow:visible}
    .entry-index .acc-scroll table{display:block;width:100%;min-width:0;border:0}
    .entry-index .acc-scroll caption{display:block;padding:0 0 12px}
    .entry-index .acc-scroll thead{display:none}
    .entry-index .acc-scroll tbody{display:grid;gap:12px}
    .entry-index .acc-scroll tbody tr{display:block;min-width:0;overflow-wrap:anywhere;border:1px solid #dfe7f0;border-radius:12px;background:#fff;box-shadow:0 3px 12px #102a4c08}
    .entry-index .acc-scroll tbody th,.entry-index .acc-scroll tbody td{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;width:100%;min-width:0;padding:11px 12px;border-top:1px solid #e2e8f0;text-align:right;white-space:normal}
    .entry-index .acc-scroll tbody th:first-child{border-top:0}
    .entry-index .acc-scroll tbody th::before,.entry-index .acc-scroll tbody td::before{content:attr(data-label);flex:0 0 40%;color:#475569;font-size:12px;font-weight:600;text-align:left}
    .entry-index .acc-scroll tbody th a,.entry-index .acc-scroll tbody td>*{min-width:0;overflow-wrap:anywhere}
    .entry-index .acc-scroll tbody td[colspan]{display:block;text-align:center}
    .entry-index .acc-scroll tbody td[colspan]::before{display:none}
}
</style>
<div class="entry-index">
<div class="acc-head">
    <div>
        <h1>Bút toán</h1>
        <p class="mt-2 text-sm text-slate-600">Danh sách bút toán trong đơn vị hiện tại.</p>
    </div>
    @if ($canCreate)
        <a class="acc-action inline-flex items-center gap-2" href="{{ route('modules.accounting.entries.create') }}">
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5"><path d="M12 5v14M5 12h14"/></svg>
            Lập bút toán
        </a>
    @endif
</div>
<form method="get" action="{{ route('modules.accounting.entries.index') }}" class="entry-index-filter acc-panel mt-5 flex flex-wrap items-end gap-3 text-sm" aria-label="Lọc bút toán">
    <label for="entry-status" class="min-w-52 font-medium text-slate-700">Lọc theo trạng thái
        <select id="entry-status" name="status" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white p-2.5">
            <option value="">Tất cả</option>
            @foreach (['draft' => 'Nháp', 'submitted' => 'Chờ duyệt', 'posted' => 'Đã ghi sổ', 'rejected' => 'Từ chối', 'cancelled' => 'Đã hủy'] as $value => $label)
                <option value="{{ $value }}" @selected($status?->value === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
    <button type="submit" class="acc-action">Áp dụng bộ lọc</button>
    @if ($status)
        <a class="rounded-lg border border-slate-300 px-4 py-2.5 font-semibold text-slate-700 no-underline hover:bg-slate-50" href="{{ route('modules.accounting.entries.index') }}">Xóa bộ lọc</a>
    @endif
</form>
<x-accounting::table caption="Danh sách bút toán" :headers="['Số bút toán', 'Ngày hạch toán', 'Chứng từ gốc', 'Diễn giải', 'Tổng Nợ', 'Người lập', 'Trạng thái']" :empty="$entries->isEmpty()" empty-text="Chưa có bút toán phù hợp với bộ lọc.">
    @foreach ($entries as $entry)
        <tr>
            <th scope="row" data-label="Số bút toán" class="whitespace-nowrap font-semibold">
                <a class="font-semibold" href="{{ route('modules.accounting.entries.show', $entry) }}">{{ $entry->posting?->number() ?? 'Chưa có số' }}</a>
            </th>
            <td data-label="Ngày hạch toán" class="whitespace-nowrap">{{ $entry->entry_date->format('d/m/Y') }}</td>
            <td data-label="Chứng từ gốc" class="whitespace-nowrap">{{ $entry->document_ref }}</td>
            <td data-label="Diễn giải" class="min-w-56">{{ $entry->description }}</td>
            <td data-label="Tổng Nợ" class="whitespace-nowrap text-right tabular-nums">{{ \Modules\Accounting\Support\Money::of((string) ($entry->lines_sum_debit_base ?? '0'), $currency)->format() }}</td>
            <td data-label="Người lập" class="whitespace-nowrap">{{ $entry->creator->name }}</td>
            <td data-label="Trạng thái"><x-accounting::status :value="$entry->status" /></td>
        </tr>
    @endforeach
</x-accounting::table>
@if ($entries->hasPages())
    <nav class="entry-pagination mt-5 max-w-full" aria-label="Phân trang bút toán">{{ $entries->links() }}</nav>
@endif
</div>
@endsection
