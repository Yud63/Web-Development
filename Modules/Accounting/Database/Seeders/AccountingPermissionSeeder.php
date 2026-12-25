<?php

namespace Modules\Accounting\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Enums\AccountingPermission;
use Modules\Accounting\Enums\UnitRole;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Tạo 9 quyền, 3 vai trò theo ma trận ở UnitRole. Chạy lại nhiều lần vẫn cho cùng kết quả. */
class AccountingPermissionSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $permissions = [];
            foreach (AccountingPermission::cases() as $case) {
                $permissions[$case->value] = Permission::firstOrCreate(['name' => $case->value, 'guard_name' => 'web']);
            }
            // Chỉ đồng bộ đúng 3 vai trò của phân hệ, không động vào vai trò khác.
            foreach (UnitRole::cases() as $role) {
                Role::firstOrCreate(['name' => $role->spatieName(), 'guard_name' => 'web'])
                    ->syncPermissions(array_map(fn ($case) => $permissions[$case->value], $role->permissions()));
            }
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}