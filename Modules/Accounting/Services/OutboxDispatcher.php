<?php

declare(strict_types=1);

namespace Modules\Accounting\Services;

use Illuminate\Contracts\Events\Dispatcher;
use Modules\Accounting\Contracts\OutboxTransport;
use Modules\Accounting\Exceptions\ReceiverNotReady;
use Modules\Accounting\Models\OutboxMessage;

/**
 * Gửi thông điệp trong acc_outbox bằng event nội bộ của Laravel, tên "accounting.<topic>".
 * Phân hệ nhận đăng ký: Event::listen('accounting.posting.completed', fn (array $payload, string $eventId) => ...).
 * Chưa ai nghe thì giữ chờ, không tự đánh dấu đã gửi [G0-7].
 */
final class OutboxDispatcher implements OutboxTransport
{
    public function __construct(private readonly Dispatcher $events) {}

    public function send(OutboxMessage $message): void
    {
        $name = 'accounting.'.$message->topic;
        if (! $this->events->hasListeners($name)) {
            throw new ReceiverNotReady("Chưa có phân hệ nào nhận [{$message->topic}].");
        }
        $this->events->dispatch($name, [$message->payload, $message->event_id]);
    }
}
