<?php

declare(strict_types=1);

namespace Modules\Accounting\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Accounting\Contracts\OutboxTransport;
use Modules\Accounting\Enums\OutboxStatus;
use Modules\Accounting\Models\OutboxMessage;
use Throwable;

/**
 * Job gửi sự kiện từ acc_outbox sang phân hệ nhận.
 * Chống gửi trùng bằng lockForUpdate() + kiểm tra trạng thái; lỗi quá giới hạn chuyển sang failed.
 */
final class DispatchOutboxEvent implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const MAX_ATTEMPTS = 3;

    public int $tries = 1;

    public function __construct(
        public readonly int $outboxMessageId,
        public readonly bool $requeueOnRetry = true,
    ) {}

    public function handle(OutboxTransport $transport): void
    {
        $message = DB::transaction(function (): ?OutboxMessage {
            /** @var OutboxMessage|null $row */
            $row = OutboxMessage::query()
                ->whereKey($this->outboxMessageId)
                ->lockForUpdate()
                ->first();

            if (! $row) {
                return null;
            }

            if ($row->status === OutboxStatus::Sent || $row->status === OutboxStatus::Failed) {
                return null;
            }

            if ($row->attempts >= self::MAX_ATTEMPTS) {
                $row->status = OutboxStatus::Failed;
                $row->save();

                return null;
            }

            $row->status = OutboxStatus::Processing;
            $row->save();

            return $row;
        });

        if (! $message) {
            return;
        }

        try {
            $transport->send($message);

            DB::transaction(function (): void {
                /** @var OutboxMessage|null $row */
                $row = OutboxMessage::query()
                    ->whereKey($this->outboxMessageId)
                    ->lockForUpdate()
                    ->first();

                if (! $row || $row->status === OutboxStatus::Sent) {
                    return;
                }

                $row->status = OutboxStatus::Sent;
                $row->sent_at = now();
                $row->last_error = null;
                $row->save();
            });
        } catch (Throwable $e) {
            $shouldRequeue = DB::transaction(function () use ($e): bool {
                /** @var OutboxMessage|null $row */
                $row = OutboxMessage::query()
                    ->whereKey($this->outboxMessageId)
                    ->lockForUpdate()
                    ->first();

                if (! $row || $row->status === OutboxStatus::Sent) {
                    return false;
                }

                $nextAttempts = $row->attempts + 1;
                $row->attempts = $nextAttempts;
                $row->last_error = Str::limit($e->getMessage(), 2000);

                if ($nextAttempts >= self::MAX_ATTEMPTS) {
                    $row->status = OutboxStatus::Failed;
                    $row->save();

                    return false;
                }

                $row->status = OutboxStatus::Pending;
                $row->available_at = now()->addSeconds(30 * $nextAttempts);
                $row->save();

                return true;
            });

            if ($shouldRequeue && $this->requeueOnRetry) {
                self::dispatch($this->outboxMessageId, true)
                    ->onQueue('default')
                    ->delay(now()->addSeconds(30));
            }
        }
    }
}
