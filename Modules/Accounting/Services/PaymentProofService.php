<?php

namespace Modules\Accounting\Services;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Accounting\Enums\AccountingPermission;
use Modules\Accounting\Enums\EntryType;
use Modules\Accounting\Enums\PaymentStatus;
use Modules\Accounting\Exceptions\AccountingException;
use Modules\Accounting\Models\Payment;
use Modules\Accounting\Models\PaymentProof;

/** Xác nhận đã chi (ACC-MF-03 bước 5): lưu bằng chứng, ghi sổ Nợ 331 / Có 112, bàn giao Invoicing phân bổ. */
final class PaymentProofService
{
    public function __construct(
        private PaymentService $payments,
        private Periods $periods,
        private EntryService $entries,
        private PostingService $postings,
        private Outbox $outbox,
    ) {}

    /** Cả bằng chứng, bút toán và thông điệp cho Invoicing nằm trong một transaction: có đủ hoặc không có gì. */
    public function confirm(User $user, string $id, int $version, string $bankReference, string $paidDate): Payment
    {
        $bankReference = Str::upper(trim($bankReference)); // "ft001 " và "FT001" là một mã.
        if ($bankReference === '') {
            throw new AccountingException('payment_invalid', 'Phải nhập mã giao dịch ngân hàng.');
        }
        try {
            return DB::transaction(function () use ($user, $id, $version, $bankReference, $paidDate): Payment {
                $unit = Payment::visibleTo($user)->with('unit')->findOrFail($id)->unit;
                if ($paidDate > now($unit->timezone)->toDateString()) {
                    throw new AccountingException('payment_invalid', 'Ngày chi không được ở tương lai.');
                }
                // Khóa kỳ trước, đề nghị chi sau: đúng "Thứ tự khóa dòng" trong ERD.md.
                $this->periods->forPosting($unit->id, $paidDate);
                $payment = $this->payments->lock($user, $id, $version, AccountingPermission::CreatePayments, [PaymentStatus::AwaitingPayment]);
                $entry = $this->entries->create($user, $payment->unit_id, [
                    'entry_date' => $paidDate, 'description' => $payment->description, 'document_ref' => $payment->document_ref,
                    'document_date' => $payment->document_date->toDateString(), 'lines' => $this->lines($payment, $bankReference),
                ], 'payment-'.$payment->id, EntryType::Payment);
                PaymentProof::create(['payment_request_id' => $payment->id, 'pay_account_id' => $payment->pay_account_id,
                    'bank_reference' => $bankReference, 'paid_date' => $paidDate, 'amount' => $payment->amount,
                    'entry_id' => $entry->id, 'confirmed_by' => $user->id]);
                $posting = $this->postings->postPayment($user, $entry, $payment->approved_by);
                $this->outbox->enqueue('payment.evidence_confirmed', ['unit_id' => $payment->unit_id, 'payment_id' => $payment->id,
                    'bank_reference' => $bankReference, 'paid_date' => $paidDate, 'entry_no' => $posting->number(), 'currency' => $payment->currency,
                    'items' => $payment->items->map(fn ($line) => ['source_type' => $line->openItem->postingRequest->source_type->value,
                        'source_id' => $line->openItem->postingRequest->source_id, 'amount' => $line->amount])->all()]);

                return $this->payments->move($user, $payment, PaymentStatus::Paid, 'paid');
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw new AccountingException('duplicate_proof', "Mã giao dịch $bankReference đã dùng cho một đề nghị chi khác.");
        }
    }

    /** Nợ 331 theo từng hóa đơn, Có 112 một dòng tổng. */
    private function lines(Payment $payment, string $bankReference): array
    {
        $lines = $payment->items->load('openItem.postingRequest')->map(fn ($line) => [
            'account_id' => $line->openItem->account_id, 'debit' => $line->amount, 'credit' => '0', 'partner_type' => 'supplier',
            'partner_ref' => $payment->partner_ref, 'partner_name' => $payment->partner_name,
            'description' => "Trả hóa đơn {$line->openItem->document_ref}",
        ])->all();
        $lines[] = ['account_id' => $payment->pay_account_id, 'debit' => '0', 'credit' => $payment->amount,
            'description' => "Giao dịch $bankReference"];

        return $lines;
    }
}
