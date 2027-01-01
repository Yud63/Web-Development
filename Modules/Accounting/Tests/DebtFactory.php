<?php

namespace Modules\Accounting\Tests;

use Illuminate\Support\Str;
use Modules\Accounting\Enums\DebtDirection;
use Modules\Accounting\Enums\InvoiceType;
use Modules\Accounting\Enums\PaymentStatus;
use Modules\Accounting\Models\OpenItem;
use Modules\Accounting\Models\Payment;
use Modules\Accounting\Models\PostingRequest;
use Modules\Accounting\Services\AccountMappings;

/**
 * Dữ liệu thử cho Giai đoạn 3. Tạo thẳng khoản nợ và đề nghị chi ở trạng thái cần có,
 * nên mỗi phần kiểm thử được mà không phải chờ phần khác.
 */
final class DebtFactory
{
    public EntryFactory $f;

    public function __construct(public Harness $t, string $code = 'T-CN')
    {
        $this->f = new EntryFactory($t, $code);
        app(AccountMappings::class)->loadDefaults($this->f->unit->id);
    }

    /** Thông điệp invoice.posting_requested đúng mẫu: 1.000.000 trước thuế, 100.000 thuế. */
    public function message(array $override = [], InvoiceType $type = InvoiceType::PurchaseGoods): array
    {
        return $override + [
            'event_id' => (string) Str::uuid(), 'source_module' => 'Invoicing', 'source_type' => $type->value,
            'source_id' => 'HD-'.Str::random(8), 'source_version' => 1, 'occurred_at' => '2026-03-10T08:00:00+07:00',
            'unit_id' => $this->f->unit->id, 'document_ref' => 'HD-0001', 'document_date' => '2026-03-10',
            'due_date' => '2026-04-10', 'partner_ref' => 'NCC-A', 'partner_name' => 'Công ty A', 'currency' => 'VND',
            'lines' => [['description' => 'Hàng hóa', 'net' => '1000000', 'tax' => '100000']], 'total' => '1100000',
        ];
    }

    /** Khoản nợ có sẵn, coi như hóa đơn đã ghi sổ. */
    public function item(string $amount = '1100000', array $override = []): OpenItem
    {
        $type = ($override['direction'] ?? DebtDirection::Payable) === DebtDirection::Payable ? InvoiceType::PurchaseGoods : InvoiceType::Sale;
        $message = $this->message(['document_ref' => $override['document_ref'] ?? 'HD-0001'], $type);
        $request = PostingRequest::create(array_intersect_key($message, array_flip(['event_id', 'source_module', 'source_type', 'source_id', 'source_version']))
            + ['unit_id' => $this->f->unit->id, 'payload' => $message, 'payload_hash' => str_repeat('0', 64), 'status' => 'posted']);

        return OpenItem::create($override + ['unit_id' => $this->f->unit->id, 'posting_request_id' => $request->id,
            'account_id' => $this->f->account($type === InvoiceType::Sale ? '131' : '331'), 'direction' => $type->direction(),
            'partner_ref' => 'NCC-A', 'partner_name' => 'Công ty A', 'document_ref' => 'HD-0001', 'document_date' => '2026-03-10',
            'due_date' => '2026-04-10', 'currency' => 'VND', 'original_amount' => $amount, 'open_amount' => $amount])->fresh();
    }

    /** Dữ liệu nhập hợp lệ của một đề nghị chi: $lines = [[khoản nợ, số tiền], ...]. */
    public function paymentData(array $lines, array $override = []): array
    {
        return $override + [
            'beneficiary_name' => 'Công ty A', 'beneficiary_bank' => 'Ngân hàng mẫu', 'beneficiary_account' => '0123456789',
            'pay_account_id' => $this->f->account('112'), 'document_ref' => 'DNC-01', 'document_date' => '2026-03-15',
            'description' => 'Trả tiền hàng',
            'items' => array_map(fn (array $line) => ['open_item_id' => $line[0]->id, 'amount' => $line[1]], $lines),
        ];
    }

    /** Ghi thẳng vào database, không qua service. Từ Chờ chi trở đi thì đã giữ chỗ số nợ. */
    public function payment(PaymentStatus $status, array $lines, array $override = []): Payment
    {
        $data = $this->paymentData($lines);
        unset($data['items']);
        $approved = in_array($status, [PaymentStatus::AwaitingPayment, PaymentStatus::Paid], true);
        $payment = Payment::create($override + $data + ['unit_id' => $this->f->unit->id, 'partner_ref' => 'NCC-A',
            'partner_name' => 'Công ty A', 'currency' => 'VND', 'amount' => (string) array_sum(array_map(fn ($line) => (int) $line[1], $lines)),
            'status' => $status, 'created_by' => $this->f->staff->id, 'idempotency_key' => (string) Str::uuid(),
            'request_hash' => str_repeat('0', 64), 'approved_by' => $approved ? $this->f->chief->id : null, 'approved_at' => $approved ? now() : null]);
        foreach ($lines as [$item, $amount]) {
            $payment->items()->create(['open_item_id' => $item->id, 'amount' => $amount]);
            if ($approved) {
                $item->increment('reserved_amount', (int) $amount);
            }
        }

        return $payment->fresh();
    }
}
