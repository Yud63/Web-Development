<?php

namespace Modules\Accounting\Tests;

use App\Models\User;
use Closure;
use Illuminate\Support\Str;
use Modules\Accounting\Database\Seeders\AccountingCurrencySeeder;
use Modules\Accounting\Database\Seeders\AccountingPermissionSeeder;
use Modules\Accounting\Enums\DocumentType;
use Modules\Accounting\Enums\EntryStatus;
use Modules\Accounting\Enums\UnitRole;
use Modules\Accounting\Exceptions\AccountingException;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Models\Entry;
use Modules\Accounting\Models\Period;
use Modules\Accounting\Models\Posting;
use Modules\Accounting\Models\Unit;
use Modules\Accounting\Models\UnitMember;
use Modules\Accounting\Services\Accounts;
use Modules\Accounting\Services\Periods;
use Modules\Accounting\Services\Sequences;
use RuntimeException;

/**
 * Dữ liệu thử cho Giai đoạn 2. Tạo thẳng bút toán ở trạng thái cần có,
 * nên mỗi phần kiểm thử được mà không phải chờ phần khác.
 */
final class EntryFactory
{
    public Unit $unit;

    public User $staff;

    public User $chief;

    public User $chief2;

    public User $controller;

    public function __construct(public Harness $t, string $code = 'T-BT')
    {
        (new AccountingPermissionSeeder)->run();
        (new AccountingCurrencySeeder)->run();
        $this->unit = Unit::create(['code' => $code, 'name' => "Đơn vị $code", 'base_currency' => 'VND', 'timezone' => 'Asia/Ho_Chi_Minh']);
        app(Accounts::class)->loadDefaults($this->unit->id);
        app(Periods::class)->createYear($this->unit->id, 2026);
        $this->staff = $this->member(UnitRole::Staff);
        $this->chief = $this->member(UnitRole::Chief);
        $this->chief2 = $this->member(UnitRole::Chief);
        $this->controller = $this->member(UnitRole::Controller);
    }

    public function member(UnitRole $role): User
    {
        $user = $this->t->user();
        UnitMember::create(['unit_id' => $this->unit->id, 'user_id' => $user->id, 'role' => $role]);

        return $user;
    }

    public function account(string $code): int
    {
        return Account::where('unit_id', $this->unit->id)->where('code', $code)->firstOrFail()->id;
    }

    /** Một dòng dữ liệu nhập: line('111', nợ, có, đối tượng). */
    public function line(string $code, string $debit, string $credit, ?string $partner = null): array
    {
        return ['account_id' => $this->account($code), 'debit' => $debit, 'credit' => $credit, 'description' => null,
            'partner_type' => $partner ? 'customer' : null, 'partner_ref' => $partner, 'partner_name' => $partner];
    }

    /** Dữ liệu nhập hợp lệ: Nợ 111 / Có 511. */
    public function data(array $override = [], string $amount = '500000'): array
    {
        return $override + ['entry_date' => '2026-03-10', 'description' => 'Thu tiền bán hàng',
            'document_ref' => 'PT-01', 'document_date' => '2026-03-10',
            'lines' => [$this->line('111', $amount, '0'), $this->line('511', '0', $amount)]];
    }

    /** Ghi thẳng vào database, không qua service. Posted thì có luôn dòng ở acc_postings. */
    public function entry(EntryStatus $status = EntryStatus::Draft, array $override = [], array $lines = []): Entry
    {
        $data = $this->data();
        $date = $override['entry_date'] ?? $data['entry_date'];
        $period = app(Periods::class)->forDate($this->unit->id, $date);
        $entry = Entry::create($override + ['unit_id' => $this->unit->id, 'period_id' => $period->id, 'entry_date' => $date,
            'type' => 'manual', 'description' => $data['description'], 'document_ref' => $data['document_ref'],
            'document_date' => $data['document_date'], 'currency' => 'VND', 'status' => $status, 'created_by' => $this->staff->id,
            'idempotency_key' => (string) Str::uuid(), 'request_hash' => str_repeat('0', 64)]);
        foreach ($lines ?: $data['lines'] as $i => $line) {
            $entry->lines()->create($line + ['line_no' => $i + 1, 'debit_base' => $line['debit'], 'credit_base' => $line['credit']]);
        }
        if ($status === EntryStatus::Posted) {
            Posting::create(['entry_id' => $entry->id, 'unit_id' => $this->unit->id, 'fiscal_year' => $period->fiscal_year,
                'entry_no' => app(Sequences::class)->next($this->unit->id, $period->fiscal_year, DocumentType::Entry),
                'posted_by' => $this->chief->id, 'posted_at' => now()]);
        }

        return $entry->fresh();
    }

    public function closePeriod(int $no): void
    {
        Period::where('unit_id', $this->unit->id)->where('period_no', $no)->update(['status' => 'closed']);
    }

    /** Thao tác phải báo đúng mã lỗi nghiệp vụ. */
    public function fails(string $code, Closure $action, string $label): void
    {
        try {
            $action();
        } catch (AccountingException $e) {
            $this->t->check($e->errorCode === $code, "$label (nhận {$e->errorCode}, cần $code)");

            return;
        }
        throw new RuntimeException("$label (không báo lỗi)");
    }
}
