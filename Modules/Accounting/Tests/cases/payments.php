<?php

use Modules\Accounting\Enums\DebtDirection;
use Modules\Accounting\Enums\PaymentStatus as Status;
use Modules\Accounting\Models\AuditLog;
use Modules\Accounting\Models\Payment;
use Modules\Accounting\Models\UnitMember;
use Modules\Accounting\Services\PaymentService;
use Modules\Accounting\Tests\DebtFactory;
use Modules\Accounting\Tests\Harness;

/** ACC-CHG-03, Phần 3: đề nghị chi (ACC-MF-03 bước 1 đến 4, ACC-RQ-CORE-03). */
$service = fn (): PaymentService => app(PaymentService::class);

return [
    '01 lập, gửi, duyệt: giữ chỗ đúng số nợ' => function (Harness $t) use ($service) {
        $d = new DebtFactory($t);
        $item = $d->item('1100000');
        $payment = $service()->create($d->f->staff, $d->f->unit->id, $d->paymentData([[$item, '600000']]), 'k1');
        $t->check($payment->amount === '600000.0000' && $payment->partner_ref === 'NCC-A', 'tổng và nhà cung cấp do máy tính ra');
        $service()->submit($d->f->staff, $payment->id, 1);
        $t->check($item->fresh()->available()->format() === '1.100.000', 'gửi duyệt chưa giữ chỗ');
        $payment = $service()->approve($d->f->chief, $payment->id, 2);
        $t->check($payment->status === Status::AwaitingPayment && $payment->approved_by === $d->f->chief->id, 'chờ chi');
        $t->check($item->fresh()->available()->format() === '500.000' && $item->fresh()->money('open_amount')->format() === '1.100.000', 'giữ chỗ, nợ chưa giảm');
        $t->check(AuditLog::where('subject_id', $payment->id)->pluck('event')->all() === ['created', 'submitted', 'approved'], 'có nhật ký');
    },

    '02 hai đề nghị cho cùng phần nợ: chỉ một được duyệt' => function (Harness $t) use ($service) {
        $d = new DebtFactory($t);
        $item = $d->item('1100000');
        [$a, $b] = [$d->payment(Status::Submitted, [[$item, '1100000']]), $d->payment(Status::Submitted, [[$item, '1100000']])];
        $service()->approve($d->f->chief, $a->id, 1);
        $d->f->fails('exceeds_open_amount', fn () => $service()->approve($d->f->chief2, $b->id, 1), 'người thứ hai');
        $t->check($b->fresh()->status === Status::Submitted && $item->fresh()->money('reserved_amount')->format() === '1.100.000', 'không giữ chỗ vượt nợ');
    },

    '03 trả vượt nợ bị chặn từ lúc gửi duyệt' => function (Harness $t) use ($service) {
        $d = new DebtFactory($t);
        $payment = $service()->create($d->f->staff, $d->f->unit->id, $d->paymentData([[$d->item('1100000'), '1100001']]), 'k1');
        $d->f->fails('exceeds_open_amount', fn () => $service()->submit($d->f->staff, $payment->id, 1), 'vượt 1 đồng');
    },

    '04 trả nhiều hóa đơn cùng nhà cung cấp, một dòng lỗi thì không giữ chỗ dòng nào' => function (Harness $t) use ($service) {
        $d = new DebtFactory($t);
        [$a, $b] = [$d->item('500000'), $d->item('300000')];
        $ok = $d->payment(Status::Submitted, [[$a, '200000'], [$b, '300000']]);
        $bad = $d->payment(Status::Submitted, [[$a, '100000'], [$b, '1']]);
        $t->check($service()->approve($d->f->chief, $ok->id, 1)->status === Status::AwaitingPayment, 'duyệt được');
        $d->f->fails('exceeds_open_amount', fn () => $service()->approve($d->f->chief, $bad->id, 1), 'hóa đơn B đã hết');
        $t->check($a->fresh()->money('reserved_amount')->format() === '200.000', 'hóa đơn A không bị giữ thêm');
    },

    '05 không tự duyệt, vượt hạn mức bị chặn' => function (Harness $t) use ($service) {
        $d = new DebtFactory($t);
        $item = $d->item();
        foreach ([$d->f->chief, $t->user(superAdmin: true)] as $user) {
            $own = $d->payment(Status::Submitted, [[$item, '1000']], ['created_by' => $user->id]);
            $d->f->fails('self_approval', fn () => $service()->approve($user, $own->id, 1), 'tự duyệt');
        }
        $payment = $d->payment(Status::Submitted, [[$item, '500000']]);
        UnitMember::where('user_id', $d->f->chief->id)->update(['approval_limit' => '499999']);
        $d->f->fails('exceeds_limit', fn () => $service()->approve($d->f->chief, $payment->id, 1), 'vượt hạn mức');
        $t->check($service()->approve($d->f->chief2, $payment->id, 1)->exists, 'người không giới hạn duyệt được');
    },

    '06 từ chối có lý do, sửa rồi gửi lại được' => function (Harness $t) use ($service) {
        $d = new DebtFactory($t);
        $item = $d->item();
        $id = $d->payment(Status::Submitted, [[$item, '1000']])->id;
        $d->f->fails('reason_required', fn () => $service()->reject($d->f->chief, $id, 1, ' '), 'thiếu lý do');
        $service()->reject($d->f->chief, $id, 1, 'Sai số tài khoản');
        $payment = $service()->update($d->f->staff, $id, 2, $d->paymentData([[$item, '2000']], ['beneficiary_account' => '999']));
        $t->check($payment->status === Status::Draft && $payment->amount === '2000.0000' && $payment->items->count() === 1, 'trở lại nháp');
        $t->check($service()->submit($d->f->staff, $id, 3)->status === Status::Submitted, 'gửi lại');
    },

    '07 hủy khi chờ chi: chỉ Kế toán trưởng, trả lại chỗ' => function (Harness $t) use ($service) {
        $d = new DebtFactory($t);
        $item = $d->item('1100000');
        $id = $d->payment(Status::AwaitingPayment, [[$item, '1100000']])->id;
        $t->denied(403, fn () => $service()->cancel($d->f->staff, $id, 1, 'x'), 'kế toán viên');
        $service()->cancel($d->f->chief, $id, 1, 'Ngân hàng trả lại');
        $t->check($item->fresh()->available()->format() === '1.100.000', 'nợ mở lại');
        $d->f->fails('invalid_transition', fn () => $service()->cancel($d->f->chief, $d->payment(Status::Paid, [[$item, '1']])->id, 1, 'x'), 'đã chi thì không hủy');
        $draft = $d->payment(Status::Draft, [[$item, '1']]);
        $t->check($service()->cancel($d->f->staff, $draft->id, 1, 'Nhầm')->status === Status::Cancelled, 'người lập hủy nháp');
    },

    '08 dữ liệu sai bị chặn khi lập' => function (Harness $t) use ($service) {
        $d = new DebtFactory($t);
        $other = new DebtFactory($t, 'T-KHAC');
        $item = $d->item();
        $create = fn (array $lines, array $override = []) => fn () => $service()->create($d->f->staff, $d->f->unit->id, $d->paymentData($lines, $override), 'k');
        $d->f->fails('payment_invalid', $create([[$item, '1'], [$d->item(override: ['partner_ref' => 'NCC-B']), '1']]), 'hai nhà cung cấp');
        $d->f->fails('payment_invalid', $create([[$item, '1'], [$item, '1']]), 'chọn trùng hóa đơn');
        $d->f->fails('payment_invalid', $create([[$item, '0']]), 'số tiền 0');
        $d->f->fails('payment_invalid', $create([[$item, '1.5']]), 'VND có số lẻ');
        $d->f->fails('payment_invalid', $create([[$d->item(override: ['direction' => DebtDirection::Receivable]), '1']]), 'nợ phải thu');
        $d->f->fails('payment_invalid', $create([[$other->item(), '1']]), 'nợ của đơn vị khác');
        $d->f->fails('payment_invalid', $create([[$item, '1']], ['pay_account_id' => $d->f->account('111')]), 'chi từ tiền mặt');
        $t->check(Payment::where('unit_id', $d->f->unit->id)->doesntExist(), 'không lưu gì');
    },

    '09 bấm Lưu hai lần chỉ có một đề nghị' => function (Harness $t) use ($service) {
        $d = new DebtFactory($t);
        $data = $d->paymentData([[$d->item(), '1000']]);
        $create = fn (array $data) => $service()->create($d->f->staff, $d->f->unit->id, $data, 'k1');
        $t->check($create($data)->id === $create($data)->id, 'trả về bản đã có');
        $d->f->fails('idempotency_mismatch', fn () => $create(['description' => 'khác'] + $data), 'cùng mã, khác nội dung');
    },

    '10 sai quyền, sai đơn vị, sai version' => function (Harness $t) use ($service) {
        $d = new DebtFactory($t);
        $other = new DebtFactory($t, 'T-KHAC');
        $item = $d->item();
        $id = $d->payment(Status::Submitted, [[$item, '1000']])->id;
        $t->denied(403, fn () => $service()->approve($d->f->staff, $id, 1), 'kế toán viên');
        $t->denied(404, fn () => $service()->approve($other->f->chief, $id, 1), 'đơn vị khác');
        $t->denied(403, fn () => $service()->create($d->f->controller, $d->f->unit->id, $d->paymentData([[$item, '1']]), 'k'), 'kiểm soát viên');
        $d->f->fails('version_conflict', fn () => $service()->approve($d->f->chief, $id, 9), 'version cũ');
        $t->denied(403, fn () => $service()->submit($d->f->chief, $d->payment(Status::Draft, [[$item, '1']])->id, 1), 'không phải người lập');
    },
];
