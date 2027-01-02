<?php

namespace Modules\Accounting\Console;

use Illuminate\Console\Command;
use Modules\Accounting\Enums\OutboxStatus;
use Modules\Accounting\Jobs\DispatchOutboxEvent;
use Modules\Accounting\Models\OutboxMessage;

/** Đưa các thông điệp đang chờ vào hàng đợi. Chạy khi Invoicing đã có code nhận. */
class SendPendingOutbox extends Command
{
    protected $signature = 'accounting:send-pending';

    protected $description = 'Gửi lại các thông điệp kế toán đang chờ phân hệ khác nhận';

    public function handle(): int
    {
        $ids = OutboxMessage::query()->where('status', OutboxStatus::Pending)->where('available_at', '<=', now())->orderBy('id')->pluck('id');
        $ids->each(fn ($id) => DispatchOutboxEvent::dispatch((int) $id)->onQueue('default'));
        $this->info("Đã đưa {$ids->count()} thông điệp vào hàng đợi.");

        return self::SUCCESS;
    }
}
