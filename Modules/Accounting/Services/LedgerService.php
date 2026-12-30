<?php

namespace Modules\Accounting\Services;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Enums\AccountingPermission;
use Modules\Accounting\Enums\EntryType;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Models\Currency;
use Modules\Accounting\Models\Posting;
use Modules\Accounting\Support\Money;

/**
 * Sổ tài khoản. Luôn tính từ acc_entry_lines nối acc_postings, nên bút toán chưa ghi sổ không bao giờ lọt vào.
 * Số dư = Nợ trừ Có; số âm nghĩa là dư Có.
 */
final class LedgerService
{
    public function __construct(private UnitAccess $access) {}

    /** @return array{account: Account, opening: Money, rows: list<array>, debit: Money, credit: Money, closing: Money} */
    public function account(User $user, int $unitId, int $accountId, string $from, string $to): array
    {
        $unit = $this->access->authorize($user, $unitId, AccountingPermission::View);
        $account = Account::query()->where('unit_id', $unitId)->findOrFail($accountId);
        $currency = Currency::query()->findOrFail($unit->base_currency);
        $lines = fn (): Builder => DB::table('acc_entry_lines as l')
            ->join('acc_entries as e', 'e.id', '=', 'l.entry_id')
            ->join('acc_postings as p', 'p.entry_id', '=', 'l.entry_id')
            ->where('p.unit_id', $unitId)->where('l.account_id', $accountId);

        // Đầu kỳ = mọi dòng trước ngày bắt đầu, cộng bút toán "Số dư đầu kỳ" nằm trong khoảng đang xem.
        $sum = $lines()->where(fn ($q) => $q->where('e.entry_date', '<', $from)
            ->orWhere(fn ($q) => $q->where('e.type', EntryType::Opening->value)->where('e.entry_date', '<=', $to)))
            ->selectRaw('COALESCE(SUM(l.debit_base), 0) as d, COALESCE(SUM(l.credit_base), 0) as c')->first();
        $opening = Money::of((string) $sum->d, $currency)->minus(Money::of((string) $sum->c, $currency));

        $debit = $credit = Money::of('0', $currency);
        $balance = $opening;
        $rows = [];
        $found = $lines()->whereBetween('e.entry_date', [$from, $to])->where('e.type', '!=', EntryType::Opening->value)
            ->orderBy('e.entry_date')->orderBy('p.fiscal_year')->orderBy('p.entry_no')->orderBy('l.line_no')
            ->get(['l.entry_id', 'e.entry_date', 'e.description', 'e.document_ref', 'l.partner_name',
                'l.debit_base', 'l.credit_base', 'p.fiscal_year', 'p.entry_no']);
        foreach ($found as $row) {
            [$d, $c] = [Money::of((string) $row->debit_base, $currency), Money::of((string) $row->credit_base, $currency)];
            [$debit, $credit, $balance] = [$debit->plus($d), $credit->plus($c), $balance->plus($d)->minus($c)];
            $rows[] = ['entry_id' => $row->entry_id, 'date' => substr($row->entry_date, 0, 10),
                'number' => (new Posting(['fiscal_year' => $row->fiscal_year, 'entry_no' => $row->entry_no]))->number(),
                'document_ref' => $row->document_ref, 'description' => $row->description, 'partner' => $row->partner_name,
                'debit' => $d, 'credit' => $c, 'balance' => $balance];
        }

        return ['account' => $account, 'opening' => $opening, 'rows' => $rows,
            'debit' => $debit, 'credit' => $credit, 'closing' => $balance];
    }
}
