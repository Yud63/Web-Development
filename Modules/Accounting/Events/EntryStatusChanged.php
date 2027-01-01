<?php

namespace Modules\Accounting\Events;

use Modules\Accounting\Enums\EntryStatus;
use Modules\Accounting\Models\Entry;

/**
 * Bút toán vừa đổi trạng thái. Phát ra BÊN TRONG transaction, nên nơi nghe mà báo lỗi
 * thì cả thao tác được hủy, không có chuyện ghi sổ xong mà thiếu công nợ.
 */
final class EntryStatusChanged
{
    public function __construct(public readonly Entry $entry, public readonly EntryStatus $to, public readonly int $actorId) {}
}
