<?php

namespace Modules\Accounting\Enums;

/** Trạng thái đề nghị chi, theo docs/design/STATES.md. */
enum PaymentStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Rejected = 'rejected';
    case AwaitingPayment = 'awaiting_payment';
    case Paid = 'paid';
    case Allocated = 'allocated';
    case Cancelled = 'cancelled';

    /** Người lập còn sửa được nội dung. */
    public function editable(): bool
    {
        return $this === self::Draft || $this === self::Rejected;
    }
}
