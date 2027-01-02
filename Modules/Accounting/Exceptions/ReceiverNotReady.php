<?php

namespace Modules\Accounting\Exceptions;

use RuntimeException;

/** Phân hệ nhận chưa có code. Thông điệp giữ nguyên trạng thái chờ, không tính là một lần gửi lỗi. */
final class ReceiverNotReady extends RuntimeException {}
