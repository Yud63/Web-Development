<?php

declare(strict_types=1);

namespace Modules\Accounting\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;
use Modules\Accounting\Models\Concerns\BelongsToUnit;

/**
 * Nhật ký thao tác kế toán (chỉ thêm, không sửa hoặc xóa).
 */
class AuditLog extends Model
{
    use BelongsToUnit;

    public const UPDATED_AT = null;

    protected $table = 'acc_audits';

    protected $fillable = [
        'unit_id',
        'actor_id',
        'subject_type',
        'subject_id',
        'event',
        'from_status',
        'to_status',
        'reason',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('Bản ghi acc_audits chỉ được thêm, không được sửa.');
        });

        static::deleting(static function (): never {
            throw new LogicException('Bản ghi acc_audits chỉ được thêm, không được xóa.');
        });
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
