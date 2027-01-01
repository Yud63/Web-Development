<?php

namespace Modules\Accounting\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Số tiền trả cho một khoản nợ trong một đề nghị chi. */
class PaymentItem extends Model
{
    protected $table = 'acc_payment_items';

    protected $fillable = ['payment_request_id', 'open_item_id', 'amount'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:4'];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'payment_request_id');
    }

    public function openItem(): BelongsTo
    {
        return $this->belongsTo(OpenItem::class);
    }
}
