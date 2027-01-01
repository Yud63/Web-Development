<?php

namespace Modules\Accounting\Enums;

/** Trạng thái yêu cầu hạch toán hóa đơn, theo docs/design/STATES.md. */
enum PostingRequestStatus: string
{
    case Received = 'received';
    case Held = 'held';
    case Drafted = 'drafted';
    case Posted = 'posted';
    case NeedsAdjustment = 'needs_adjustment';
    case Superseded = 'superseded'; // đã có phiên bản mới hơn thay thế
    case Reversed = 'reversed';

    /** Kế toán viên còn bấm "Lập bút toán" được. */
    public function draftable(): bool
    {
        return in_array($this, [self::Received, self::Held, self::NeedsAdjustment], true);
    }
}
