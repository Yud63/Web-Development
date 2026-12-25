<?php

namespace Modules\Accounting\Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use LogicException;
use Modules\Accounting\Enums\UnitRole;
use Modules\Accounting\Models\Unit;
use Modules\Accounting\Models\UnitMember;

/** Đơn vị và thành viên mẫu cho máy cá nhân. Không tạo tài khoản, không đặt mật khẩu. */
class AccountingDemoSeeder extends Seeder
{
    private const MEMBERS = [
        'sv.accounting.01@erp.test' => ['DEMO-A', UnitRole::Staff],
        'sv.accounting.02@erp.test' => ['DEMO-A', UnitRole::Chief],
        'sv.accounting.03@erp.test' => ['DEMO-A', UnitRole::Controller],
        'sv.accounting.04@erp.test' => ['DEMO-B', UnitRole::Staff],
    ];

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new LogicException('Dữ liệu mẫu chỉ chạy khi APP_ENV là local hoặc testing.');
        }
        $users = User::query()->whereIn('email', array_keys(self::MEMBERS))->pluck('id', 'email');
        $missing = array_diff(array_keys(self::MEMBERS), $users->keys()->all());
        if ($missing) {
            throw new LogicException('Thiếu tài khoản '.implode(', ', $missing)
                .'. Chạy trước: php artisan examples:seed-students --per-module=4');
        }

        DB::transaction(function () use ($users): void {
            $units = [];
            foreach (['DEMO-A' => 'Đơn vị mẫu A', 'DEMO-B' => 'Đơn vị mẫu B'] as $code => $name) {
                $units[$code] = Unit::firstOrCreate(['code' => $code],
                    ['name' => $name, 'base_currency' => 'VND', 'timezone' => 'Asia/Ho_Chi_Minh']);
            }
            foreach (self::MEMBERS as $email => [$code, $role]) {
                UnitMember::firstOrCreate(['unit_id' => $units[$code]->id, 'user_id' => $users[$email], 'role' => $role]);
            }
        });
    }
}