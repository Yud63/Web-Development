<?php

namespace Modules\Accounting\Enums;

/** Ba phần tiền của một hóa đơn, mỗi phần vào một tài khoản (acc_account_mappings.line_kind). */
enum InvoicePart: string
{
    case Net = 'net';
    case Tax = 'tax';
    case Total = 'total';

    public function label(): string
    {
        return match ($this) {
            self::Net => 'Tiền trước thuế',
            self::Tax => 'Tiền thuế',
            self::Total => 'Tổng phải thu hoặc phải trả',
        };
    }
}
