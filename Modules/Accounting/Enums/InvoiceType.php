<?php

namespace Modules\Accounting\Enums;

/** Loại hóa đơn nhận từ Invoicing. */
enum InvoiceType: string
{
    case Sale = 'sales_invoice';
    case PurchaseGoods = 'purchase_goods';
    case PurchaseService = 'purchase_service';

    public function label(): string
    {
        return match ($this) {
            self::Sale => 'Hóa đơn bán',
            self::PurchaseGoods => 'Hóa đơn mua hàng',
            self::PurchaseService => 'Hóa đơn mua dịch vụ',
        };
    }

    public function direction(): DebtDirection
    {
        return $this === self::Sale ? DebtDirection::Receivable : DebtDirection::Payable;
    }
}
