<?php

namespace Modules\Accounting\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;
use Modules\Accounting\Enums\OpenItemStatus;
use Modules\Accounting\Exceptions\AccountingException;
use Modules\Accounting\Models\OpenItem;
use Modules\Accounting\Support\Money;

/**
 * Nơi duy nhất đổi số tiền của khoản nợ. Luôn giữ 0 <= giữ chỗ <= còn nợ <= ban đầu.
 * Các hàm này phải gọi trong transaction, sau khi đã khóa bằng lock().
 */
final class OpenItems
{
    /**
     * Khóa các khoản nợ theo thứ tự id, để hai giao dịch không khóa chéo nhau.
     *
     * @param  list<string>  $ids
     * @return Collection<string, OpenItem>
     */
    public function lock(array $ids): Collection
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Khóa khoản nợ phải nằm trong transaction.');
        }

        return OpenItem::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    }

    /** Giữ chỗ khi duyệt chi. Người đến sau thấy phần còn lại đã giảm. */
    public function reserve(OpenItem $item, Money $amount): void
    {
        $this->assertAvailable($item, $amount);
        $this->save($item, $item->money('open_amount'), $item->money('reserved_amount')->plus($amount));
    }

    /** Trả lại phần giữ chỗ khi hủy đề nghị chưa chi. */
    public function release(OpenItem $item, Money $amount): void
    {
        $this->save($item, $item->money('open_amount'), $item->money('reserved_amount')->minus($amount));
    }

    /** Giảm nợ khi Invoicing xác nhận đã phân bổ. */
    public function settle(OpenItem $item, Money $amount): void
    {
        $this->save($item, $item->money('open_amount')->minus($amount), $item->money('reserved_amount')->minus($amount));
    }

    /** Bút toán hóa đơn bị đảo thì khoản nợ hết hiệu lực. Đã trả hoặc đang giữ chỗ thì không cho đảo. */
    public function reverse(OpenItem $item): void
    {
        $zero = $item->money('reserved_amount')->minus($item->money('reserved_amount'));
        if (! $item->money('reserved_amount')->equals($zero) || ! $item->money('open_amount')->equals($item->money('original_amount'))) {
            throw new AccountingException('open_item_in_use', "Hóa đơn {$item->document_ref} đang có đề nghị chi hoặc đã trả một phần.");
        }
        $this->save($item, $zero, $zero, OpenItemStatus::Reversed);
    }

    public function assertAvailable(OpenItem $item, Money $amount): void
    {
        if ($item->status === OpenItemStatus::Reversed || $amount->compare($item->available()) > 0) {
            throw new AccountingException('exceeds_open_amount',
                "Hóa đơn {$item->document_ref} chỉ còn {$item->available()->format()} chưa có đề nghị chi.");
        }
    }

    private function save(OpenItem $item, Money $open, Money $reserved, ?OpenItemStatus $status = null): void
    {
        $original = $item->money('original_amount');
        $zero = $original->minus($original);
        if ($reserved->compare($zero) < 0 || $reserved->compare($open) > 0 || $open->compare($original) > 0) {
            throw new LogicException("Số tiền của khoản nợ {$item->id} không hợp lệ.");
        }
        $item->open_amount = $open->toDatabase();
        $item->reserved_amount = $reserved->toDatabase();
        $item->status = $status ?? match (true) {
            $open->equals($zero) => OpenItemStatus::Settled,
            $open->equals($original) => OpenItemStatus::Open,
            default => OpenItemStatus::Partial,
        };
        $item->version++;
        $item->save();
    }
}
