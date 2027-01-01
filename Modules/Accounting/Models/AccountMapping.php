<?php

namespace Modules\Accounting\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Accounting\Enums\InvoicePart;
use Modules\Accounting\Enums\InvoiceType;
use Modules\Accounting\Models\Concerns\BelongsToUnit;

/** Tài khoản dùng cho từng phần tiền của từng loại hóa đơn. */
class AccountMapping extends Model
{
    use BelongsToUnit;

    protected $table = 'acc_account_mappings';

    protected $fillable = ['unit_id', 'document_type', 'line_kind', 'account_id'];

    protected function casts(): array
    {
        return ['document_type' => InvoiceType::class, 'line_kind' => InvoicePart::class];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
