<?php

declare(strict_types=1);

namespace Modules\Accounting\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Modules\Accounting\Enums\AccountingPermission;
use Modules\Accounting\Models\AuditLog;

/**
 * Service ghi và truy vấn nhật ký thao tác kế toán (acc_audits).
 * Mọi nghiệp vụ gọi record() bên trong DB::transaction() của thao tác chính.
 */
final class Audit
{
    public function __construct(
        private readonly UnitAccess $unitAccess,
    ) {}

    public function record(
        int $unitId,
        ?int $actorId,
        string $subjectType,
        string|int $subjectId,
        string $event,
        ?string $fromStatus = null,
        ?string $toStatus = null,
        ?string $reason = null,
    ): AuditLog {
        return AuditLog::query()->create([
            'unit_id' => $unitId,
            'actor_id' => $actorId,
            'subject_type' => $subjectType,
            'subject_id' => (string) $subjectId,
            'event' => $event,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'reason' => $reason,
            'created_at' => now(),
        ]);
    }

    /**
     * Truy vấn nhật ký của một đơn vị sau khi kiểm tra quyền ViewAudit qua UnitAccess.
     *
     * @return Builder<AuditLog>
     */
    public function forUnit(User $user, int $unitId): Builder
    {
        $this->unitAccess->authorize($user, $unitId, AccountingPermission::ViewAudit);

        return AuditLog::visibleTo($user)
            ->where('unit_id', $unitId)
            ->orderByDesc('id');
    }
}
