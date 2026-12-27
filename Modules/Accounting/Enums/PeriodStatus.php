<?php

namespace Modules\Accounting\Enums;

/** Trạng thái kỳ kế toán, theo docs/design/STATES.md. Việc chuyển trạng thái thuộc ACC-CHG-05. */
enum PeriodStatus: string
{
    case Open = 'open';
    case Reconciling = 'reconciling';
    case Closed = 'closed';

    /** Đang đối soát vẫn ghi sổ được, để xử lý chênh lệch. */
    public function acceptsPosting(): bool
    {
        return $this !== self::Closed;
    }
}
