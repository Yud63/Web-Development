<?php

namespace Modules\Accounting\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Dòng Nợ hoặc Có. Tiền đọc ra là chuỗi 4 số lẻ; tính toán bằng Support\Money. */
class EntryLine extends Model
{
    protected $table = 'acc_entry_lines';

    protected $fillable = ['entry_id', 'line_no', 'account_id', 'partner_type', 'partner_ref', 'partner_name',
        'description', 'debit', 'credit', 'debit_base', 'credit_base'];

    protected function casts(): array
    {
        return ['line_no' => 'integer', 'debit' => 'decimal:4', 'credit' => 'decimal:4',
            'debit_base' => 'decimal:4', 'credit_base' => 'decimal:4'];
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(Entry::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
