<?php

declare(strict_types=1);

namespace Modules\Accounting\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Accounting\Enums\OutboxStatus;

/**
 * Bản ghi sự kiện chờ gửi sang phân hệ khác (acc_outbox).
 */
class OutboxMessage extends Model
{
    protected $table = 'acc_outbox';

    protected $fillable = [
        'event_id',
        'topic',
        'payload',
        'status',
        'attempts',
        'last_error',
        'available_at',
        'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'status' => OutboxStatus::class,
            'attempts' => 'integer',
            'available_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }
}
