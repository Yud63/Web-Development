<?php

namespace Modules\Accounting\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Modules\Accounting\Models\Unit;
use Modules\Accounting\Services\UnitAccess;

/**
 * Đơn vị đang chọn trên giao diện. Session chỉ nhớ lựa chọn, không phải quyền:
 * mỗi lần đọc đều đối chiếu lại với UnitAccess, nên bị thu hồi thì mất ngay.
 */
final class CurrentUnit
{
    private const KEY = 'accounting.unit_id';

    public function __construct(private UnitAccess $access) {}

    /** @return Collection<int, Unit> */
    public function options(User $user): Collection
    {
        return $this->access->unitsFor($user);
    }

    /** Đơn vị đang chọn; chưa chọn hoặc không còn quyền thì lấy đơn vị đầu tiên; không có đơn vị nào thì null. */
    public function get(User $user): ?Unit
    {
        $units = $this->options($user);

        return $units->find(session(self::KEY)) ?? $units->first();
    }

    /** 404 nếu ngoài phạm vi. */
    public function select(User $user, int $unitId): Unit
    {
        $unit = $this->access->find($user, $unitId);
        session([self::KEY => $unit->id]);

        return $unit;
    }
}
