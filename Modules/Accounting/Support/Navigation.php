<?php

namespace Modules\Accounting\Support;

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Modules\Accounting\Enums\AccountingPermission as P;
use Modules\Accounting\Models\Unit;
use Modules\Accounting\Services\UnitAccess;

/** Menu của phân hệ. Chỉ để ẩn hiện; mỗi màn hình vẫn phải gọi UnitAccess::authorize(). */
final class Navigation
{
    /** [nhãn, mô tả, tên route, quyền]. Route chưa có thì mục hiện "Đang làm" và không bấm được. */
    private const ITEMS = [
        ['Bút toán', 'Lập, duyệt và xem sổ tài khoản', 'modules.accounting.entries.index', P::View],
        ['Sổ tài khoản', 'Số dư và phát sinh của từng tài khoản', 'modules.accounting.ledger.index', P::View],
        ['Công nợ', 'Ghi nhận công nợ từ hóa đơn', 'modules.accounting.open-items.index', P::View],
        ['Chi trả', 'Đề nghị và duyệt chi nhà cung cấp', 'modules.accounting.payments.index', P::View],
        ['Đối soát ngân hàng', 'Nhập sao kê và ghép với sổ sách', 'modules.accounting.bank.statements.index', P::View],
        ['Khóa kỳ và báo cáo', 'Khóa kỳ, xem báo cáo đã chốt', 'modules.accounting.reports.index', P::View],
        ['Nhật ký', 'Ai đã làm gì, lúc nào', 'modules.accounting.audits.index', P::ViewAudit],
    ];

    public function __construct(private UnitAccess $access) {}

    /** @return list<array{label: string, description: string, url: ?string, active: bool}> */
    public function for(User $user, ?Unit $unit): array
    {
        $items = [];
        foreach (self::ITEMS as [$label, $description, $route, $permission]) {
            if ($unit && $this->access->allows($user, $unit, $permission)) {
                $items[] = [
                    'label' => $label,
                    'description' => $description,
                    'url' => Route::has($route) ? route($route) : null,
                    'active' => request()->routeIs(preg_replace('/index$/', '*', $route)),
                ];
            }
        }

        return $items;
    }
}
