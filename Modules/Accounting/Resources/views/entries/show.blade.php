@extends('accounting::layout')
@section('title', $entry->posting?->number() ?? 'Bút toán')
@section('page')
<style>
.entry-show{min-width:0}
@media(max-width:800px){
    .entry-show .acc-scroll{overflow:visible}
    .entry-show .acc-scroll table{display:block;width:100%;min-width:0;border:0}
    .entry-show .acc-scroll caption{display:block;padding:0 0 12px}
    .entry-show .acc-scroll thead{display:none}
    .entry-show .acc-scroll tbody{display:grid;gap:12px}
    .entry-show .acc-scroll tbody tr{display:block;min-width:0;overflow-wrap:anywhere;border:1px solid #dfe7f0;border-radius:12px;background:#fff;box-shadow:0 3px 12px #102a4c08}
    .entry-show .acc-scroll tbody td{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;width:100%;min-width:0;padding:11px 12px;border-top:1px solid #e2e8f0;text-align:right;white-space:normal}
    .entry-show .acc-scroll tbody td::before{content:attr(data-label);flex:0 0 38%;color:#475569;font-size:12px;font-weight:600;text-align:left}
    .entry-show .acc-scroll tbody td>div,.entry-show .acc-scroll tbody td>span{min-width:0;overflow-wrap:anywhere}
    .entry-show .acc-scroll tbody td[colspan]{display:block;text-align:left}
    .entry-show .acc-scroll tbody td[colspan]::before{display:none}
    .entry-show form{width:100%}
    .entry-show form label{width:100%;min-width:0}
    .entry-show form input{max-width:100%}
    .entry-show form button{width:100%}
    .entry-show .acc-action{max-width:100%;white-space:normal}
}
</style>
<div class="entry-show">
@php($money = fn ($amount) => \Modules\Accounting\Support\Money::of((string) $amount, $currency))
@php($zero = $money('0'))
<a class="text-sm" href="{{ route('modules.accounting.entries.index') }}">Danh sách bút toán</a>
<div class="acc-head mt-3">
    <div>
        <h1>{{ $entry->posting?->number() ?? 'Bút toán chưa có số' }}</h1>
        <p class="mt-2 text-sm text-slate-600">{{ $entry->type->label() }} · Lập ngày {{ $entry->created_at?->format('d/m/Y H:i') }}</p>
    </div>
    <x-accounting::status :value="$entry->status" />
</div>
<section class="acc-panel mt-5" aria-labelledby="entry-summary-heading">
    <h2 id="entry-summary-heading" class="mb-4 text-base font-semibold text-slate-900">Thông tin bút toán</h2>
    <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-[12rem_minmax(0,1fr)]">
        <dt class="font-medium text-slate-600">Loại</dt><dd>{{ $entry->type->label() }}</dd>
        <dt class="font-medium text-slate-600">Ngày hạch toán</dt><dd>{{ $entry->entry_date->format('d/m/Y') }}</dd>
        <dt class="font-medium text-slate-600">Chứng từ gốc</dt><dd>{{ $entry->document_ref }}, ngày {{ $entry->document_date->format('d/m/Y') }}</dd>
        <dt class="font-medium text-slate-600">Diễn giải</dt><dd>{{ $entry->description }}</dd>
        <dt class="font-medium text-slate-600">Người lập</dt><dd>{{ $entry->creator->name }}</dd>
        @if ($entry->posting)
            <dt class="font-medium text-slate-600">Người duyệt</dt>
            <dd>{{ $entry->posting->poster->name }}, {{ $entry->posting->posted_at->timezone($entry->unit->timezone)->format('d/m/Y H:i') }}</dd>
        @endif
        @if ($reason && in_array($entry->status->value, ['rejected', 'cancelled']))
            <dt class="font-medium text-slate-600">Lý do</dt><dd class="text-red-800">{{ $reason }}</dd>
        @endif
        @if ($entry->original)
            <dt class="font-medium text-slate-600">Đảo bút toán</dt>
            <dd><a href="{{ route('modules.accounting.entries.show', $entry->original) }}">{{ $entry->original->posting?->number() }}</a></dd>
        @endif
        @if ($entry->reversal)
            <dt class="font-medium text-slate-600">Đã bị đảo bởi</dt>
            <dd><a href="{{ route('modules.accounting.entries.show', $entry->reversal->reversalEntry) }}">{{ $entry->reversal->reversalEntry->posting?->number() }}</a></dd>
        @endif
    </dl>
</section>
<x-accounting::table caption="Các dòng hạch toán ({{ $entry->currency }})" :headers="['Tài khoản', 'Đối tượng', 'Diễn giải dòng', 'Nợ', 'Có']">
    @php([$debit, $credit] = [$zero, $zero])
    @foreach ($entry->lines as $line)
        @php([$debit, $credit] = [$debit->plus($money($line->debit)), $credit->plus($money($line->credit))])
        <tr>
            <td data-label="Tài khoản" class="min-w-48"><div><span class="font-semibold">{{ $line->account->code }}</span><br>{{ $line->account->name }}</div></td>
            <td data-label="Đối tượng"><div>{{ $line->partner_name ?: '—' }}</div></td>
            <td data-label="Diễn giải dòng" class="min-w-48"><div>{{ $line->description ?: '—' }}</div></td>
            <td data-label="Nợ" class="whitespace-nowrap text-right tabular-nums"><span>{{ $money($line->debit)->format() }}</span></td>
            <td data-label="Có" class="whitespace-nowrap text-right tabular-nums"><span>{{ $money($line->credit)->format() }}</span></td>
        </tr>
    @endforeach
    <tr class="bg-slate-50 font-semibold">
        <td data-label="Tổng cộng" colspan="3">Tổng cộng</td>
        <td data-label="Tổng Nợ" class="whitespace-nowrap text-right tabular-nums"><span>{{ $debit->format() }}</span></td>
        <td data-label="Tổng Có" class="whitespace-nowrap text-right tabular-nums"><span>{{ $credit->format() }}</span></td>
    </tr>
</x-accounting::table>

@if ($can['edit'] || $can['submit'] || $can['approve'] || $can['reject'] || ($can['reverse'] && Route::has('modules.accounting.entries.reverse')))
<section class="acc-panel mt-5" aria-labelledby="entry-actions-heading">
    <h2 id="entry-actions-heading" class="mb-4 text-base font-semibold text-slate-900">Thao tác</h2>
    <div class="flex flex-wrap items-center gap-3">
        @if ($can['edit'])
            <a class="acc-action inline-flex items-center gap-2" href="{{ route('modules.accounting.entries.edit', $entry) }}">
                <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5"><path d="m4 16-.8 4.8L8 20l11.5-11.5a2.1 2.1 0 0 0-3-3L5 17"/></svg>
                Sửa
            </a>
        @endif
        @if ($can['submit'])
            <form method="post" action="{{ route('modules.accounting.entries.submit', $entry) }}" onsubmit="return confirm('Gửi bút toán này để duyệt?')">
                @csrf
                <input type="hidden" name="version" value="{{ $entry->version }}">
                <button type="submit" class="acc-action">Gửi duyệt</button>
            </form>
        @endif
        @if ($can['approve'])
            <form method="post" action="{{ route('modules.accounting.entries.approve', $entry) }}" onsubmit="return confirm('Duyệt và ghi sổ bút toán này? Thao tác ghi sổ không thể hoàn tác.')">
                @csrf
                <input type="hidden" name="version" value="{{ $entry->version }}">
                <button type="submit" class="acc-action">Duyệt và ghi sổ</button>
            </form>
        @endif
    </div>
</section>
@foreach ([['reject', 'reject', 'Từ chối', 'Từ chối bút toán này?'], ['submit', 'cancel', 'Hủy bản nháp', 'Hủy bút toán này?']] as [$ability, $action, $label, $confirmation])
    @if ($can[$ability])
        <form method="post" action="{{ route("modules.accounting.entries.$action", $entry) }}" class="acc-panel mt-4 flex flex-wrap items-end gap-3 text-sm" onsubmit="return confirm('{{ $confirmation }}')">
            @csrf
            <input type="hidden" name="version" value="{{ $entry->version }}">
            <label class="min-w-64 grow font-medium text-slate-700">Lý do
                <input required name="reason" maxlength="500" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white p-2.5">
            </label>
            <button type="submit" class="rounded-lg border border-red-300 bg-white px-4 py-2.5 font-semibold text-red-800 hover:bg-red-50">{{ $label }}</button>
        </form>
    @endif
@endforeach
@if ($can['reverse'] && Route::has('modules.accounting.entries.reverse'))
    <form method="post" action="{{ route('modules.accounting.entries.reverse', $entry) }}" class="acc-panel mt-4 flex flex-wrap items-end gap-3 text-sm" onsubmit="return confirm('Lập bút toán đảo cho bút toán đã ghi sổ?')">
        @csrf
        <input type="hidden" name="idempotency_key" value="{{ Str::uuid() }}">
        <label class="font-medium text-slate-700">Ngày đảo
            <input required type="date" name="entry_date" value="{{ now()->toDateString() }}" class="mt-1 block rounded-lg border border-slate-300 bg-white p-2.5">
        </label>
        <label class="min-w-64 grow font-medium text-slate-700">Lý do đảo
            <input required name="reason" maxlength="500" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white p-2.5">
        </label>
        <button type="submit" class="acc-action">Lập bút toán đảo</button>
    </form>
@endif
@endif
</div>
@endsection
