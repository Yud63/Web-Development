@extends('accounting::layout')
@section('title', $entry->exists ? 'Sửa bút toán' : 'Lập bút toán')
@section('page')
<style>
.entry-form{min-width:0}
.entry-form .entry-line-label{display:none}
@media(max-width:800px){
    .entry-form .acc-scroll{overflow:visible}
    .entry-form .acc-scroll table{display:block;width:100%;min-width:0;border:0}
    .entry-form .acc-scroll caption{display:block;padding:0 0 12px}
    .entry-form .acc-scroll thead{display:none}
    .entry-form .acc-scroll tbody{display:grid;gap:12px}
    .entry-form .acc-scroll tbody tr{display:block;min-width:0;border:1px solid #dfe7f0;border-radius:12px;background:#fff;box-shadow:0 3px 12px #102a4c08}
    .entry-form .acc-scroll tbody td{display:block;width:100%;min-width:0;padding:10px 12px;border:0}
    .entry-form .acc-scroll tbody td+td{border-top:1px solid #e2e8f0}
    .entry-form .entry-line-label{display:block;margin-top:8px;color:#475569;font-size:12px;font-weight:600}
    .entry-form .entry-line-label:first-child{margin-top:0}
    .entry-form .acc-scroll input,.entry-form .acc-scroll select{box-sizing:border-box;width:100%;min-width:0}
    .entry-form .acc-scroll tbody td:last-child{padding-top:4px}
    .entry-form .acc-scroll [data-remove],.entry-form #add-line{width:100%;justify-content:center}
}
</style>
@php
    $plain = fn ($amount) => rtrim(rtrim((string) $amount, '0'), '.');
    $lines = old('lines', $entry->exists ? $entry->lines->map(fn ($line) => [
        'account_id' => $line->account_id, 'partner_type' => $line->partner_type, 'partner_name' => $line->partner_name,
        'description' => $line->description, 'debit' => $plain($line->debit), 'credit' => $plain($line->credit),
    ])->all() : []);
    $lines = array_pad(array_values(is_array($lines) ? $lines : []), 2, []);
    $locked = $entry->type === \Modules\Accounting\Enums\EntryType::Reversal;
    $input = 'mt-1 block w-full rounded-lg border border-slate-300 bg-white p-2.5 text-slate-900 focus:border-blue-600 focus:ring-2 focus:ring-blue-200';
@endphp
<div class="acc-head">
    <div>
        <h1>{{ $entry->exists ? 'Sửa bút toán' : 'Lập bút toán' }}</h1>
        <p class="mt-2 text-sm text-slate-600">Nhập chứng từ và các dòng hạch toán. Bản nháp có thể lưu trước khi cân đối.</p>
    </div>
    <a class="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 no-underline hover:bg-slate-50"
       href="{{ $entry->exists ? route('modules.accounting.entries.show', $entry) : route('modules.accounting.entries.index') }}">Quay lại</a>
</div>
<form method="post" action="{{ $entry->exists ? route('modules.accounting.entries.update', $entry) : route('modules.accounting.entries.store') }}" class="entry-form text-sm">
    @csrf
    @if ($entry->exists)
        @method('PUT')
        <input type="hidden" name="version" value="{{ $entry->version }}">
    @else
        <input type="hidden" name="unit_id" value="{{ $entry->unit_id }}">
        <input type="hidden" name="idempotency_key" value="{{ $key }}">
    @endif
    <section class="acc-panel mt-5" aria-labelledby="entry-details-heading">
        <div class="mb-4">
            <h2 id="entry-details-heading" class="text-base font-semibold text-slate-900">Thông tin chung</h2>
            <p class="mt-1 text-sm text-slate-600">Ngày hạch toán, chứng từ gốc và nội dung bút toán.</p>
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            @unless ($entry->exists)
                <label class="font-medium text-slate-700">Loại
                    <select name="type" class="{{ $input }}">
                        <option value="manual" @selected(old('type', 'manual') === 'manual')>Bút toán thường</option>
                        <option value="opening" @selected(old('type') === 'opening')>Số dư đầu kỳ (một lần cho mỗi đơn vị)</option>
                    </select>
                </label>
            @endunless
            <label class="font-medium text-slate-700">Ngày hạch toán
                <input required type="date" name="entry_date" value="{{ old('entry_date', $entry->entry_date?->toDateString() ?? now()->toDateString()) }}" class="{{ $input }}">
            </label>
            <label class="font-medium text-slate-700">Số chứng từ gốc
                <input required name="document_ref" maxlength="100" value="{{ old('document_ref', $entry->document_ref) }}" class="{{ $input }}">
            </label>
            <label class="font-medium text-slate-700">Ngày chứng từ gốc
                <input required type="date" name="document_date" value="{{ old('document_date', $entry->document_date?->toDateString()) }}" class="{{ $input }}">
            </label>
            <label class="font-medium text-slate-700 sm:col-span-2">Diễn giải
                <input required name="description" maxlength="500" value="{{ old('description', $entry->description) }}" class="{{ $input }}">
            </label>
        </div>
    </section>
    @if ($locked)
        <p class="acc-panel mt-4 border-l-4 border-blue-500 bg-blue-50 text-sm text-blue-900">Bút toán đảo giữ nguyên các dòng theo bút toán gốc. Bạn chỉ sửa được phần trên.</p>
    @endif
    <fieldset style="min-width:0" @if ($locked) hidden @endif>
        <section class="acc-panel mt-4" aria-labelledby="entry-lines-heading">
            <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h2 id="entry-lines-heading" class="text-base font-semibold text-slate-900">Chi tiết hạch toán</h2>
                    <p class="mt-1 text-sm text-slate-600">Mỗi dòng nhập số tiền ở một phía; không dùng dấu chấm phân cách hàng nghìn.</p>
                </div>
                <button type="button" id="add-line" class="acc-action inline-flex items-center gap-2">
                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5"><path d="M12 5v14M5 12h14"/></svg>
                    Thêm dòng
                </button>
            </div>
            <x-accounting::table caption="Các dòng Nợ và Có" :headers="['Tài khoản và diễn giải dòng', 'Đối tượng (bắt buộc với 131, 331)', 'Nợ', 'Có', 'Thao tác']">
                @foreach ($lines as $i => $line)
                    <tr data-line>
                        <td class="min-w-64">
                            <label class="entry-line-label" for="line-account-{{ $i }}">Tài khoản dòng {{ $i + 1 }}</label>
                            <select required id="line-account-{{ $i }}" name="lines[{{ $i }}][account_id]" aria-label="Tài khoản dòng {{ $i + 1 }}" class="{{ $input }}">
                                <option value="">Chọn tài khoản</option>
                                @foreach ($accounts as $account)
                                    <option value="{{ $account->id }}" @selected((int) ($line['account_id'] ?? 0) === $account->id)>{{ $account->code }} · {{ $account->name }}</option>
                                @endforeach
                            </select>
                            <label class="entry-line-label" for="line-description-{{ $i }}">Diễn giải dòng {{ $i + 1 }}</label>
                            <input id="line-description-{{ $i }}" name="lines[{{ $i }}][description]" aria-label="Diễn giải dòng {{ $i + 1 }}" placeholder="Diễn giải dòng (không bắt buộc)" maxlength="500" value="{{ $line['description'] ?? '' }}" class="{{ $input }}">
                        </td>
                        <td class="min-w-48">
                            <label class="entry-line-label" for="line-partner-type-{{ $i }}">Loại đối tượng dòng {{ $i + 1 }}</label>
                            <select id="line-partner-type-{{ $i }}" name="lines[{{ $i }}][partner_type]" aria-label="Loại đối tượng dòng {{ $i + 1 }}" class="{{ $input }}">
                                <option value="">Không có</option>
                                <option value="customer" @selected(($line['partner_type'] ?? '') === 'customer')>Khách hàng</option>
                                <option value="supplier" @selected(($line['partner_type'] ?? '') === 'supplier')>Nhà cung cấp</option>
                            </select>
                            <label class="entry-line-label" for="line-partner-name-{{ $i }}">Tên đối tượng dòng {{ $i + 1 }}</label>
                            <input id="line-partner-name-{{ $i }}" name="lines[{{ $i }}][partner_name]" aria-label="Tên đối tượng dòng {{ $i + 1 }}" placeholder="Tên đối tượng" maxlength="200" value="{{ $line['partner_name'] ?? '' }}" class="{{ $input }}">
                        </td>
                        <td class="min-w-28">
                            <label class="entry-line-label" for="line-debit-{{ $i }}">Nợ dòng {{ $i + 1 }}</label>
                            <input id="line-debit-{{ $i }}" name="lines[{{ $i }}][debit]" aria-label="Nợ dòng {{ $i + 1 }}" inputmode="decimal" autocomplete="off" placeholder="0.00" value="{{ $line['debit'] ?? '' }}" class="{{ $input }} text-right tabular-nums">
                        </td>
                        <td class="min-w-28">
                            <label class="entry-line-label" for="line-credit-{{ $i }}">Có dòng {{ $i + 1 }}</label>
                            <input id="line-credit-{{ $i }}" name="lines[{{ $i }}][credit]" aria-label="Có dòng {{ $i + 1 }}" inputmode="decimal" autocomplete="off" placeholder="0.00" value="{{ $line['credit'] ?? '' }}" class="{{ $input }} text-right tabular-nums">
                        </td>
                        <td data-label="Thao tác" class="whitespace-nowrap">
                            <button type="button" data-remove aria-label="Xóa dòng {{ $i + 1 }}" class="rounded-lg border border-red-200 px-3 py-2 font-semibold text-red-700 hover:bg-red-50 disabled:cursor-not-allowed disabled:opacity-50">Xóa</button>
                        </td>
                    </tr>
                @endforeach
            </x-accounting::table>
            <div class="mt-4 grid gap-3 sm:grid-cols-3" aria-label="Tổng tiền bút toán">
                <div class="rounded-xl border border-slate-200 bg-slate-50 p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Tổng Nợ</p>
                    <p id="debit-total" class="mt-1 text-lg font-bold tabular-nums text-slate-900" aria-live="polite">—</p>
                </div>
                <div class="rounded-xl border border-slate-200 bg-slate-50 p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Tổng Có</p>
                    <p id="credit-total" class="mt-1 text-lg font-bold tabular-nums text-slate-900" aria-live="polite">—</p>
                </div>
                <div class="rounded-xl border border-slate-200 bg-slate-50 p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Chênh lệch</p>
                    <p id="difference-total" class="mt-1 text-lg font-bold tabular-nums text-slate-900" aria-live="polite">—</p>
                </div>
            </div>
            <p id="balance" role="status" aria-live="polite" aria-atomic="true" class="mt-3 rounded-lg border px-4 py-3 font-semibold"></p>
        </section>
    </fieldset>
    <div class="mt-5 flex flex-wrap items-center gap-3">
        <button type="submit" class="acc-action inline-flex items-center gap-2">
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5"><path d="M5 3h12l4 4v14H3V3h2Zm2 0v6h10V3M7 21v-8h10v8"/></svg>
            Lưu bản nháp
        </button>
        <a class="rounded-lg border border-slate-300 bg-white px-4 py-2.5 font-semibold text-slate-700 no-underline hover:bg-slate-50"
           href="{{ $entry->exists ? route('modules.accounting.entries.show', $entry) : route('modules.accounting.entries.index') }}">Quay lại</a>
    </div>
</form>
<script>
(() => {
    const body = document.querySelector('[data-line]').parentElement;
    const balance = document.getElementById('balance');
    const debitTotal = document.getElementById('debit-total');
    const creditTotal = document.getElementById('credit-total');
    const differenceTotal = document.getElementById('difference-total');
    const moneyPattern = /^\d{1,16}(?:\.\d{1,2})?$/;

    const parseMoney = (raw) => {
        if (raw === '') return { valid: true, present: false, cents: 0n };
        if (!moneyPattern.test(raw)) return { valid: false, present: true, cents: null };
        const [whole, fraction = ''] = raw.split('.');
        return { valid: true, present: true, cents: BigInt(whole) * 100n + BigInt(fraction.padEnd(2, '0')) };
    };
    const formatMoney = (cents) => `${(cents / 100n).toLocaleString('vi-VN')},${(cents % 100n).toString().padStart(2, '0')}`;
    const rows = () => [...body.querySelectorAll('[data-line]')];
    const reindex = () => {
        const currentRows = rows();
        currentRows.forEach((row, index) => {
            row.querySelectorAll('[name]').forEach((input) => {
                input.name = input.name.replace(/^lines\[\d+\]/, `lines[${index}]`);
                if (input.id) input.id = input.id.replace(/-\d+$/, `-${index}`);
                if (input.getAttribute('aria-label')) input.setAttribute('aria-label', input.getAttribute('aria-label').replace(/ dòng \d+$/, ` dòng ${index + 1}`));
            });
            row.querySelectorAll('label[for]').forEach((label) => {
                label.htmlFor = label.htmlFor.replace(/-\d+$/, `-${index}`);
                const control = row.querySelector(`[id="${label.htmlFor}"]`);
                if (control?.getAttribute('aria-label')) label.textContent = control.getAttribute('aria-label');
            });
            const remove = row.querySelector('[data-remove]');
            remove.setAttribute('aria-label', `Xóa dòng ${index + 1}`);
            remove.disabled = currentRows.length <= 2;
        });
    };
    const show = () => {
        let debit = 0n;
        let credit = 0n;
        let invalid = false;
        let hasAmount = false;
        let validLines = true;
        rows().forEach((row) => {
            const debitInput = row.querySelector('[name$="[debit]"]');
            const creditInput = row.querySelector('[name$="[credit]"]');
            const lineDebit = parseMoney(debitInput.value);
            const lineCredit = parseMoney(creditInput.value);
            if (lineDebit.valid) debitInput.removeAttribute('aria-invalid');
            else debitInput.setAttribute('aria-invalid', 'true');
            if (lineCredit.valid) creditInput.removeAttribute('aria-invalid');
            else creditInput.setAttribute('aria-invalid', 'true');
            if (!lineDebit.valid || !lineCredit.valid) {
                invalid = true;
                validLines = false;
                return;
            }
            debit += lineDebit.cents;
            credit += lineCredit.cents;
            hasAmount = hasAmount || lineDebit.present || lineCredit.present;
            if ((lineDebit.cents > 0n) === (lineCredit.cents > 0n)) validLines = false;
        });

        debitTotal.textContent = invalid ? '—' : formatMoney(debit);
        creditTotal.textContent = invalid ? '—' : formatMoney(credit);
        differenceTotal.textContent = invalid ? '—' : formatMoney(debit >= credit ? debit - credit : credit - debit);

        let state;
        if (invalid) {
            state = ['Định dạng số tiền không hợp lệ. Dùng tối đa 2 số lẻ, không có dấu phân cách hàng nghìn.', 'border-red-300 bg-red-50 text-red-900'];
        } else if (!hasAmount) {
            state = ['Chưa nhập số tiền; chưa thể xác nhận cân đối.', 'border-amber-300 bg-amber-50 text-amber-900'];
        } else if (!validLines) {
            state = ['Hoàn thiện mỗi dòng với số tiền Nợ hoặc Có ở một phía.', 'border-amber-300 bg-amber-50 text-amber-900'];
        } else if (debit === credit) {
            state = ['Cân đối: tổng Nợ bằng tổng Có.', 'border-emerald-300 bg-emerald-50 text-emerald-900'];
        } else {
            state = [`Mất cân đối: chênh lệch ${formatMoney(debit >= credit ? debit - credit : credit - debit)}.`, 'border-red-300 bg-red-50 text-red-900'];
        }
        balance.textContent = state[0];
        balance.className = `mt-3 rounded-lg border px-4 py-3 font-semibold ${state[1]}`;
    };

    document.getElementById('add-line').addEventListener('click', () => {
        const row = rows()[rows().length - 1].cloneNode(true);
        row.querySelectorAll('[name]').forEach((input) => {
            if (input.tagName === 'SELECT') input.selectedIndex = 0;
            else input.value = '';
            input.removeAttribute('aria-invalid');
        });
        body.append(row);
        reindex();
        show();
        row.querySelector('select')?.focus();
    });
    body.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) return;
        const remove = event.target.closest('[data-remove]');
        if (!remove || rows().length <= 2) return;
        remove.closest('[data-line]').remove();
        reindex();
        show();
    });
    body.addEventListener('input', show);
    reindex();
    show();
})();
</script>
@endsection
