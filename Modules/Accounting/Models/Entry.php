<?php

namespace Modules\Accounting\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;
use Modules\Accounting\Enums\EntryStatus;
use Modules\Accounting\Enums\EntryType;
use Modules\Accounting\Models\Concerns\BelongsToUnit;

/** Bút toán. Chỉ tạo và đổi trạng thái qua service; đã ghi sổ thì không sửa, không xóa. */
class Entry extends Model
{
    use BelongsToUnit, HasUuids;

    protected $table = 'acc_entries';

    protected $fillable = ['unit_id', 'period_id', 'entry_date', 'type', 'description', 'document_ref',
        'document_date', 'currency', 'fx_rate', 'status', 'version', 'created_by', 'idempotency_key',
        'request_hash', 'reverses_entry_id'];

    protected $attributes = ['status' => 'draft', 'version' => 1, 'fx_rate' => '1'];

    protected function casts(): array
    {
        return [
            'entry_date' => 'date:Y-m-d',
            'document_date' => 'date:Y-m-d',
            'type' => EntryType::class,
            'status' => EntryStatus::class,
            'version' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (Entry $entry): void {
            if ($entry->getOriginal('status') === EntryStatus::Posted) {
                throw new LogicException('Bút toán đã ghi sổ không được sửa.');
            }
        });
        static::deleting(fn () => throw new LogicException('Không xóa bút toán. Hãy hủy hoặc đảo.'));
    }

    public function lines(): HasMany
    {
        return $this->hasMany(EntryLine::class)->orderBy('line_no');
    }

    public function posting(): HasOne
    {
        return $this->hasOne(Posting::class);
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(Period::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Bút toán gốc, chỉ có khi đây là bút toán đảo. */
    public function original(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverses_entry_id');
    }

    /** Dòng đánh dấu bút toán này đã bị đảo. */
    public function reversal(): HasOne
    {
        return $this->hasOne(Reversal::class, 'original_entry_id');
    }
}
