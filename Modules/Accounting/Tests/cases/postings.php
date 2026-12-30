<?php

use Modules\Accounting\Enums\EntryStatus;
use Modules\Accounting\Models\AuditLog;
use Modules\Accounting\Models\Entry;
use Modules\Accounting\Models\Posting;
use Modules\Accounting\Models\UnitMember;
use Modules\Accounting\Services\PostingService;
use Modules\Accounting\Tests\EntryFactory;
use Modules\Accounting\Tests\Harness;

/** ACC-CHG-01, Phần 3: duyệt, từ chối, ghi sổ (ACC-AC-01, ACC-RQ-CORE-01). */
$service = fn (): PostingService => app(PostingService::class);

return [
    '01 duyệt thì ghi sổ và cấp số liên tục từ 1' => function (Harness $t) use ($service) {
        $f = new EntryFactory($t);
        foreach (['BT-2026-000001', 'BT-2026-000002'] as $number) {
            $entry = $f->entry(EntryStatus::Submitted);
            $t->check($service()->approve($f->chief, $entry->id, 1)->number() === $number, $number);
            $t->check($entry->fresh()->status === EntryStatus::Posted, 'đã ghi sổ');
        }
        $t->check(AuditLog::where('subject_id', $entry->id)->value('event') === 'posted', 'có nhật ký');
    },

    '02 duyệt hai lần chỉ ghi một lần' => function (Harness $t) use ($service) {
        $f = new EntryFactory($t);
        $id = $f->entry(EntryStatus::Submitted)->id;
        $service()->approve($f->chief, $id, 1);
        $f->fails('invalid_transition', fn () => $service()->approve($f->chief2, $id, 1), 'người thứ hai');
        $t->check(Posting::where('entry_id', $id)->count() === 1, 'một lần ghi sổ');
    },

    '03 không tự duyệt, kể cả Kế toán trưởng và Super Admin' => function (Harness $t) use ($service) {
        $f = new EntryFactory($t);
        foreach ([$f->chief, $t->user(superAdmin: true)] as $user) {
            $id = $f->entry(EntryStatus::Submitted, ['created_by' => $user->id])->id;
            $f->fails('self_approval', fn () => $service()->approve($user, $id, 1), 'tự duyệt');
            $t->check($service()->approve($f->chief2, $id, 1)->exists, 'người khác duyệt được');
        }
    },

    '04 kỳ bị khóa lúc duyệt thì bút toán vẫn chờ, không mất số' => function (Harness $t) use ($service) {
        $f = new EntryFactory($t);
        $id = $f->entry(EntryStatus::Submitted)->id;
        $f->closePeriod(3);
        $f->fails('period_closed', fn () => $service()->approve($f->chief, $id, 1), 'kỳ khóa');
        $t->check(Entry::find($id)->status === EntryStatus::Submitted, 'vẫn chờ duyệt');
        $april = $f->entry(EntryStatus::Submitted, ['entry_date' => '2026-04-01']);
        $t->check($service()->approve($f->chief, $april->id, 1)->entry_no === 1, 'số tiếp theo vẫn là 1');
    },

    '05 bút toán lệch lọt tới bước duyệt vẫn bị chặn' => function (Harness $t) use ($service) {
        $f = new EntryFactory($t);
        $id = $f->entry(EntryStatus::Submitted, [], [$f->line('111', '100', '0'), $f->line('511', '0', '99')])->id;
        $f->fails('unbalanced', fn () => $service()->approve($f->chief, $id, 1), 'lệch');
        $t->check(Posting::where('entry_id', $id)->doesntExist(), 'sổ không đổi');
    },

    '06 vượt hạn mức bị chặn, để trống là không giới hạn' => function (Harness $t) use ($service) {
        $f = new EntryFactory($t);
        $id = $f->entry(EntryStatus::Submitted)->id; // 500.000
        $limit = fn (?string $v) => UnitMember::where('user_id', $f->chief->id)->update(['approval_limit' => $v]);
        $limit('499999');
        $f->fails('exceeds_limit', fn () => $service()->approve($f->chief, $id, 1), 'vượt hạn mức');
        $limit('500000');
        $t->check($service()->approve($f->chief, $id, 1)->exists, 'đúng bằng hạn mức');
        $limit(null);
        $t->check($service()->approve($f->chief, $f->entry(EntryStatus::Submitted)->id, 1)->exists, 'không giới hạn');
    },

    '07 từ chối phải có lý do' => function (Harness $t) use ($service) {
        $f = new EntryFactory($t);
        $id = $f->entry(EntryStatus::Submitted)->id;
        $f->fails('reason_required', fn () => $service()->reject($f->chief, $id, 1, ''), 'thiếu lý do');
        $t->check($service()->reject($f->chief, $id, 1, 'Sai tài khoản')->status === EntryStatus::Rejected, 'đã từ chối');
        $t->check(AuditLog::where('subject_id', $id)->value('reason') === 'Sai tài khoản', 'lưu lý do');
    },

    '08 sai quyền, sai đơn vị, sai version bị chặn' => function (Harness $t) use ($service) {
        $f = new EntryFactory($t);
        $other = new EntryFactory($t, 'T-KHAC');
        $id = $f->entry(EntryStatus::Submitted)->id;
        $t->denied(403, fn () => $service()->approve($f->staff, $id, 1), 'kế toán viên');
        $t->denied(403, fn () => $service()->approve($f->controller, $id, 1), 'kiểm soát viên');
        $t->denied(404, fn () => $service()->approve($other->chief, $id, 1), 'đơn vị khác');
        $f->fails('version_conflict', fn () => $service()->approve($f->chief, $id, 5), 'version cũ');
        $f->fails('invalid_transition', fn () => $service()->approve($f->chief, $f->entry()->id, 1), 'bản nháp');
    },
];
