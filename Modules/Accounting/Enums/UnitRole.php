<?php

namespace Modules\Accounting\Enums;

use Modules\Accounting\Enums\AccountingPermission as P;

/** Vai trò của một người TẠI một đơn vị, lưu ở acc_unit_members.role. */
enum UnitRole: string
{
    case Staff = 'staff';
    case Chief = 'chief';
    case Controller = 'controller';

    public function label(): string
    {
        return match ($this) {
            self::Staff => 'Kế toán viên',
            self::Chief => 'Kế toán trưởng',
            self::Controller => 'Kiểm soát viên',
        };
    }

    /** Vai trò spatie chứa danh sách quyền. KHÔNG gán vai trò này trực tiếp cho người dùng. */
    public function spatieName(): string
    {
        return 'accounting.'.$this->value;
    }

    /**
     * Nơi khai báo duy nhất của ma trận quyền; AccountingPermissionSeeder đọc từ đây.
     * Bản tạm theo docs/design/API.md, chờ duyệt G0-4 và G0-6.
     *
     * @return list<P>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Staff => [P::View, P::CreateEntries, P::CreatePayments, P::ReconcileBank, P::RequestAi],
            self::Chief => P::cases(),
            self::Controller => [P::View, P::ViewAudit],
        };
    }
}