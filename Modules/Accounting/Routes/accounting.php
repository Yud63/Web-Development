<?php

use Illuminate\Support\Facades\Route;
use Modules\Accounting\Http\Controllers\OverviewController;
use Modules\Accounting\Http\Controllers\UnitController;

/*
 * Route của nhóm, do ModuleServiceProvider nạp. Lõi chỉ tự bọc Routes/web.php,
 * nên file này phải tự khai báo đủ bốn lớp middleware.
 */
Route::middleware(['web', 'module.active:Accounting', 'auth', 'can:access Accounting'])
    ->prefix('modules/accounting')
    ->name('modules.accounting.')
    ->group(function (): void {
        Route::get('/overview', [OverviewController::class, 'show'])->name('overview');
        Route::post('/current-unit', [OverviewController::class, 'selectUnit'])->name('current-unit');
        Route::get('/units', [UnitController::class, 'index'])->name('units.index');
        // Giới hạn 18 chữ số để số quá lớn thành 404 thay vì lỗi 500 khi ép kiểu int.
        Route::get('/units/{unit}', [UnitController::class, 'show'])->where('unit', '[0-9]{1,18}')->name('units.show');
    });