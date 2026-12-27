<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Accounting\Contracts\OutboxTransport;
use Modules\Accounting\Database\Seeders\AccountingPermissionSeeder;
use Modules\Accounting\Enums\OutboxStatus;
use Modules\Accounting\Enums\UnitRole;
use Modules\Accounting\Jobs\DispatchOutboxEvent;
use Modules\Accounting\Models\AuditLog;
use Modules\Accounting\Models\OutboxMessage;
use Modules\Accounting\Models\Unit;
use Modules\Accounting\Models\UnitMember;
use Modules\Accounting\Services\Audit;
use Modules\Accounting\Services\Outbox;
use Modules\Accounting\Tests\Harness;

return [
    '01 acc_audits lưu đủ thông tin và chỉ cho phép thêm, chặn sửa và xóa' => function (Harness $t): void {
        $user = $t->user();
        $unit = Unit::create([
            'code' => 'AUD-'.Str::upper(Str::random(6)),
            'name' => 'Đơn vị Audit',
            'base_currency' => 'VND',
            'timezone' => 'Asia/Ho_Chi_Minh',
        ]);

        $audit = app(Audit::class)->record(
            unitId: (int) $unit->getKey(),
            actorId: (int) $user->getKey(),
            subjectType: 'entry',
            subjectId: (string) Str::uuid(),
            event: 'submitted',
            fromStatus: 'draft',
            toStatus: 'submitted',
            reason: 'Gửi duyệt chứng từ',
        );

        $t->check($audit->exists && $audit->event === 'submitted', 'Bản ghi audit được lưu');

        $updateBlocked = false;
        try {
            $audit->reason = 'Sửa trái phép';
            $audit->save();
        } catch (LogicException) {
            $updateBlocked = true;
        }
        $t->check($updateBlocked, 'Chặn sửa bản ghi acc_audits');

        $deleteBlocked = false;
        try {
            $audit->delete();
        } catch (LogicException) {
            $deleteBlocked = true;
        }
        $t->check($deleteBlocked, 'Chặn xóa bản ghi acc_audits');
    },

    '02 truy vấn acc_audits kiểm tra quyền ViewAudit qua UnitAccess' => function (Harness $t): void {
        (new AccountingPermissionSeeder)->run();
        $staff = $t->user();
        $controller = $t->user();
        $outsider = $t->user();

        $unit = Unit::create([
            'code' => 'AUDQ-'.Str::upper(Str::random(5)),
            'name' => 'Đơn vị Quyền Audit',
            'base_currency' => 'VND',
            'timezone' => 'Asia/Ho_Chi_Minh',
        ]);

        UnitMember::create(['unit_id' => $unit->getKey(), 'user_id' => $staff->getKey(), 'role' => UnitRole::Staff]);
        UnitMember::create(['unit_id' => $unit->getKey(), 'user_id' => $controller->getKey(), 'role' => UnitRole::Controller]);

        app(Audit::class)->record((int) $unit->getKey(), (int) $staff->getKey(), 'entry', 'E-01', 'created');

        $t->denied(404, fn () => app(Audit::class)->forUnit($outsider, (int) $unit->getKey()), 'Người ngoài đơn vị nhận 404');
        $t->denied(403, fn () => app(Audit::class)->forUnit($staff, (int) $unit->getKey()), 'Kế toán viên không có ViewAudit nhận 403');

        $rows = app(Audit::class)->forUnit($controller, (int) $unit->getKey())->get();
        $t->check($rows->count() === 1 && $rows->first()->subject_id === 'E-01', 'Kiểm soát viên xem được audit của đơn vị mình');
    },

    '03 nghiệp vụ bị hủy giữa chừng (rollback) thì acc_outbox và acc_audits không được lưu' => function (Harness $t): void {
        $user = $t->user();
        $unit = Unit::create([
            'code' => 'RB-'.Str::upper(Str::random(6)),
            'name' => 'Đơn vị Rollback',
            'base_currency' => 'VND',
            'timezone' => 'Asia/Ho_Chi_Minh',
        ]);

        $eventId = (string) Str::uuid();
        $rolledBack = false;

        try {
            DB::transaction(function () use ($unit, $user, $eventId): void {
                app(Audit::class)->record((int) $unit->getKey(), (int) $user->getKey(), 'payment', 'PAY-1', 'paid');
                app(Outbox::class)->enqueue('payment.evidence_confirmed', ['payment_id' => 'PAY-1'], $eventId, false);
                throw new RuntimeException('Giả lập lỗi giữa chừng');
            });
        } catch (RuntimeException) {
            $rolledBack = true;
        }

        $t->check($rolledBack, 'Transaction bị rollback');
        $t->check(! OutboxMessage::query()->where('event_id', $eventId)->exists(), 'Không lưu sự kiện outbox khi rollback');
        $t->check(! AuditLog::query()->where('unit_id', $unit->getKey())->where('subject_id', 'PAY-1')->exists(), 'Không lưu audit khi rollback');
    },

    '04 database chặn trùng event_id trong acc_outbox' => function (Harness $t): void {
        $eventId = (string) Str::uuid();
        app(Outbox::class)->enqueue('posting.completed', ['entry_id' => 'E-1'], $eventId, false);

        $t->duplicate(
            fn () => app(Outbox::class)->enqueue('posting.completed', ['entry_id' => 'E-1'], $eventId, false),
            'Database chặn trùng event_id'
        );
    },

    '05 chạy job outbox hai lần không gửi trùng' => function (Harness $t): void {
        $sentCount = 0;
        $transport = new class($sentCount) implements OutboxTransport {
            public function __construct(public int &$count) {}

            public function send(OutboxMessage $message): void
            {
                $this->count++;
            }
        };

        $message = app(Outbox::class)->enqueue('posting.completed', ['entry_no' => 'BT-001'], null, false);
        $job = new DispatchOutboxEvent((int) $message->getKey(), false);

        $job->handle($transport);
        $job->handle($transport);

        $fresh = $message->fresh();
        $t->check($sentCount === 1, 'Transport chỉ được gọi đúng 1 lần');
        $t->check($fresh?->status === OutboxStatus::Sent, 'Trạng thái chuyển sang sent');
        $t->check($fresh?->sent_at !== null, 'Có thời điểm sent_at');
    },

    '06 job lỗi quá giới hạn thử lại thì chuyển sang failed và lưu lý do lỗi' => function (Harness $t): void {
        $attemptsCalled = 0;
        $failingTransport = new class($attemptsCalled) implements OutboxTransport {
            public function __construct(public int &$count) {}

            public function send(OutboxMessage $message): void
            {
                $this->count++;
                throw new RuntimeException('Invoicing tạm thời không phản hồi');
            }
        };

        $message = app(Outbox::class)->enqueue('payment.evidence_confirmed', ['amount' => '100000'], null, false);
        $job = new DispatchOutboxEvent((int) $message->getKey(), false);

        $job->handle($failingTransport);
        $afterFirst = $message->fresh();
        $t->check($afterFirst?->status === OutboxStatus::Pending && $afterFirst->attempts === 1, 'Lần 1 lỗi giữ pending và attempts = 1');

        $job->handle($failingTransport);
        $afterSecond = $message->fresh();
        $t->check($afterSecond?->status === OutboxStatus::Pending && $afterSecond->attempts === 2, 'Lần 2 lỗi giữ pending và attempts = 2');

        $job->handle($failingTransport);
        $afterThird = $message->fresh();
        $t->check($afterThird?->status === OutboxStatus::Failed && $afterThird->attempts === 3, 'Lần 3 vượt giới hạn chuyển sang failed');
        $t->check(str_contains((string) $afterThird?->last_error, 'Invoicing tạm thời không phản hồi'), 'Lưu đúng lý do lỗi');

        // Chạy thêm lần 4: không được gọi transport nữa
        $job->handle($failingTransport);
        $t->check($attemptsCalled === 3, 'Đã failed thì không gửi lại nữa');
    },

    '07 sự kiện đang processing chưa quá hạn thì job khác bỏ qua để không gửi trùng' => function (Harness $t): void {
        $sentCount = 0;
        $transport = new class($sentCount) implements OutboxTransport {
            public function __construct(public int &$count) {}

            public function send(OutboxMessage $message): void
            {
                $this->count++;
            }
        };

        $message = app(Outbox::class)->enqueue('posting.completed', ['entry_id' => 'E-PROC'], null, false);
        $message->forceFill([
            'status' => OutboxStatus::Processing,
            'updated_at' => now()->subMinutes(2),
        ])->save();

        $job = new DispatchOutboxEvent((int) $message->getKey(), false);
        $job->handle($transport);

        $fresh = $message->fresh();
        $t->check($sentCount === 0, 'Job thứ hai bỏ qua sự kiện đang processing');
        $t->check($fresh?->status === OutboxStatus::Processing, 'Trạng thái vẫn giữ nguyên processing');
        $t->check($fresh?->attempts === 0, 'Không tăng attempts khi bỏ qua');
    },

    '08 sự kiện ở processing quá 10 phút được đưa về pending để gửi lại và quá 3 lần chuyển failed' => function (Harness $t): void {
        $sentCount = 0;
        $transport = new class($sentCount) implements OutboxTransport {
            public function __construct(public int &$count) {}

            public function send(OutboxMessage $message): void
            {
                $this->count++;
            }
        };

        $message = app(Outbox::class)->enqueue('payment.evidence_confirmed', ['payment_id' => 'PAY-STALE'], null, false);
        $job = new DispatchOutboxEvent((int) $message->getKey(), false);

        // Lần 1: kẹt ở processing quá 10 phút -> đưa về pending, attempts = 1, sau đó job kế tiếp gửi thành công
        $message->forceFill([
            'status' => OutboxStatus::Processing,
            'updated_at' => now()->subMinutes(11),
        ])->save();

        $job->handle($transport);
        $recovered = $message->fresh();
        $t->check($sentCount === 0, 'Bước thu hồi chỉ đưa về pending, chưa gửi ngay trong lượt thu hồi');
        $t->check($recovered?->status === OutboxStatus::Pending && $recovered->attempts === 1, 'Thu hồi về pending và tính 1 lần thử');

        $job->handle($transport);
        $sent = $message->fresh();
        $t->check($sentCount === 1 && $sent?->status === OutboxStatus::Sent, 'Lượt chạy lại sau thu hồi gửi thành công');

        // Lần 2: kẹt ở processing quá 10 phút khi đã attempts = 2 -> quá 3 lần chuyển sang failed
        $message2 = app(Outbox::class)->enqueue('payment.evidence_confirmed', ['payment_id' => 'PAY-FAIL'], null, false);
        $message2->forceFill([
            'status' => OutboxStatus::Processing,
            'attempts' => 2,
            'updated_at' => now()->subMinutes(11),
        ])->save();

        $job2 = new DispatchOutboxEvent((int) $message2->getKey(), false);
        $job2->handle($transport);

        $failed = $message2->fresh();
        $t->check($failed?->status === OutboxStatus::Failed && $failed->attempts === 3, 'Quá 3 lần timeout chuyển sang failed');
        $t->check(str_contains((string) $failed?->last_error, 'processing timeout'), 'Ghi nhận lý do quá thời gian xử lý');
    },
];
