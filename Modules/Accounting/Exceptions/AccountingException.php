<?php

namespace Modules\Accounting\Exceptions;

use DomainException;

/** Lỗi nghiệp vụ. $errorCode lấy theo bảng "Mã lỗi" trong docs/design/API.md. */
final class AccountingException extends DomainException
{
    public function __construct(public readonly string $errorCode, string $message)
    {
        parent::__construct($message);
    }
}
