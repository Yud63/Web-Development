<?php

declare(strict_types=1);

namespace Modules\Accounting\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Accounting\Enums\OutboxStatus;
use Modules\Accounting\Jobs\DispatchOutboxEvent;
use Modules\Accounting\Models\OutboxMessage;

/**
 * Service ghi hàng chờ sự kiện (acc_outbox) trong cùng transaction với nghiệp vụ.
 * Nếu nghiệp vụ bị rollback giữa chừng, dòng outbox không tồn tại và job sẽ không được đẩy lên queue.
 */
final class Outbox
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function enqueue(
        string $topic,
        array $payload,
        ?string $eventId = null,
        bool $dispatchAfterCommit = true,
    ): OutboxMessage {
        $resolvedEventId = $eventId ?? (string) Str::uuid();

        $message = OutboxMessage::query()->create([
            'event_id' => $resolvedEventId,
            'topic' => $topic,
            'payload' => $payload,
            'status' => OutboxStatus::Pending,
            'attempts' => 0,
            'available_at' => now(),
        ]);

        if ($dispatchAfterCommit) {
            $messageId = (int) $message->getKey();
            DB::afterCommit(static function () use ($messageId): void {
                DispatchOutboxEvent::dispatch($messageId)->onQueue('default');
            });
        }

        return $message;
    }
}
