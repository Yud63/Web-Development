<?php

namespace Modules\Accounting\Services;

use InvalidArgumentException;
use Modules\Accounting\Exceptions\AccountingException;
use Modules\Accounting\Models\Currency;
use Modules\Accounting\Models\Entry;
use Modules\Accounting\Support\Money;

/** Quy tắc bút toán. Dùng hai lần: khi gửi duyệt và kiểm tra lại khi ghi sổ. */
final class EntryRules
{
    /** Tài khoản bắt buộc có đối tượng, tính cả tài khoản con. */
    private const PARTNER_ACCOUNTS = ['131', '331'];

    public function __construct(private Accounts $accounts) {}

    /** Đọc một số tiền người dùng nhập. Thừa số lẻ hoặc sai dạng thì báo lỗi, không tự làm tròn. */
    public function money(mixed $amount, string $currency, int $lineNo): Money
    {
        try {
            return Money::of($amount, Currency::query()->findOrFail($currency));
        } catch (InvalidArgumentException $e) {
            throw new AccountingException('invalid_line', "Dòng $lineNo: {$e->getMessage()}");
        }
    }

    /** Kiểm tra đủ điều kiện ghi sổ. Trả về tổng Nợ theo tiền hạch toán. */
    public function assertPostable(Entry $entry): Money
    {
        if (trim($entry->document_ref) === '' || ! $entry->document_date) {
            throw new AccountingException('document_required', 'Thiếu số hoặc ngày chứng từ gốc.');
        }
        if ($entry->lines->count() < 2) {
            throw new AccountingException('unbalanced', 'Bút toán phải có ít nhất 2 dòng.');
        }
        $debit = $credit = $this->money('0', $entry->currency, 0);
        foreach ($entry->lines as $line) {
            $account = $this->accounts->postable($entry->unit_id, $line->account_id);
            if ($this->needsPartner($account->code) && trim((string) $line->partner_name) === '') {
                throw new AccountingException('partner_required', "Dòng {$line->line_no}: tài khoản {$account->code} phải có đối tượng.");
            }
            $debit = $debit->plus($this->money($line->debit_base, $entry->currency, $line->line_no));
            $credit = $credit->plus($this->money($line->credit_base, $entry->currency, $line->line_no));
        }
        if (! $debit->equals($credit)) {
            throw new AccountingException('unbalanced', "Tổng Nợ {$debit->format()} khác tổng Có {$credit->format()}.");
        }

        return $debit;
    }

    private function needsPartner(string $code): bool
    {
        foreach (self::PARTNER_ACCOUNTS as $prefix) {
            if (str_starts_with($code, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
