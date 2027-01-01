<?php

namespace Modules\Accounting\Database\Seeders;

use Illuminate\Database\Seeder;
use LogicException;
use Modules\Accounting\Models\Unit;
use Modules\Accounting\Services\AccountMappings;

/** Bảng chọn tài khoản cho các đơn vị mẫu. Chạy AccountingChartSeeder trước. Chạy lại không ghi đè. */
class AccountingMappingSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new LogicException('Dữ liệu mẫu chỉ chạy khi APP_ENV là local hoặc testing.');
        }
        foreach (Unit::query()->whereIn('code', ['DEMO-A', 'DEMO-B'])->get() as $unit) {
            app(AccountMappings::class)->loadDefaults($unit->id);
        }
    }
}
