<?php

use Illuminate\Support\Facades\Event;
use Modules\Accounting\Contracts\OutboxTransport;
use Modules\Accounting\Enums\EntryStatus;
use Modules\Accounting\Enums\OpenItemStatus;
use Modules\Accounting\Enums\OutboxStatus;
use Modules\Accounting\Enums\PaymentStatus as Status;
use Modules\Accounting\Jobs\DispatchOutboxEvent;
use Modules\Accounting\Models\AuditLog;
use Modules\Accounting\Models\Entry;
use Modules\Accounting\Models\OutboxMessage;
use Modules\Accounting\Models\Payment;
use Modules\Accounting\Models\PaymentProof;
use Modules\Accounting\Services\AllocationService;
use Modules\Accounting\Services\PaymentProofService;
use Modules\Accounting\Services\ReversalService;
use Modules\Accounting\Tests\DebtFactory;
use Modules\Accounting\Tests\Harness;

/** ACC-CHG-03, Phần 4: xác nhận đã chi, trao đổi với Invoicing (ACC-MF-03 bước 5, ACC-AC-03). */
$confirm = fn (DebtFactory $d, Payment $payment, string $ref = 'FT001', string $date = '2026-03-16', $user = null) => app(PaymentProofService::class)
    ->confirm($user ?? $d->f->staff, $payment->id, $payment->version, $ref, $date);
/** Giả lập Invoicing trả lời; chỉ dùng trong kiểm thử hợp đồng. */
$reply = fn (Payment $payment, ?string $amount = null): array => ['payment_id' => $payment->id, 'items' => $payment->items->load('openItem.postingRequest')
    ->map(fn ($line) => ['source_id' => $line->openItem->postingRequest->source_id, 'amount' => $amount ?? $line->amount])->all()];
$message = fn (Payment $payment) => OutboxMessage::where('topic', 'payment.evidence_confirmed')->get()->sole(fn ($m) => $m->payload['payment_id'] === $payment->id);

return [
    '01 xác nhận đã chi thì ghi sổ ngay Nợ 331 / Có 112' => function (Harness $t) use ($confirm, $message) {
        $d = new DebtFactory($t);
        [$a, $b] = [$d->item('1100000'), $d->item('300000')];
        $payment = $confirm($d, $d->payment(Status::AwaitingPayment, [[$a, '600000'], [$b, '300000']]));
        $entry = $payment->proof->entry->load(['lines.account', 'posting']);
        $t->check($payment->status === Status::Paid && $entry->status === EntryStatus::Posted, 'đã chi, đã ghi sổ');
        $lines = $entry->lines->map(fn ($l) => [$l->account->code, (int) $l->debit, (int) $l->credit])->sort()->values()->all();
        $t->check($lines == [['112', 0, 900000], ['331', 300000, 0], ['331', 600000, 0]], 'đúng dòng hạch toán');
        $t->check($entry->posting->posted_by === $d->f->chief->id, 'người duyệt là người duyệt chi');
        $t->check($a->fresh()->money('open_amount')->format() === '1.100.000', 'nợ chưa giảm khi Invoicing chưa phân bổ');
        $t->check(count($message($payment)->payload['items']) === 2, 'có thông điệp cho Invoicing');
    },

    '02 một mã giao dịch không dùng được hai lần' => function (Harness $t) use ($confirm) {
        $d = new DebtFactory($t);
        $item = $d->item();
        [$a, $b] = [$d->payment(Status::AwaitingPayment, [[$item, '1000']]), $d->payment(Status::AwaitingPayment, [[$item, '1000']])];
        $confirm($d, $a, 'FT001');
        $d->f->fails('duplicate_proof', fn () => $confirm($d, $b, ' ft001 '), 'trùng mã, khác kiểu chữ');
        $t->check($b->fresh()->status === Status::AwaitingPayment && Entry::where('unit_id', $d->f->unit->id)->count() === 1, 'không ghi dở');
        $t->check($confirm($d, $b, 'FT002')->status === Status::Paid, 'mã khác thì được');
    },

    '03 chưa có mã giao dịch thì vẫn chờ chi' => function (Harness $t) use ($confirm) {
        $d = new DebtFactory($t);
        $payment = $d->payment(Status::AwaitingPayment, [[$d->item(), '1000']]);
        $d->f->fails('payment_invalid', fn () => $confirm($d, $payment, '  '), 'mã trống');
        $d->f->fails('payment_invalid', fn () => $confirm($d, $payment, 'FT001', now()->addDays(3)->toDateString()), 'ngày tương lai');
        $d->f->closePeriod(3);
        $d->f->fails('period_closed', fn () => $confirm($d, $payment), 'kỳ khóa');
        $t->check($payment->fresh()->status === Status::AwaitingPayment && PaymentProof::where('payment_request_id', $payment->id)->doesntExist(), 'vẫn chờ chi');
    },

    '04 chưa duyệt, đã chi, sai quyền thì không xác nhận được' => function (Harness $t) use ($confirm) {
        $d = new DebtFactory($t);
        $other = new DebtFactory($t, 'T-KHAC');
        $item = $d->item();
        $d->f->fails('invalid_transition', fn () => $confirm($d, $d->payment(Status::Submitted, [[$item, '1']])), 'chưa duyệt');
        $payment = $d->payment(Status::AwaitingPayment, [[$item, '1']]);
        $t->denied(403, fn () => $confirm($d, $payment, user: $d->f->controller), 'kiểm soát viên');
        $t->denied(404, fn () => $confirm($d, $payment, user: $other->f->staff), 'đơn vị khác');
        $paid = $confirm($d, $payment);
        $d->f->fails('invalid_transition', fn () => $confirm($d, $paid, 'FT009'), 'xác nhận lần hai');
    },

    '05 Invoicing xác nhận ba lần, nợ chỉ giảm một lần' => function (Harness $t) use ($confirm, $reply) {
        $d = new DebtFactory($t);
        $item = $d->item('1100000');
        $payment = $confirm($d, $d->payment(Status::AwaitingPayment, [[$item, '600000']]));
        foreach ([1, 2, 3] as $time) {
            $t->check(app(AllocationService::class)->confirm($reply($payment))->status === Status::Allocated, "lần $time");
        }
        $item->refresh();
        $t->check($item->money('open_amount')->format() === '500.000' && $item->available()->format() === '500.000' && $item->status === OpenItemStatus::Partial, 'còn nợ 500.000');
    },

    '06 Invoicing báo sai số tiền hoặc từ chối thì nợ không đổi' => function (Harness $t) use ($confirm, $reply) {
        $d = new DebtFactory($t);
        $item = $d->item('1100000');
        $waiting = $d->payment(Status::AwaitingPayment, [[$item, '600000']]);
        $d->f->fails('invalid_transition', fn () => app(AllocationService::class)->confirm($reply($waiting)), 'chưa chi mà phân bổ');
        $payment = $confirm($d, $waiting);
        $d->f->fails('allocation_mismatch', fn () => app(AllocationService::class)->confirm($reply($payment, '599999')), 'lệch 1 đồng');
        app(AllocationService::class)->reject(['payment_id' => $payment->id, 'reason' => 'Hóa đơn đã khóa']);
        $t->check($payment->fresh()->status === Status::Paid && $item->fresh()->money('open_amount')->format() === '1.100.000', 'giữ ở Đã chi');
        $t->check(AuditLog::where('subject_id', $payment->id)->where('event', 'allocation_rejected')->value('reason') === 'Hóa đơn đã khóa', 'lưu lý do');
    },

    '07 Invoicing chưa có code: thông điệp giữ chờ, có code thì gửi được' => function (Harness $t) use ($confirm, $message) {
        $d = new DebtFactory($t);
        $payment = $confirm($d, $d->payment(Status::AwaitingPayment, [[$d->item(), '1000']]));
        $row = $message($payment);
        $send = fn () => (new DispatchOutboxEvent($row->id, false))->handle(app(OutboxTransport::class));
        foreach (range(1, 4) as $ignored) {
            $send();
        }
        $t->check($row->fresh()->status === OutboxStatus::Pending && $row->fresh()->attempts === 0, 'vẫn chờ, không báo thành công');
        $received = [];
        Event::listen('accounting.payment.evidence_confirmed', function (array $payload, string $eventId) use (&$received): void {
            $received[] = $payload['payment_id'];
        });
        try {
            $send();
            $send();
        } finally {
            Event::forget('accounting.payment.evidence_confirmed');
        }
        $t->check($received === [$payment->id] && $row->fresh()->status === OutboxStatus::Sent, 'gửi đúng một lần');
    },

    '08 không đảo bút toán chi' => function (Harness $t) use ($confirm) {
        $d = new DebtFactory($t);
        $payment = $confirm($d, $d->payment(Status::AwaitingPayment, [[$d->item(), '1000']]));
        $d->f->fails('not_reversible', fn () => app(ReversalService::class)->create($d->f->staff, $payment->proof->entry_id, '2026-03-17', 'thử', 'k'), 'đảo bút toán chi');
    },

    '09 xác nhận qua web, lỗi thì hiện thông báo' => function (Harness $t) {
        session()->flush();
        $d = new DebtFactory($t);
        $payment = $d->payment(Status::AwaitingPayment, [[$d->item(), '1000']]);
        $send = fn (array $data) => $t->request($d->f->staff, "/modules/accounting/payments/{$payment->id}/proof", 'POST', $data);
        $send(['version' => 9, 'bank_reference' => 'FT001', 'paid_date' => '2026-03-16']);
        $t->check(session('accounting_error')['code'] === 'version_conflict', 'version cũ');
        $send(['version' => 1, 'bank_reference' => 'FT001', 'paid_date' => '2026-03-16']);
        $t->check($payment->fresh()->status === Status::Paid, 'đã chi');
    },
];
