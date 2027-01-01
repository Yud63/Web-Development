<?php

namespace Modules\Accounting\Enums;

/** Chiều công nợ: khách nợ mình, hay mình nợ nhà cung cấp. */
enum DebtDirection: string
{
    case Receivable = 'receivable';
    case Payable = 'payable';

    public function label(): string
    {
        return $this === self::Receivable ? 'Phải thu' : 'Phải trả';
    }

    /** Giá trị cột partner_type ở dòng bút toán. */
    public function partnerType(): string
    {
        return $this === self::Receivable ? 'customer' : 'supplier';
    }
}
