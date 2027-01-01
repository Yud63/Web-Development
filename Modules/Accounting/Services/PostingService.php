<?php

namespace Modules\Accounting\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use LogicException;
use Modules\Accounting\Enums\AccountingPermission;
use Modules\Accounting\Enums\DocumentType;
use Modules\Accounting\Enums\EntryStatus;
use Modules\Accounting\Enums\EntryType;
use Modules\Accounting\Events\EntryStatusChanged;
use Modules\Accounting\Exceptions\AccountingException;
use Modules\Accounting\Models\Entry;
use Modules\Accounting\Models\Period;
use Modules\Accounting\Models\Posting;
use Modules\Accounting\Models\Reversal;

/** Duyệt ghi sổ và từ chối (ACC-MF-01 bước 4, 5). Nơi duy nhất được thêm dòng vào acc_postings. */
final class PostingService
{
    public function __construct(
        private UnitAccess $access,
        private Periods $periods,
        private Sequences $sequences,
        private EntryRules $rules,
        private Audit $audit,
        private ApprovalLimit $limits,
    ) {}

    /** Duyệt và ghi sổ trong một transaction. Lỗi ở bước nào thì bút toán vẫn giữ nguyên "Chờ duyệt". */
    public function approve(User $user, string $id, int $version): Posting
    {
        return DB::transaction(function () use ($user, $id, $version): Posting {
            $entry = $this->find($user, $id);
            // Khóa kỳ trước, bút toán sau: đúng "Thứ tự khóa dòng" trong ERD.md.
            $period = $this->periods->forPosting($entry->unit_id, $entry->entry_date->toDateString());
            $entry = $this->lock($entry, $version);
            if ($entry->created_by === $user->id) { // Áp dụng cả Kế toán trưởng và Super Admin.
                throw new AccountingException('self_approval', 'Người lập không được tự duyệt.');
            }
            $total = $this->rules->assertPostable($entry);
            $this->limits->assertWithin($user, $entry->unit_id, AccountingPermission::ApproveEntries, $total);
            if ($entry->type === EntryType::Reversal) {
                $this->markReversed($entry);
            }

            return $this->post($user, $entry, $period, $user->id);
        }, 3); // Hai giao dịch khóa chéo nhau thì tự thử lại.
    }

    /**
     * Ghi sổ ngay bút toán chi vừa lập (ACC-MF-03 bước 5). Không duyệt lần hai vì đề nghị chi đã được
     * $approverId duyệt; người đó được ghi là người duyệt của bút toán.
     */
    public function postPayment(User $user, Entry $entry, int $approverId): Posting
    {
        if (DB::transactionLevel() === 0 || $entry->type !== EntryType::Payment || $entry->status !== EntryStatus::Draft) {
            throw new LogicException('Chỉ dùng cho bút toán chi vừa lập trong cùng transaction.');
        }
        $period = $this->periods->forPosting($entry->unit_id, $entry->entry_date->toDateString());
        $this->rules->assertPostable($entry);

        return $this->post($user, $entry, $period, $approverId);
    }

    public function reject(User $user, string $id, int $version, string $reason): Entry
    {
        if (trim($reason) === '') {
            throw new AccountingException('reason_required', 'Từ chối phải có lý do.');
        }

        return DB::transaction(function () use ($user, $id, $version, $reason): Entry {
            $entry = $this->lock($this->find($user, $id), $version);

            return $this->move($user, $entry, EntryStatus::Rejected, 'rejected', trim($reason));
        });
    }

    private function post(User $user, Entry $entry, Period $period, int $postedBy): Posting
    {
        $posting = Posting::create([
            'entry_id' => $entry->id, 'unit_id' => $entry->unit_id, 'fiscal_year' => $period->fiscal_year,
            'entry_no' => $this->sequences->next($entry->unit_id, $period->fiscal_year, DocumentType::Entry),
            'posted_by' => $postedBy, 'posted_at' => now(),
        ]);
        $this->move($user, $entry, EntryStatus::Posted, 'posted');

        return $posting;
    }

    private function find(User $user, string $id): Entry
    {
        $entry = Entry::visibleTo($user)->findOrFail($id);
        $this->access->authorize($user, $entry->unit_id, AccountingPermission::ApproveEntries);

        return $entry;
    }

    /** Khóa rồi đọc lại. Người duyệt thứ hai chờ ở đây, sau đó thấy trạng thái đã đổi. */
    private function lock(Entry $entry, int $version): Entry
    {
        $locked = Entry::query()->lockForUpdate()->findOrFail($entry->id);
        if ($locked->status !== EntryStatus::Submitted) {
            throw new AccountingException('invalid_transition', 'Bút toán không còn ở trạng thái chờ duyệt.');
        }
        if ($locked->version !== $version) {
            throw new AccountingException('version_conflict', 'Bút toán đã được thay đổi sau khi bạn mở.');
        }

        return $locked->setRelation('lines', $locked->lines()->lockForUpdate()->get());
    }

    /** Ghi nhận quan hệ đảo. Khóa bút toán gốc để hai bản đảo không cùng ghi sổ. */
    private function markReversed(Entry $entry): void
    {
        $original = Entry::query()->lockForUpdate()->findOrFail($entry->reverses_entry_id);
        if ($original->status !== EntryStatus::Posted) {
            throw new AccountingException('not_reversible', 'Bút toán gốc chưa được ghi sổ.');
        }
        if (Reversal::query()->where('original_entry_id', $original->id)->lockForUpdate()->exists()) {
            throw new AccountingException('already_reversed', 'Bút toán gốc đã được đảo.');
        }
        Reversal::create(['original_entry_id' => $original->id, 'reversal_entry_id' => $entry->id, 'reason' => $entry->description]);
    }

    private function move(User $user, Entry $entry, EntryStatus $to, string $event, ?string $reason = null): Entry
    {
        $from = $entry->status;
        $entry->status = $to;
        $entry->version++;
        $entry->save();
        $this->audit->record($entry->unit_id, $user->id, 'entry', $entry->id, $event, $from->value, $to->value, $reason);
        event(new EntryStatusChanged($entry, $to, $user->id));

        return $entry;
    }
}
