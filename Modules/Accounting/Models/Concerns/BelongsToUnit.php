<?php

namespace Modules\Accounting\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Accounting\Models\Unit;
use Modules\Accounting\Services\UnitAccess;

/**
 * Dùng cho model của bảng có cột unit_id:
 *
 *   Entry::visibleTo($user)->findOrFail($id);   // hồ sơ của đơn vị khác → 404
 *
 * Scope chỉ lọc phạm vi đơn vị. Quyền thao tác vẫn phải hỏi UnitAccess::authorize().
 */
trait BelongsToUnit
{
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function scopeVisibleTo(Builder $query, User $user): void
    {
        app(UnitAccess::class)->restrict($query, $user, $this->qualifyColumn('unit_id'));
    }
}