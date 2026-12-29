<?php

namespace Modules\Accounting\Enums;

/** Trạng thái bút toán, theo docs/design/STATES.md. */
enum EntryStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Posted = 'posted';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    /** Người lập còn sửa được nội dung. */
    public function editable(): bool
    {
        return $this === self::Draft || $this === self::Rejected;
    }
}
