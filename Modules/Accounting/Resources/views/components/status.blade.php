{{-- <x-accounting::status value="draft" />. Nhãn theo docs/design/STATES.md; nhận chuỗi hoặc PHP Enum. --}}
@props(['value'])
@php
    $key = $value instanceof \BackedEnum ? $value->value : (string) $value;
    [$label, $tone] = [
        // Chung cho bút toán và đề nghị chi
        'draft' => ['Nháp', 'gray'], 'submitted' => ['Chờ duyệt', 'amber'], 'posted' => ['Đã ghi sổ', 'green'],
        'rejected' => ['Từ chối', 'red'], 'cancelled' => ['Đã hủy', 'gray'],
        'awaiting_payment' => ['Chờ chi', 'amber'], 'paid' => ['Đã chi', 'green'], 'allocated' => ['Đã phân bổ', 'green'],
        // Kỳ kế toán, sao kê
        'open' => ['Đang mở', 'green'], 'reconciling' => ['Đang đối soát', 'amber'], 'closed' => ['Đã khóa', 'gray'],
        'imported' => ['Đã nhập', 'gray'], 'finalized' => ['Đã chốt', 'green'],
        // Yêu cầu hạch toán
        'received' => ['Đã nhận', 'gray'], 'held' => ['Đang treo', 'red'], 'drafted' => ['Đã tạo bút toán', 'amber'],
        'needs_adjustment' => ['Cần điều chỉnh', 'red'],
        // Đối soát
        'unmatched' => ['Chưa ghép', 'gray'], 'partial' => ['Một phần', 'amber'], 'matched' => ['Đã ghép', 'green'],
        'needs_review' => ['Cần xem lại', 'red'], 'proposed' => ['Đề xuất', 'amber'], 'confirmed' => ['Đã xác nhận', 'green'],
        'undone' => ['Đã bỏ ghép', 'gray'],
        // Công nợ
        'settled' => ['Đã trả hết', 'green'], 'reversed' => ['Đã đảo', 'gray'],
    ][$key] ?? [$key, 'gray'];
    $class = [
        'gray' => 'bg-slate-100 text-slate-700', 'amber' => 'bg-amber-100 text-amber-900',
        'green' => 'bg-green-100 text-green-900', 'red' => 'bg-red-100 text-red-900',
    ][$tone];
@endphp
<span {{ $attributes->class(['inline-block rounded-full px-3 py-1 text-xs font-semibold', $class]) }}>{{ $label }}</span>
