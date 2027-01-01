<?php

namespace Modules\Accounting\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;
use Modules\Accounting\Enums\DebtDirection;
use Modules\Accounting\Enums\OpenItemStatus;
use Modules\Accounting\Models\Concerns\BelongsToUnit;
use Modules\Accounting\Support\Money;

/** Khoản nợ của một hóa đơn. Số tiền chỉ đổi qua Services\OpenItems. */
class OpenItem extends Model
{
    use BelongsToUnit, HasUuids;

    protected $table = 'acc_open_items';

    protected $fillable = ['unit_id', 'posting_request_id', 'account_id', 'direction', 'partner_ref', 'partner_name',
        'document_ref', 'document_date', 'due_date', 'currency', 'original_amount', 'open_amount', 'reserved_amount',
        'status', 'version'];

    protected $attributes = ['status' => 'open', 'version' => 1, 'reserved_amount' => '0'];

    protected function casts(): array
    {
        return ['direction' => DebtDirection::class, 'status' => OpenItemStatus::class, 'version' => 'integer',
            'document_date' => 'date:Y-m-d', 'due_date' => 'date:Y-m-d', 'original_amount' => 'decimal:4',
            'open_amount' => 'decimal:4', 'reserved_amount' => 'decimal:4'];
    }

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('Không xóa khoản nợ.'));
    }

    public function postingRequest(): BelongsTo
    {
        return $this->belongsTo(PostingRequest::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function paymentItems(): HasMany
    {
        return $this->hasMany(PaymentItem::class);
    }

    public function money(string $column): Money
    {
        return Money::of($this->{$column}, Currency::query()->findOrFail($this->currency));
    }

    /** Số còn được đề nghị chi: phần chưa trả trừ phần đã giữ chỗ. */
    public function available(): Money
    {
        return $this->money('open_amount')->minus($this->money('reserved_amount'));
    }
}
