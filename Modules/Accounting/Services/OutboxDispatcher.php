<?php

declare(strict_types=1);

namespace Modules\Accounting\Services;

use Modules\Accounting\Contracts\OutboxTransport;
use Modules\Accounting\Models\OutboxMessage;
use RuntimeException;

/**
 * Bộ định tuyến mặc định cho acc_outbox.
 * Khi phân hệ đích (như Invoicing) chưa tích hợp, ném lỗi rõ ràng để outbox giữ trạng thái thử lại / failed.
 */
final class OutboxDispatcher implements OutboxTransport
{
    public function send(OutboxMessage $message): void
    {
        // TODO: [G0-7] Nối handler nội bộ tới Invoicing / Dashboard khi hợp đồng tích hợp được chốt.
        throw new RuntimeException(
            "Chưa có bộ xử lý nội bộ cho sự kiện [{$message->topic}] (event_id={$message->event_id})."
        );
    }
}
