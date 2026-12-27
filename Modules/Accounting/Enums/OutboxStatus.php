<?php

declare(strict_types=1);

namespace Modules\Accounting\Enums;

/** Trạng thái hàng chờ gửi sự kiện sang phân hệ khác (acc_outbox.status). */
enum OutboxStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Sent = 'sent';
    case Failed = 'failed';
}
