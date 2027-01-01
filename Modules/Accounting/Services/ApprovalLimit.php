<?php

namespace Modules\Accounting\Services;

use App\Models\User;
use Modules\Accounting\Enums\AccountingPermission;
use Modules\Accounting\Exceptions\AccountingException;
use Modules\Accounting\Models\Currency;
use Modules\Accounting\Models\UnitMember;
use Modules\Accounting\Support\Money;

/** Hạn mức duyệt của từng người tại đơn vị, dùng chung cho bút toán và đề nghị chi. */
final class ApprovalLimit
{
    /** approval_limit để trống là không giới hạn. Người có nhiều vai trò thì lấy hạn mức cao nhất. */
    public function assertWithin(User $user, int $unitId, AccountingPermission $permission, Money $total): void
    {
        $limits = UnitMember::query()->where('unit_id', $unitId)->where('user_id', $user->id)->get()
            ->filter(fn (UnitMember $member) => in_array($permission, $member->role->permissions(), true))
            ->pluck('approval_limit');
        if ($limits->isEmpty() || $limits->contains(null)) {
            return;
        }
        $currency = Currency::query()->findOrFail($total->currency);
        foreach ($limits as $limit) {
            if ($total->compare(Money::of($limit, $currency)) <= 0) {
                return;
            }
        }
        throw new AccountingException('exceeds_limit', "Số tiền {$total->format()} vượt hạn mức duyệt của bạn.");
    }
}
