<?php

use Illuminate\Support\Facades\Route;
use Modules\Accounting\Http\Controllers\EntryController;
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

        // Bút toán (ACC-MF-01). Mã là UUID; sai dạng thì 404 ngay.
        Route::controller(EntryController::class)->prefix('entries')->name('entries.')->whereUuid('entry')->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{entry}', 'show')->name('show');
            Route::get('/{entry}/edit', 'edit')->name('edit');
            Route::put('/{entry}', 'update')->name('update');
            Route::post('/{entry}/submit', 'submit')->name('submit');
            Route::post('/{entry}/cancel', 'cancel')->name('cancel');
            Route::post('/{entry}/approve', 'approve')->name('approve');
            Route::post('/{entry}/reject', 'reject')->name('reject');
        });
    });
