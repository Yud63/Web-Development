<?php

namespace Modules\Accounting\Services;

use Illuminate\Support\Facades\DB;
use Modules\Accounting\Enums\PaymentStatus;
use Modules\Accounting\Exceptions\AccountingException;
use Modules\Accounting\Models\Currency;
use Modules\Accounting\Models\Payment;
use Modules\Accounting\Support\Money;

/**
 * Invoicing gọi vào đây sau khi phân bổ tiền vào hóa đơn (docs/design/API.md).
 * Đây là chỗ duy nhất làm số nợ giảm. Khi Invoicing chưa có code thì không ai gọi, đề nghị chi giữ ở "Đã chi".
 */
final class AllocationService
{
    public function __construct(private OpenItems $openItems, private Audit $audit) {}

    /**
     * Thông điệp allocation.confirmed: payment_id, items[] = [source_id, amount].
     * Gửi lại nhiều lần chỉ giảm nợ một lần (ACC-AC-03).
     */
    public function confirm(array $message): Payment
    {
        return DB::transaction(function () use ($message): Payment {
            $payment = Payment::query()->lockForUpdate()->findOrFail($message['payment_id'] ?? '');
            if ($payment->status === PaymentStatus::Allocated) {
                return $payment;
            }
            $this->assertPaid($payment);
            $payment->load('items.openItem.postingRequest');
            $currency = Currency::query()->findOrFail($payment->currency);
            $sent = collect($message['items'] ?? [])->mapWithKeys(fn ($row) => [$row['source_id'] => Money::of($row['amount'], $currency)]);
            $items = $this->openItems->lock($payment->items->pluck('open_item_id')->all());
            if ($sent->count() !== $payment->items->count()) {
                throw new AccountingException('allocation_mismatch', 'Số hóa đơn Invoicing phân bổ khác với đề nghị chi.');
            }
            foreach ($payment->items as $line) {
                $amount = Money::of($line->amount, $currency);
                if (! $sent->get($line->openItem->postingRequest->source_id)?->equals($amount)) {
                    throw new AccountingException('allocation_mismatch', "Số tiền phân bổ cho {$line->openItem->document_ref} khác với đề nghị chi.");
                }
                $this->openItems->settle($items[$line->open_item_id], $amount);
            }
            $payment->update(['status' => PaymentStatus::Allocated, 'version' => $payment->version + 1]);
            $this->audit->record($payment->unit_id, null, 'payment', $payment->id, 'allocated', PaymentStatus::Paid->value, PaymentStatus::Allocated->value);

            return $payment;
        }, 3);
    }

    /** Thông điệp allocation.rejected: giữ ở "Đã chi", ghi lý do để kế toán xử lý với Invoicing. */
    public function reject(array $message): Payment
    {
        return DB::transaction(function () use ($message): Payment {
            $payment = Payment::query()->lockForUpdate()->findOrFail($message['payment_id'] ?? '');
            $this->assertPaid($payment);
            $this->audit->record($payment->unit_id, null, 'payment', $payment->id, 'allocation_rejected',
                $payment->status->value, $payment->status->value, trim($message['reason'] ?? '') ?: 'Invoicing không ghi lý do.');

            return $payment;
        });
    }

    private function assertPaid(Payment $payment): void
    {
        if ($payment->status !== PaymentStatus::Paid) {
            throw new AccountingException('invalid_transition', 'Chỉ phân bổ được đề nghị chi đã chi.');
        }
    }
}
