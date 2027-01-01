<?php

namespace Modules\Accounting\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;
use Modules\Accounting\Enums\PaymentStatus;
use Modules\Accounting\Models\Concerns\BelongsToUnit;

/** Đề nghị chi trả một nhà cung cấp, gồm một hoặc nhiều khoản nợ. */
class Payment extends Model
{
    use BelongsToUnit, HasUuids;

    protected $table = 'acc_payment_requests';

    protected $fillable = ['unit_id', 'partner_ref', 'partner_name', 'beneficiary_name', 'beneficiary_bank',
        'beneficiary_account', 'currency', 'amount', 'pay_account_id', 'document_ref', 'document_date', 'description',
        'status', 'version', 'created_by', 'approved_by', 'approved_at', 'idempotency_key', 'request_hash'];

    protected $attributes = ['status' => 'draft', 'version' => 1];

    protected function casts(): array
    {
        return ['status' => PaymentStatus::class, 'version' => 'integer', 'amount' => 'decimal:4',
            'document_date' => 'date:Y-m-d', 'approved_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('Không xóa đề nghị chi. Hãy hủy.'));
    }

    public function items(): HasMany
    {
        return $this->hasMany(PaymentItem::class, 'payment_request_id')->orderBy('open_item_id');
    }

    public function proof(): HasOne
    {
        return $this->hasOne(PaymentProof::class, 'payment_request_id');
    }

    public function payAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'pay_account_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
