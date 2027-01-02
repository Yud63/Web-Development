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
use Modules\Accounting\Exceptions\ReceiverNotReady;
use Modules\Accounting\Models\OutboxMessage;
use Throwable;

/**
 * Job gửi sự kiện từ acc_outbox sang phân hệ nhận.
 * - Chống gửi trùng: bỏ qua nếu sự kiện đã sent, failed hoặc đang processing chưa quá hạn.
 * - Thu hồi treo: nếu processing quá 10 phút thì tăng attempts; quá 3 lần chuyển failed, ngược lại về pending để gửi lại.
 */
final class DispatchOutboxEvent implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const MAX_ATTEMPTS = 3;

    public const PROCESSING_TIMEOUT_MINUTES = 10;

    /** Lớn hơn 1 để khi worker tắt giữa chừng, queue chạy lại job và handle() thu hồi sự kiện bị kẹt. */
    public int $tries = 3;

    public function __construct(
        public readonly int $outboxMessageId,
        public readonly bool $requeueOnRetry = true,
    ) {}

    public function handle(OutboxTransport $transport): void
    {
        $timedOutRequeue = false;

        $message = DB::transaction(function () use (&$timedOutRequeue): ?OutboxMessage {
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

            if ($row->status === OutboxStatus::Processing) {
                $cutoff = now()->subMinutes(self::PROCESSING_TIMEOUT_MINUTES);
                if ($row->updated_at && $row->updated_at->gt($cutoff)) {
                    // Sự kiện đang được job khác xử lý và chưa quá hạn -> bỏ qua để không gửi trùng.
                    return null;
                }

                // Quá 10 phút ở processing -> tính là 1 lần thử thất bại.
                $nextAttempts = $row->attempts + 1;
                $row->attempts = $nextAttempts;
                $row->last_error = 'Quá thời gian xử lý (processing timeout).';

                if ($nextAttempts >= self::MAX_ATTEMPTS) {
                    $row->status = OutboxStatus::Failed;
                    $row->save();

                    return null;
                }

                $row->status = OutboxStatus::Pending;
                $row->available_at = now();
                $row->save();
                $timedOutRequeue = true;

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

        if ($timedOutRequeue) {
            if ($this->requeueOnRetry) {
                self::dispatch($this->outboxMessageId, true)->onQueue('default');
            }

            return;
        }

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
        } catch (ReceiverNotReady $e) {
            // Phân hệ nhận chưa có code: giữ chờ, không tính lần thử, không tự gửi lại liên tục.
            OutboxMessage::query()->whereKey($this->outboxMessageId)->where('status', OutboxStatus::Processing)
                ->update(['status' => OutboxStatus::Pending, 'last_error' => $e->getMessage()]);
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
