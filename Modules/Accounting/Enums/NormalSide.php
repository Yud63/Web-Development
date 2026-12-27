<?php

namespace Modules\Accounting\Enums;

/** Bên ghi tăng của tài khoản (acc_accounts.normal_side). Chỉ để trình bày số dư, không chặn ghi bên còn lại. */
enum NormalSide: string
{
    case Debit = 'debit';
    case Credit = 'credit';
    case Both = 'both'; // 911
}
