<?php

namespace Modules\Accounting\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Bằng chứng ngân hàng đã chuyển tiền. Chỉ thêm, không sửa, không xóa. */
class PaymentProof extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'acc_payment_proofs';

    protected $fillable = ['payment_request_id', 'pay_account_id', 'bank_reference', 'paid_date', 'amount', 'entry_id', 'confirmed_by'];

    protected function casts(): array
    {
        return ['paid_date' => 'date:Y-m-d', 'amount' => 'decimal:4'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Không sửa bằng chứng chi.'));
        static::deleting(fn () => throw new LogicException('Không xóa bằng chứng chi.'));
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'payment_request_id');
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(Entry::class);
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }
}
