<?php

namespace Modules\Accounting\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Lần ghi sổ của một bút toán. Chỉ thêm, không sửa, không xóa. */
class Posting extends Model
{
    public $timestamps = false;

    protected $table = 'acc_postings';

    protected $fillable = ['entry_id', 'unit_id', 'fiscal_year', 'entry_no', 'posted_by', 'posted_at'];

    protected function casts(): array
    {
        return ['fiscal_year' => 'integer', 'entry_no' => 'integer', 'posted_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Không sửa lần ghi sổ.'));
        static::deleting(fn () => throw new LogicException('Không xóa lần ghi sổ.'));
    }

    /** Số hiển thị, ví dụ BT-2026-000001. */
    public function number(): string
    {
        return sprintf('BT-%d-%06d', $this->fiscal_year, $this->entry_no);
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(Entry::class);
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }
}
