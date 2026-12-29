<?php

namespace Modules\Accounting\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Quan hệ gốc - đảo. Chỉ thêm lúc bút toán đảo được ghi sổ. */
class Reversal extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'acc_reversals';

    protected $fillable = ['original_entry_id', 'reversal_entry_id', 'reason'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Không sửa quan hệ đảo.'));
        static::deleting(fn () => throw new LogicException('Không xóa quan hệ đảo.'));
    }

    public function originalEntry(): BelongsTo
    {
        return $this->belongsTo(Entry::class, 'original_entry_id');
    }

    public function reversalEntry(): BelongsTo
    {
        return $this->belongsTo(Entry::class, 'reversal_entry_id');
    }
}
