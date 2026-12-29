<?php

namespace Modules\Accounting\Enums;

/** Loại bút toán. Giai đoạn 2 dùng Manual, Opening, Reversal; các loại còn lại cho giai đoạn sau. */
enum EntryType: string
{
    case Manual = 'manual';
    case Opening = 'opening';
    case Reversal = 'reversal';
    case Invoice = 'invoice';
    case Payment = 'payment';
    case BankFee = 'bank_fee';

    public function label(): string
    {
        return match ($this) {
            self::Manual => 'Bút toán thường',
            self::Opening => 'Số dư đầu kỳ',
            self::Reversal => 'Bút toán đảo',
            self::Invoice => 'Hóa đơn',
            self::Payment => 'Chi trả',
            self::BankFee => 'Phí ngân hàng',
        };
    }
}
