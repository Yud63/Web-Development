<?php

namespace Modules\Accounting\Listeners;

use Modules\Accounting\Enums\EntryStatus;
use Modules\Accounting\Enums\EntryType;
use Modules\Accounting\Enums\PostingRequestStatus as Status;
use Modules\Accounting\Events\EntryStatusChanged;
use Modules\Accounting\Models\Entry;
use Modules\Accounting\Models\OpenItem;
use Modules\Accounting\Models\PostingRequest;
use Modules\Accounting\Services\Audit;
use Modules\Accounting\Services\OpenItems;
use Modules\Accounting\Services\Outbox;
use Modules\Accounting\Services\PostingRequestService;

/**
 * Theo dõi bút toán lập từ hóa đơn (ACC-MF-02 bước 4, 5). Chạy trong cùng transaction với việc duyệt:
 * ghi sổ thì có khoản nợ, bị đảo thì khoản nợ hết hiệu lực, không bao giờ chỉ được một nửa.
 */
final class TrackInvoiceEntry
{
    public function __construct(
        private PostingRequestService $requests,
        private OpenItems $openItems,
        private Outbox $outbox,
        private Audit $audit,
    ) {}

    public function handle(EntryStatusChanged $event): void
    {
        $entry = $event->entry;
        if ($entry->type === EntryType::Invoice && $event->to === EntryStatus::Posted) {
            $this->posted($entry, $event->actorId);
        } elseif ($entry->type === EntryType::Invoice && $event->to === EntryStatus::Cancelled) {
            // Hủy bản nháp thì hóa đơn trở lại hàng chờ để lập lại.
            $this->close($entry->id, Status::Received, $event->actorId);
        } elseif ($entry->type === EntryType::Reversal && $event->to === EntryStatus::Posted
            && $entry->original->type === EntryType::Invoice) {
            $request = $this->close($entry->reverses_entry_id, Status::Reversed, $event->actorId);
            $this->openItems->lock([$request->openItem->id])->each(fn (OpenItem $item) => $this->openItems->reverse($item));
        }
    }

    private function posted(Entry $entry, int $actorId): void
    {
        $request = $this->request($entry->id);
        $payload = $request->payload;
        // Dòng 131 hoặc 331 là dòng duy nhất có đối tượng.
        $line = $entry->lines->firstOrFail(fn ($line) => $line->partner_ref !== null);
        $total = $line->debit > 0 ? $line->debit : $line->credit;
        OpenItem::create(['unit_id' => $entry->unit_id, 'posting_request_id' => $request->id, 'account_id' => $line->account_id,
            'direction' => $request->source_type->direction(), 'partner_ref' => $payload['partner_ref'], 'partner_name' => $payload['partner_name'],
            'document_ref' => $payload['document_ref'], 'document_date' => $payload['document_date'], 'due_date' => $payload['due_date'] ?? null,
            'currency' => $entry->currency, 'original_amount' => $total, 'open_amount' => $total]);
        $this->move($request, Status::Posted, $actorId);
        $this->outbox->enqueue('posting.completed', $this->requests->source($request)
            + ['entry_id' => $entry->id, 'entry_no' => $entry->posting()->firstOrFail()->number()]);
    }

    /** Bút toán không còn hiệu lực. Đã có phiên bản mới hơn thì bản này nhường chỗ. */
    private function close(string $entryId, Status $status, int $actorId): PostingRequest
    {
        $request = $this->request($entryId);
        $newer = $this->requests->lockVersions($request)->contains(fn ($other) => $other->source_version > $request->source_version);
        $this->move($request, $newer ? Status::Superseded : $status, $actorId);

        return $request;
    }

    private function request(string $entryId): PostingRequest
    {
        return PostingRequest::query()->where('entry_id', $entryId)->lockForUpdate()->firstOrFail();
    }

    private function move(PostingRequest $request, Status $to, int $actorId): void
    {
        $from = $request->status;
        $request->update(['status' => $to]);
        $this->audit->record($request->unit_id, $actorId, 'posting_request', $request->id, $to->value, $from->value, $to->value);
    }
}
