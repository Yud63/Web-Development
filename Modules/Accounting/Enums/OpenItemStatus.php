<?php

namespace Modules\Accounting\Enums;

/** Trạng thái khoản nợ. Suy ra từ số tiền trong Services\OpenItems, không sửa tay. */
enum OpenItemStatus: string
{
    case Open = 'open';
    case Partial = 'partial';
    case Settled = 'settled';
    case Reversed = 'reversed';
}
