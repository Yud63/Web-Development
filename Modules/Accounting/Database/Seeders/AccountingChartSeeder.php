<?php

namespace Modules\Accounting\Database\Seeders;

use Illuminate\Database\Seeder;
use LogicException;
use Modules\Accounting\Models\Unit;
use Modules\Accounting\Services\Accounts;
use Modules\Accounting\Services\Periods;

/** Tài khoản và 12 kỳ mỗi năm cho các đơn vị mẫu DEMO-A, DEMO-B. Chạy lại không nhân đôi. */
class AccountingChartSeeder extends Seeder
{
    private const YEARS = [2026, 2027];

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new LogicException('Dữ liệu mẫu chỉ chạy khi APP_ENV là local hoặc testing.');
        }
        $units = Unit::query()->whereIn('code', ['DEMO-A', 'DEMO-B'])->get();
        if ($units->count() < 2) {
            throw new LogicException('Chưa có đơn vị mẫu. Chạy AccountingDemoSeeder trước.');
        }
        foreach ($units as $unit) {
            app(Accounts::class)->loadDefaults($unit->id);
            foreach (self::YEARS as $year) {
                app(Periods::class)->createYear($unit->id, $year);
            }
        }
    }
}
