<?php

use Illuminate\Support\Facades\Route;
use Modules\Accounting\Http\Controllers\AuditController;
use Modules\Accounting\Http\Controllers\LedgerController;
use Modules\Accounting\Http\Controllers\ReversalController;

/* Sổ tài khoản, nhật ký, bút toán đảo. Tách khỏi accounting.php để hai người không sửa cùng một file. */
Route::middleware(['web', 'module.active:Accounting', 'auth', 'can:access Accounting'])
    ->prefix('modules/accounting')
    ->name('modules.accounting.')
    ->group(function (): void {
        Route::get('/ledger', [LedgerController::class, 'index'])->name('ledger.index');
        Route::get('/audits', [AuditController::class, 'index'])->name('audits.index');
        Route::post('/entries/{entry}/reverse', [ReversalController::class, 'store'])->whereUuid('entry')->name('entries.reverse');
    });
