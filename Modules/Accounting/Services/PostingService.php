<?php

namespace Modules\Accounting\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Enums\AccountingPermission;
use Modules\Accounting\Enums\DocumentType;
use Modules\Accounting\Enums\EntryStatus;
use Modules\Accounting\Enums\EntryType;
use Modules\Accounting\Exceptions\AccountingException;
use Modules\Accounting\Models\Currency;
use Modules\Accounting\Models\Entry;
use Modules\Accounting\Models\Posting;
use Modules\Accounting\Models\Reversal;
use Modules\Accounting\Models\UnitMember;
use Modules\Accounting\Support\Money;

/** Duyệt ghi sổ và từ chối (ACC-MF-01 bước 4, 5). Nơi duy nhất được thêm dòng vào acc_postings. */
final class PostingService
{
    public function __construct(
        private UnitAccess $access,
        private Periods $periods,
        private Sequences $sequences,
        private EntryRules $rules,
        private Audit $audit,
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
            $this->assertWithinLimit($user, $entry, $total);
            if ($entry->type === EntryType::Reversal) {
                $this->markReversed($entry);
            }

            $posting = Posting::create([
                'entry_id' => $entry->id, 'unit_id' => $entry->unit_id, 'fiscal_year' => $period->fiscal_year,
                'entry_no' => $this->sequences->next($entry->unit_id, $period->fiscal_year, DocumentType::Entry),
                'posted_by' => $user->id, 'posted_at' => now(),
            ]);
            $this->move($user, $entry, EntryStatus::Posted, 'posted');

            return $posting;
        }, 3); // Hai giao dịch khóa chéo nhau thì tự thử lại.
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

    /** approval_limit để trống là không giới hạn. Người có nhiều vai trò thì lấy hạn mức cao nhất. */
    private function assertWithinLimit(User $user, Entry $entry, Money $total): void
    {
        $limits = UnitMember::query()->where('unit_id', $entry->unit_id)->where('user_id', $user->id)->get()
            ->filter(fn (UnitMember $member) => in_array(AccountingPermission::ApproveEntries, $member->role->permissions(), true))
            ->pluck('approval_limit');
        if ($limits->isEmpty() || $limits->contains(null)) {
            return;
        }
        $currency = Currency::query()->findOrFail($entry->currency);
        foreach ($limits as $limit) {
            if ($total->compare(Money::of($limit, $currency)) <= 0) {
                return;
            }
        }
        throw new AccountingException('exceeds_limit', "Số tiền {$total->format()} vượt hạn mức duyệt của bạn.");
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

        return $entry;
    }
}
