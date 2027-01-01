<?php

namespace Modules\Accounting\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Modules\Accounting\Enums\InvoiceType;
use Modules\Accounting\Enums\PostingRequestStatus;
use Modules\Accounting\Models\Concerns\BelongsToUnit;

/** Yêu cầu hạch toán một phiên bản hóa đơn. payload giữ nguyên nội dung Invoicing đã gửi. */
class PostingRequest extends Model
{
    use BelongsToUnit, HasUuids;

    protected $table = 'acc_posting_requests';

    protected $fillable = ['unit_id', 'source_module', 'source_type', 'source_id', 'source_version', 'event_id',
        'payload', 'payload_hash', 'status', 'error_code', 'error_message', 'entry_id'];

    protected function casts(): array
    {
        return ['source_type' => InvoiceType::class, 'source_version' => 'integer', 'payload' => 'array',
            'status' => PostingRequestStatus::class];
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(Entry::class);
    }

    public function openItem(): HasOne
    {
        return $this->hasOne(OpenItem::class);
    }
}
