<?php

namespace Modules\Accounting\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Enums\AccountingPermission;
use Modules\Accounting\Enums\EntryStatus;
use Modules\Accounting\Enums\EntryType;
use Modules\Accounting\Exceptions\AccountingException;
use Modules\Accounting\Models\Entry;

/**
 * Lập bút toán đảo: đổi bên Nợ và Có của bút toán gốc. Bản đảo là bút toán nháp bình thường,
 * vẫn phải gửi duyệt; quan hệ đảo chỉ được ghi khi PostingService ghi sổ bản đảo.
 */
final class ReversalService
{
    public function __construct(private UnitAccess $access, private EntryService $entries) {}

    public function create(User $user, string $originalId, string $entryDate, string $reason, string $key): Entry
    {
        if (trim($reason) === '') {
            throw new AccountingException('reason_required', 'Đảo bút toán phải có lý do.');
        }

        return DB::transaction(function () use ($user, $originalId, $entryDate, $reason, $key): Entry {
            // Khóa bút toán gốc để hai người không cùng lập bản đảo.
            $original = Entry::visibleTo($user)->lockForUpdate()->findOrFail($originalId);
            $this->access->authorize($user, $original->unit_id, AccountingPermission::CreateEntries);
            if ($original->status !== EntryStatus::Posted) {
                throw new AccountingException('not_reversible', 'Chỉ đảo được bút toán đã ghi sổ.');
            }
            if ($original->type === EntryType::Payment) {
                throw new AccountingException('not_reversible', 'Giai đoạn 3 chưa hỗ trợ đảo bút toán chi, vì tiền đã chuyển và Invoicing đã được báo.');
            }
            // Bản đảo khác chưa bị hủy, trừ chính yêu cầu này được gửi lại.
            $exists = Entry::query()->where('reverses_entry_id', $original->id)
                ->where('status', '!=', EntryStatus::Cancelled)
                ->whereNot(fn ($q) => $q->where('created_by', $user->id)->where('idempotency_key', $key))
                ->lockForUpdate()->exists();
            if ($exists) {
                throw new AccountingException('already_reversed', 'Bút toán này đã có bản đảo.');
            }
            $lines = $original->lines->map(fn ($line) => [
                'account_id' => $line->account_id, 'debit' => $line->credit, 'credit' => $line->debit,
                'partner_type' => $line->partner_type, 'partner_ref' => $line->partner_ref,
                'partner_name' => $line->partner_name, 'description' => $line->description,
            ])->all();

            return $this->entries->create($user, $original->unit_id, [
                'entry_date' => $entryDate, 'description' => trim($reason), 'document_ref' => $original->document_ref,
                'document_date' => $original->document_date->toDateString(), 'lines' => $lines,
            ], $key, EntryType::Reversal, $original);
        });
    }
}
