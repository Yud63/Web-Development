<?php

use Modules\Accounting\Enums\EntryStatus;
use Modules\Accounting\Enums\EntryType;
use Modules\Accounting\Models\AuditLog;
use Modules\Accounting\Models\Entry;
use Modules\Accounting\Models\Posting;
use Modules\Accounting\Services\EntryService;
use Modules\Accounting\Tests\EntryFactory;
use Modules\Accounting\Tests\Harness;

/** ACC-CHG-01, Phần 2: lập, sửa, gửi duyệt, hủy (ACC-FR-01, ACC-AC-01). */
$service = fn (): EntryService => app(EntryService::class);

return [
    '01 lập và gửi duyệt bút toán cân' => function (Harness $t) use ($service) {
        $f = new EntryFactory($t);
        $entry = $service()->create($f->staff, $f->unit->id, $f->data(), 'k1');
        $t->check($entry->status === EntryStatus::Draft && $entry->lines->count() === 2, 'bản nháp có 2 dòng');
        $entry = $service()->submit($f->staff, $entry->id, 1);
        $t->check($entry->status === EntryStatus::Submitted && $entry->version === 2, 'chờ duyệt');
        $t->check(AuditLog::where('subject_id', $entry->id)->pluck('event')->all() === ['created', 'submitted'], 'có nhật ký');
    },

    '02 lệch Nợ Có lưu nháp được nhưng không gửi duyệt được' => function (Harness $t) use ($service) {
        $f = new EntryFactory($t);
        $lines = [$f->line('111', '500000', '0'), $f->line('511', '0', '499999')];
        $entry = $service()->create($f->staff, $f->unit->id, $f->data(['lines' => $lines]), 'k1');
        $f->fails('unbalanced', fn () => $service()->submit($f->staff, $entry->id, 1), 'lệch 1 đồng');
        $t->check($entry->fresh()->status === EntryStatus::Draft && Posting::where('entry_id', $entry->id)->doesntExist(), 'sổ không đổi');
    },

    '03 dòng sai bị chặn: lẻ 0,01; hai bên; số âm; không có tiền' => function (Harness $t) use ($service) {
        $f = new EntryFactory($t);
        foreach ([['500000.01', '0'], ['5', '5'], ['-5', '0'], ['0', '0'], ['abc', '0']] as $i => [$debit, $credit]) {
            $data = $f->data(['lines' => [$f->line('111', $debit, $credit), $f->line('511', '0', '500000')]]);
            $f->fails('invalid_line', fn () => $service()->create($f->staff, $f->unit->id, $data, "k$i"), "Nợ $debit, Có $credit");
        }
    },

    '04 tài khoản 131 và 331 phải có đối tượng' => function (Harness $t) use ($service) {
        $f = new EntryFactory($t);
        $make = fn (string $key, ?string $partner) => $service()->create($f->staff, $f->unit->id,
            $f->data(['lines' => [$f->line('131', '100', '0', $partner), $f->line('511', '0', '100')]]), $key);
        $f->fails('partner_required', fn () => $service()->submit($f->staff, $make('k1', null)->id, 1), 'thiếu đối tượng');
        $t->check($service()->submit($f->staff, $make('k2', 'Công ty An')->id, 1)->status === EntryStatus::Submitted, 'có đối tượng');
    },

    '05 không gửi duyệt vào tài khoản tổng hợp hoặc kỳ đã khóa' => function (Harness $t) use ($service) {
        $f = new EntryFactory($t);
        $entry = $service()->create($f->staff, $f->unit->id, $f->data(['lines' => [$f->line('333', '1', '0'), $f->line('111', '0', '1')]]), 'k1');
        $f->fails('account_not_postable', fn () => $service()->submit($f->staff, $entry->id, 1), 'tài khoản tổng hợp');
        $entry = $service()->create($f->staff, $f->unit->id, $f->data(), 'k2');
        $f->closePeriod(3);
        $f->fails('period_closed', fn () => $service()->submit($f->staff, $entry->id, 1), 'kỳ khóa');
    },

    '06 gửi lại cùng mã yêu cầu không tạo bút toán thứ hai' => function (Harness $t) use ($service) {
        $f = new EntryFactory($t);
        $a = $service()->create($f->staff, $f->unit->id, $f->data(), 'k1');
        $b = $service()->create($f->staff, $f->unit->id, $f->data(), 'k1');
        $t->check($a->id === $b->id && Entry::where('unit_id', $f->unit->id)->count() === 1, 'một bút toán');
        $f->fails('idempotency_mismatch', fn () => $service()->create($f->staff, $f->unit->id, $f->data([], '7'), 'k1'), 'nội dung khác');
    },

    '07 bị từ chối thì sửa rồi gửi lại được; bản cũ bị chặn' => function (Harness $t) use ($service) {
        $f = new EntryFactory($t);
        $entry = $f->entry(EntryStatus::Rejected);
        $entry = $service()->update($f->staff, $entry->id, 1, $f->data(['description' => 'Đã sửa']));
        $t->check($entry->status === EntryStatus::Draft && $entry->version === 2 && $entry->lines->count() === 2, 'về nháp');
        $f->fails('version_conflict', fn () => $service()->update($f->staff, $entry->id, 1, $f->data()), 'version cũ');
        $t->check($service()->submit($f->staff, $entry->id, 2)->status === EntryStatus::Submitted, 'gửi lại');
        foreach ([EntryStatus::Submitted, EntryStatus::Posted, EntryStatus::Cancelled] as $status) {
            $f->fails('invalid_transition', fn () => $service()->update($f->staff, $f->entry($status)->id, 1, $f->data()), $status->value);
        }
    },

    '08 chỉ hủy được bản nháp và phải có lý do' => function (Harness $t) use ($service) {
        $f = new EntryFactory($t);
        $entry = $f->entry();
        $f->fails('reason_required', fn () => $service()->cancel($f->staff, $entry->id, 1, ' '), 'thiếu lý do');
        $t->check($service()->cancel($f->staff, $entry->id, 1, 'Nhập nhầm')->status === EntryStatus::Cancelled, 'đã hủy');
        $t->check(AuditLog::where('subject_id', $entry->id)->value('reason') === 'Nhập nhầm', 'lưu lý do');
        $f->fails('invalid_transition', fn () => $service()->cancel($f->staff, $f->entry(EntryStatus::Submitted)->id, 1, 'x'), 'đang chờ duyệt');
    },

    '09 sai quyền và sai đơn vị bị chặn' => function (Harness $t) use ($service) {
        $f = new EntryFactory($t);
        $other = new EntryFactory($t, 'T-KHAC');
        $id = $f->entry()->id;
        $t->denied(403, fn () => $service()->create($f->controller, $f->unit->id, $f->data(), 'k'), 'kiểm soát viên');
        $t->denied(403, fn () => $service()->submit($f->chief, $id, 1), 'không phải người lập');
        $t->denied(404, fn () => $service()->submit($other->staff, $id, 1), 'đơn vị khác');
        $lines = [$other->line('111', '1', '0'), $f->line('511', '0', '1')];
        $f->fails('invalid_line', fn () => $service()->create($f->staff, $f->unit->id, $f->data(['lines' => $lines]), 'k'), 'tài khoản của đơn vị khác');
    },

    '10 số dư đầu kỳ chỉ nhập một lần cho mỗi đơn vị' => function (Harness $t) use ($service) {
        $f = new EntryFactory($t);
        $make = fn (string $key) => $service()->create($f->staff, $f->unit->id, $f->data(), $key, EntryType::Opening);
        $first = $make('k1');
        $f->fails('opening_exists', fn () => $make('k2'), 'lần hai');
        $service()->cancel($f->staff, $first->id, 1, 'Nhập nhầm');
        $t->check($make('k3')->type === EntryType::Opening, 'bản trước đã hủy thì nhập lại được');
    },
];
