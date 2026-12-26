<?php

declare(strict_types=1);

namespace Modules\Accounting\Contracts;

use Modules\Accounting\Models\OutboxMessage;

/**
 * Hợp đồng gửi sự kiện từ acc_outbox sang phân hệ nhận (ví dụ Invoicing qua service/event nội bộ).
 */
interface OutboxTransport
{
    public function send(OutboxMessage $message): void;
}
