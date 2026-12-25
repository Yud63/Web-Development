<?php

namespace Modules\Accounting\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Modules\Accounting\Enums\AccountingPermission;
use Modules\Accounting\Models\Unit;
use Modules\Accounting\Models\UnitMember;
use Spatie\Permission\Models\Role;

/**
 * Nơi duy nhất quyết định ai được làm gì ở đơn vị nào (ACC-CHG-00).
 *
 * Được phép khi đủ cả ba: có `access Accounting`, là thành viên đơn vị, và vai trò tại đơn vị đó có quyền.
 * Không dùng `can:accounting.*` ở route: spatie không biết đang hỏi đơn vị nào.
 *
 * Mỗi lần gọi đều đọc lại database, để thu hồi quyền có hiệu lực ngay, kể cả trong job chạy nền.
 * Quy tắc "người lập không tự duyệt" KHÔNG nằm ở đây; service của từng luồng phải tự kiểm tra,
 * kể cả với Super Admin.
 */
final class UnitAccess
{
    /** @return Collection<int, Unit> */
    public function unitsFor(User $user): Collection
    {
        return $this->visible($user)->orderBy('code')->get();
    }

    /** 403 nếu không có quyền vào phân hệ; 404 nếu đơn vị không tồn tại hoặc ngoài phạm vi. */
    public function find(User $user, int $unitId): Unit
    {
        abort_unless($this->current($user), 403);

        return $this->visible($user)->find($unitId) ?? abort(404);
    }

    /** Dùng để ẩn hiện nút. Khi thực hiện thao tác phải gọi authorize(). */
    public function allows(User $user, Unit $unit, AccountingPermission $permission): bool
    {
        $current = $this->current($user);
        if (! $current) {
            return false;
        }
        if ($current->is_super_admin) {
            return true;
        }
        $roles = UnitMember::query()->where('unit_id', $unit->getKey())->where('user_id', $current->getKey())
            ->get()->map(fn (UnitMember $member) => $member->role->spatieName());

        return $roles->isNotEmpty() && Role::query()
            ->where('guard_name', 'web')->whereIn('name', $roles)
            ->whereHas('permissions', fn (Builder $q) => $q->where('name', $permission->value))
            ->exists();
    }

    /** Gọi đầu mỗi thao tác. 404 nếu ngoài phạm vi, 403 nếu thiếu quyền. */
    public function authorize(User $user, int $unitId, AccountingPermission $permission): Unit
    {
        $unit = $this->find($user, $unitId);
        abort_unless($this->allows($user, $unit, $permission), 403);

        return $unit;
    }

    /** Lọc câu truy vấn theo đơn vị người dùng được thấy. Model khác dùng qua trait BelongsToUnit. */
    public function restrict(Builder $query, User $user, string $unitColumn): Builder
    {
        $current = $this->current($user);
        if (! $current) {
            return $query->whereRaw('1 = 0');
        }
        if ($current->is_super_admin) { // Tạm theo cách code nền; câu G0-13 chưa duyệt.
            return $query;
        }

        return $query->whereIn($unitColumn, UnitMember::query()->select('unit_id')->where('user_id', $current->getKey()));
    }

    private function visible(User $user): Builder
    {
        $query = Unit::query();

        return $this->restrict($query, $user, $query->qualifyColumn('id'));
    }

    /** Bản mới nhất của người dùng, hoặc null nếu không còn được vào phân hệ. */
    private function current(User $user): ?User
    {
        $fresh = User::query()->find($user->getKey());

        return $fresh?->can('access Accounting') ? $fresh : null;
    }
}