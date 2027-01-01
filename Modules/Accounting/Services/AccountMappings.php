<?php

namespace Modules\Accounting\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Enums\AccountingPermission;
use Modules\Accounting\Enums\InvoicePart;
use Modules\Accounting\Enums\InvoiceType;
use Modules\Accounting\Exceptions\AccountingException;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Models\AccountMapping;

/** Bảng chọn tài khoản theo loại hóa đơn. Thiếu dòng nào thì báo lỗi, không tự đoán. */
final class AccountMappings
{
    /** Trưởng nhóm chốt 01/01/2027, chưa phải giảng viên duyệt. */
    private const DEFAULTS = [
        'sales_invoice' => ['total' => '131', 'net' => '511', 'tax' => '33311'],
        'purchase_goods' => ['net' => '156', 'tax' => '1331', 'total' => '331'],
        'purchase_service' => ['net' => '642', 'tax' => '1331', 'total' => '331'],
    ];

    public function __construct(private Accounts $accounts, private UnitAccess $access, private Audit $audit) {}

    /** Nạp bảng mặc định cho một đơn vị. Chạy lại không ghi đè lựa chọn đã có. */
    public function loadDefaults(int $unitId): void
    {
        DB::transaction(function () use ($unitId): void {
            $ids = Account::query()->where('unit_id', $unitId)->pluck('id', 'code');
            foreach (self::DEFAULTS as $type => $parts) {
                foreach ($parts as $part => $code) {
                    if (isset($ids[$code])) {
                        AccountMapping::firstOrCreate(['unit_id' => $unitId, 'document_type' => $type, 'line_kind' => $part],
                            ['account_id' => $ids[$code]]);
                    }
                }
            }
        });
    }

    /** Tài khoản đã chọn, hoặc lỗi mapping_missing. */
    public function account(int $unitId, InvoiceType $type, InvoicePart $part): Account
    {
        $mapping = AccountMapping::query()->where('unit_id', $unitId)
            ->where('document_type', $type)->where('line_kind', $part)->first();
        if (! $mapping) {
            throw new AccountingException('mapping_missing', "{$type->label()}: chưa chọn tài khoản cho phần \"{$part->label()}\".");
        }

        return $this->accounts->postable($unitId, $mapping->account_id);
    }

    /** Chỉ người có quyền duyệt bút toán được đổi. Bút toán đã lập không bị ảnh hưởng. */
    public function set(User $user, int $unitId, InvoiceType $type, InvoicePart $part, int $accountId): AccountMapping
    {
        $this->access->authorize($user, $unitId, AccountingPermission::ApproveEntries);
        $account = $this->accounts->postable($unitId, $accountId);
        if ($part === InvoicePart::Total && ! str_starts_with($account->code, $type === InvoiceType::Sale ? '131' : '331')) {
            throw new AccountingException('account_not_postable', 'Phần tổng phải vào tài khoản 131 (bán) hoặc 331 (mua).');
        }

        return DB::transaction(function () use ($user, $unitId, $type, $part, $account): AccountMapping {
            $mapping = AccountMapping::updateOrCreate(['unit_id' => $unitId, 'document_type' => $type, 'line_kind' => $part],
                ['account_id' => $account->id]);
            $this->audit->record($unitId, $user->id, 'account_mapping', $mapping->id, 'updated',
                reason: "{$type->label()}, {$part->label()}: {$account->code}");

            return $mapping;
        });
    }
}
