<?php

namespace Modules\Accounting\Support;

use Modules\Accounting\Enums\AccountType as T;
use Modules\Accounting\Enums\NormalSide as S;

/**
 * Tài khoản nạp sẵn, chọn từ danh mục của Thông tư 99/2025/TT-BTC cho 5 luồng nghiệp vụ (G0-1).
 * Tài khoản cha đứng trước tài khoản con. Tài khoản có con thì không hạch toán trực tiếp.
 */
final class DefaultAccounts
{
    /** [số hiệu, tên, loại, bên ghi tăng, số hiệu tài khoản cha] */
    public const LIST = [
        ['111', 'Tiền mặt', T::Asset, S::Debit, null],
        ['112', 'Tiền gửi không kỳ hạn', T::Asset, S::Debit, null],
        ['131', 'Phải thu của khách hàng', T::Asset, S::Debit, null],
        ['133', 'Thuế GTGT được khấu trừ', T::Asset, S::Debit, null],
        ['1331', 'Thuế GTGT được khấu trừ của hàng hóa, dịch vụ', T::Asset, S::Debit, '133'],
        ['1332', 'Thuế GTGT được khấu trừ của TSCĐ', T::Asset, S::Debit, '133'],
        ['156', 'Hàng hóa', T::Asset, S::Debit, null],
        ['331', 'Phải trả cho người bán', T::Liability, S::Credit, null],
        ['333', 'Thuế và các khoản phải nộp Nhà nước', T::Liability, S::Credit, null],
        ['3331', 'Thuế GTGT phải nộp', T::Liability, S::Credit, '333'],
        ['33311', 'Thuế GTGT đầu ra', T::Liability, S::Credit, '3331'],
        ['411', 'Vốn đầu tư của chủ sở hữu', T::Equity, S::Credit, null],
        ['421', 'Lợi nhuận sau thuế chưa phân phối', T::Equity, S::Credit, null],
        ['511', 'Doanh thu bán hàng và cung cấp dịch vụ', T::Revenue, S::Credit, null],
        ['515', 'Doanh thu hoạt động tài chính', T::Revenue, S::Credit, null],
        ['632', 'Giá vốn hàng bán', T::Expense, S::Debit, null],
        ['635', 'Chi phí tài chính', T::Expense, S::Debit, null],
        ['641', 'Chi phí bán hàng', T::Expense, S::Debit, null],
        ['642', 'Chi phí quản lý doanh nghiệp', T::Expense, S::Debit, null],
        ['711', 'Thu nhập khác', T::Revenue, S::Credit, null],
        ['811', 'Chi phí khác', T::Expense, S::Debit, null],
        ['911', 'Xác định kết quả kinh doanh', T::Result, S::Both, null],
    ];
}
