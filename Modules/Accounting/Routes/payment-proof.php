<?php

use Illuminate\Support\Facades\Route;
use Modules\Accounting\Http\Controllers\PaymentProofController;

/* Xác nhận đã chi. Tách khỏi accounting.php để hai người không sửa cùng một file. */
Route::middleware(['web', 'module.active:Accounting', 'auth', 'can:access Accounting'])
    ->post('/modules/accounting/payments/{payment}/proof', [PaymentProofController::class, 'store'])
    ->whereUuid('payment')->name('modules.accounting.payments.proof');
