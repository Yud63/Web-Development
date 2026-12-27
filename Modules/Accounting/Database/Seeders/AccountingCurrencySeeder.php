<?php

namespace Modules\Accounting\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Accounting\Models\Currency;

/** Số lẻ theo G0-2. Chạy lại không ghi đè dòng đã có. */
class AccountingCurrencySeeder extends Seeder
{
    public function run(): void
    {
        foreach ([['VND', 'Đồng Việt Nam', 0], ['USD', 'Đô la Mỹ', 2]] as [$code, $name, $precision]) {
            Currency::firstOrCreate(['code' => $code], ['name' => $name, 'precision' => $precision]);
        }
    }
}
