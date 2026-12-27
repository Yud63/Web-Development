<?php

namespace Modules\Accounting\Enums;

/** Loại tài khoản (acc_accounts.type). */
enum AccountType: string
{
    case Asset = 'asset';         // tài sản
    case Liability = 'liability'; // nợ phải trả
    case Equity = 'equity';       // vốn chủ sở hữu
    case Revenue = 'revenue';     // doanh thu, thu nhập
    case Expense = 'expense';     // chi phí
    case Result = 'result';       // xác định kết quả (911)
}
