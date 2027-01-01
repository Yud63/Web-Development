<?php

namespace Modules\Accounting\Services;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Enums\AccountingPermission;
use Modules\Accounting\Enums\EntryStatus;
use Modules\Accounting\Enums\EntryType;
use Modules\Accounting\Events\EntryStatusChanged;
use Modules\Accounting\Exceptions\AccountingException;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Models\Entry;
use Modules\Accounting\Models\Unit;

/** Lập, sửa, gửi duyệt, hủy bút toán (ACC-MF-01 bước 1 đến 4). Chỉ người lập được thao tác. */
final class EntryService
{
    public function __construct(
        private UnitAccess $access,
        private Periods $periods,
        private EntryRules $rules,
        private Audit $audit,
    ) {}

    /**
     * Lập bản nháp. Gửi lại cùng $key và cùng nội dung thì trả về bản đã có.
     * $data: entry_date, description, document_ref, document_date, lines[].
     */
    public function create(User $user, int $unitId, array $data, string $key, EntryType $type = EntryType::Manual, ?Entry $original = null): Entry
    {
        $unit = $this->access->authorize($user, $unitId, AccountingPermission::CreateEntries);
        $hash = hash('sha256', json_encode([$type->value, $original?->id, $data]));
        $identity = ['unit_id' => $unitId, 'created_by' => $user->id, 'idempotency_key' => $key];
        if ($existing = Entry::query()->where($identity)->first()) {
            return $this->sameRequest($existing, $hash);
        }

        try {
            return DB::transaction(function () use ($user, $unit, $data, $type, $original, $hash, $identity): Entry {
                if ($type === EntryType::Opening) {
                    $this->assertNoOpening($unit->id);
                }
                $entry = new Entry($identity + ['type' => $type, 'currency' => $unit->base_currency,
                    'request_hash' => $hash, 'reverses_entry_id' => $original?->id]);
                $this->write($entry, $data);
                $this->audit->record($unit->id, $user->id, 'entry', $entry->id, 'created', null, EntryStatus::Draft->value);

                return $entry->load('lines');
            });
        } catch (UniqueConstraintViolationException $e) {
            // Hai yêu cầu giống nhau đến cùng lúc: người sau nhận kết quả của người trước.
            $existing = Entry::query()->where($identity)->first() ?? throw $e;

            return $this->sameRequest($existing, $hash);
        }
    }

    /** Sửa bản nháp hoặc bản bị từ chối. Bản bị từ chối trở lại trạng thái nháp. */
    public function update(User $user, string $id, int $version, array $data): Entry
    {
        return DB::transaction(function () use ($user, $id, $version, $data): Entry {
            $entry = $this->lockOwn($user, $id, $version, [EntryStatus::Draft, EntryStatus::Rejected]);
            if (in_array($entry->type, [EntryType::Reversal, EntryType::Invoice], true)) {
                // Bản đảo phải ngược đúng bút toán gốc, bút toán hóa đơn phải khớp hóa đơn: không cho sửa dòng.
                $data['lines'] = $entry->lines->map->only(['account_id', 'partner_type', 'partner_ref',
                    'partner_name', 'description', 'debit', 'credit'])->all();
            }
            $from = $entry->status;
            $entry->status = EntryStatus::Draft;
            $entry->version++;
            $this->write($entry, $data);
            $this->audit->record($entry->unit_id, $user->id, 'entry', $entry->id, 'updated', $from->value, EntryStatus::Draft->value);

            return $entry->load('lines');
        });
    }

    public function submit(User $user, string $id, int $version): Entry
    {
        return DB::transaction(function () use ($user, $id, $version): Entry {
            $entry = $this->lockOwn($user, $id, $version, [EntryStatus::Draft]);
            $this->rules->assertPostable($entry);
            $period = $this->periods->forDate($entry->unit_id, $entry->entry_date->toDateString());
            if (! $period->status->acceptsPosting()) {
                throw new AccountingException('period_closed', "Kỳ {$period->period_no}/{$period->fiscal_year} đã khóa.");
            }

            return $this->move($user, $entry, EntryStatus::Submitted, 'submitted');
        });
    }

    public function cancel(User $user, string $id, int $version, string $reason): Entry
    {
        if (trim($reason) === '') {
            throw new AccountingException('reason_required', 'Hủy bút toán phải có lý do.');
        }

        return DB::transaction(fn (): Entry => $this->move($user,
            $this->lockOwn($user, $id, $version, [EntryStatus::Draft]), EntryStatus::Cancelled, 'cancelled', trim($reason)));
    }

    /** Khóa dòng bút toán rồi mới kiểm tra người lập, version và trạng thái. */
    private function lockOwn(User $user, string $id, int $version, array $allowed): Entry
    {
        $entry = Entry::visibleTo($user)->lockForUpdate()->findOrFail($id);
        $this->access->authorize($user, $entry->unit_id, AccountingPermission::CreateEntries);
        abort_unless($entry->created_by === $user->id, 403, 'Chỉ người lập được sửa, gửi hoặc hủy bút toán.');
        if (! in_array($entry->status, $allowed, true)) {
            throw new AccountingException('invalid_transition', 'Trạng thái hiện tại không cho phép thao tác này.');
        }
        if ($entry->version !== $version) {
            throw new AccountingException('version_conflict', 'Bút toán đã được thay đổi sau khi bạn mở.');
        }

        return $entry->load('lines');
    }

    private function write(Entry $entry, array $data): void
    {
        $period = $this->periods->forDate($entry->unit_id, $data['entry_date']);
        $entry->fill(['period_id' => $period->id] + array_intersect_key($data,
            array_flip(['entry_date', 'description', 'document_ref', 'document_date'])));
        $ownAccounts = Account::query()->where('unit_id', $entry->unit_id)->pluck('id')->all();
        $rows = [];
        foreach (array_values($data['lines']) as $i => $line) {
            $no = $i + 1;
            if (! in_array((int) $line['account_id'], $ownAccounts, true)) {
                throw new AccountingException('invalid_line', "Dòng $no: tài khoản không có trong đơn vị này.");
            }
            $zero = $this->rules->money('0', $entry->currency, $no);
            $debit = $this->rules->money($line['debit'] ?? '0', $entry->currency, $no);
            $credit = $this->rules->money($line['credit'] ?? '0', $entry->currency, $no);
            // Đúng một bên lớn hơn 0, bên còn lại bằng 0.
            if ([$debit->compare($zero), $credit->compare($zero)] !== [1, 0] && [$debit->compare($zero), $credit->compare($zero)] !== [0, 1]) {
                throw new AccountingException('invalid_line', "Dòng $no: nhập số tiền ở đúng một bên Nợ hoặc Có.");
            }
            $rows[] = ['line_no' => $no, 'debit' => $debit->toDatabase(), 'credit' => $credit->toDatabase(),
                'debit_base' => $debit->toDatabase(), 'credit_base' => $credit->toDatabase()]
                + array_intersect_key($line, array_flip(['account_id', 'partner_type', 'partner_ref', 'partner_name', 'description']));
        }
        $entry->save();
        $entry->lines()->delete();
        $entry->lines()->createMany($rows);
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

    /** Khóa đơn vị để hai người không cùng nhập số dư đầu kỳ. */
    private function assertNoOpening(int $unitId): void
    {
        Unit::query()->lockForUpdate()->findOrFail($unitId);
        if (Entry::query()->where('unit_id', $unitId)->where('type', EntryType::Opening)
            ->where('status', '!=', EntryStatus::Cancelled)->lockForUpdate()->exists()) {
            throw new AccountingException('opening_exists', 'Đơn vị đã có bút toán số dư đầu kỳ.');
        }
    }

    private function sameRequest(Entry $entry, string $hash): Entry
    {
        if ($entry->request_hash !== $hash) {
            throw new AccountingException('idempotency_mismatch', 'Mã yêu cầu này đã dùng cho nội dung khác.');
        }

        return $entry->load('lines');
    }
}
