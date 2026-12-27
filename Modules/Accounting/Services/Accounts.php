<?php

namespace Modules\Accounting\Services;

use Illuminate\Support\Facades\DB;
use Modules\Accounting\Exceptions\AccountingException;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Support\DefaultAccounts;

/** Danh mục tài khoản của từng đơn vị. Quyền phải được kiểm tra trước khi gọi. */
final class Accounts
{
    /** Nạp tài khoản mẫu cho một đơn vị. Chạy lại không ghi đè tài khoản đã có. */
    public function loadDefaults(int $unitId): void
    {
        DB::transaction(function () use ($unitId): void {
            $parents = array_filter(array_column(DefaultAccounts::LIST, 4));
            $ids = [];
            foreach (DefaultAccounts::LIST as [$code, $name, $type, $side, $parent]) {
                $ids[$code] = Account::firstOrCreate(['unit_id' => $unitId, 'code' => $code], [
                    'name' => $name,
                    'type' => $type,
                    'normal_side' => $side,
                    'parent_id' => $parent === null ? null : $ids[$parent],
                    'is_postable' => ! in_array($code, $parents, true),
                ])->id;
            }
        });
    }

    /** Tài khoản dùng được cho dòng bút toán, hoặc lỗi account_not_postable. */
    public function postable(int $unitId, int $accountId): Account
    {
        $account = Account::query()->where('unit_id', $unitId)->find($accountId);
        if (! $account) {
            throw new AccountingException('account_not_postable', 'Tài khoản không có trong đơn vị này.');
        }
        if (! $account->is_postable) {
            throw new AccountingException('account_not_postable', "Tài khoản {$account->code} là tài khoản tổng hợp, hãy chọn tài khoản chi tiết.");
        }
        if (! $account->is_active) {
            throw new AccountingException('account_not_postable', "Tài khoản {$account->code} đã ngừng dùng.");
        }

        return $account;
    }
}
