<?php

use App\Models\SystemModule;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Modules\Accounting\Database\Seeders\AccountingDemoSeeder;
use Modules\Accounting\Database\Seeders\AccountingPermissionSeeder;
use Modules\Accounting\Enums\AccountingPermission as P;
use Modules\Accounting\Enums\UnitRole;
use Modules\Accounting\Models\Concerns\BelongsToUnit;
use Modules\Accounting\Models\Unit;
use Modules\Accounting\Models\UnitMember;
use Modules\Accounting\Services\UnitAccess;
use Modules\Accounting\Tests\Harness;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** ACC-CHG-00, Phần 1: đơn vị, thành viên, phân quyền theo đơn vị. */
$unit = fn (string $code): Unit => Unit::create([
    'code' => $code, 'name' => "Đơn vị $code", 'base_currency' => 'VND', 'timezone' => 'Asia/Ho_Chi_Minh',
]);
$join = fn (Unit $unit, User $user, UnitRole ...$roles) => array_map(
    fn (UnitRole $role) => UnitMember::create(['unit_id' => $unit->id, 'user_id' => $user->id, 'role' => $role]), $roles);
$seed = fn () => (new AccountingPermissionSeeder)->run();
$access = fn (): UnitAccess => app(UnitAccess::class);
$url = '/modules/accounting/units';

return [
    '01 chưa đăng nhập thì về trang đăng nhập' => function (Harness $t) use ($unit, $url) {
        foreach ([$url, $url.'/'.$unit('T-A')->id] as $uri) {
            $response = $t->request(null, $uri);
            $t->check($response->getStatusCode() === 302, "302 tại $uri");
            $t->check(str_ends_with((string) $response->headers->get('Location'), '/login'), 'chuyển về /login');
        }
    },

    '02 không có access Accounting thì 403' => function (Harness $t) use ($unit, $url) {
        $user = $t->user(access: false);
        $t->check($t->request($user, $url)->getStatusCode() === 403, 'danh sách 403');
        $t->check($t->request($user, $url.'/'.$unit('T-A')->id)->getStatusCode() === 403, 'chi tiết 403');
    },

    '03 thành viên A mở đơn vị A' => function (Harness $t) use ($unit, $join, $seed, $url) {
        $seed();
        $join($a = $unit('T-A'), $user = $t->user(), UnitRole::Staff);
        $response = $t->request($user, "$url/{$a->id}");
        $t->check($response->getStatusCode() === 200, '200');
        foreach (['Đơn vị T-A', 'VND', 'Asia/Ho_Chi_Minh', 'Đang hoạt động'] as $text) {
            $t->check(str_contains($response->getContent(), $text), "có $text");
        }
    },

    '04-05 đơn vị khác và đơn vị không tồn tại trả 404 giống hệt nhau' => function (Harness $t) use ($unit, $join, $seed, $url) {
        $seed();
        $join($unit('T-A'), $user = $t->user(), UnitRole::Chief);
        $b = $unit('T-B');
        $other = $t->request($user, "$url/{$b->id}");
        $missing = $t->request($user, "$url/".($b->id + 1000));
        $huge = $t->request($user, "$url/99999999999999999999");
        $t->check($other->getStatusCode() === 404, 'đơn vị khác 404');
        $t->check($missing->getStatusCode() === 404, 'không tồn tại 404');
        $t->check($huge->getStatusCode() === 404, 'số quá lớn 404');
        $t->check($other->getContent() === $missing->getContent(), 'nội dung giống nhau');
    },

    '06 danh sách chỉ có đơn vị của mình' => function (Harness $t) use ($unit, $join, $url, $access) {
        $join($unit('T-A'), $user = $t->user(), UnitRole::Staff);
        $join($unit('T-B'), $t->user(), UnitRole::Staff);
        $html = $t->request($user, $url)->getContent();
        $t->check(str_contains($html, 'T-A') && str_contains($html, 'Kế toán viên'), 'thấy A và vai trò');
        $t->check(! str_contains($html, 'T-B'), 'không thấy B');
        $t->check($access()->unitsFor($user)->pluck('code')->all() === ['T-A'], 'service lọc đúng');
    },

    '07-08 thiếu quyền thao tác thì 403' => function (Harness $t) use ($unit, $join, $seed, $access) {
        $seed();
        $a = $unit('T-A');
        $join($a, $controller = $t->user(), UnitRole::Controller);
        $join($a, $staff = $t->user(), UnitRole::Staff);
        $t->denied(403, fn () => $access()->authorize($controller, $a->id, P::CreateEntries), 'kiểm soát viên lập bút toán');
        $t->denied(403, fn () => $access()->authorize($staff, $a->id, P::ApproveEntries), 'kế toán viên duyệt bút toán');
        $t->check($access()->authorize($staff, $a->id, P::CreateEntries)->is($a), 'kế toán viên lập được');
    },

    '09 đủ 27 ô của ma trận quyền' => function (Harness $t) use ($unit, $join, $seed, $access) {
        // Chép tay từ docs/design/API.md, không đọc từ UnitRole, để phát hiện code lệch tài liệu.
        $matrix = [ // staff, chief, controller
            'accounting.view' => [true, true, true],
            'accounting.entries.create' => [true, true, false],
            'accounting.entries.approve' => [false, true, false],
            'accounting.payments.create' => [true, true, false],
            'accounting.payments.approve' => [false, true, false],
            'accounting.bank.reconcile' => [true, true, false],
            'accounting.periods.manage' => [false, true, false],
            'accounting.ai.request' => [true, true, false],
            'accounting.audit.view' => [false, true, true],
        ];
        $seed();
        $a = $unit('T-A');
        $t->check(count(P::cases()) === count($matrix), 'đúng 9 quyền');
        foreach ([UnitRole::Staff, UnitRole::Chief, UnitRole::Controller] as $column => $role) {
            $join($a, $user = $t->user(), $role);
            foreach ($matrix as $permission => $row) {
                $t->check($access()->allows($user, $a, P::from($permission)) === $row[$column], "{$role->value} / $permission");
            }
        }
    },

    '10 trưởng ở A, viên ở B thì không duyệt được ở B' => function (Harness $t) use ($unit, $join, $seed, $access) {
        $seed();
        $user = $t->user();
        $join($a = $unit('T-A'), $user, UnitRole::Chief);
        $join($b = $unit('T-B'), $user, UnitRole::Staff);
        $t->check($access()->authorize($user, $a->id, P::ApproveEntries)->is($a), 'duyệt được ở A');
        $t->denied(403, fn () => $access()->authorize($user, $b->id, P::ApproveEntries), 'duyệt ở B');
    },

    '11 hai vai trò trong cùng đơn vị thì có quyền của cả hai' => function (Harness $t) use ($unit, $join, $seed, $access) {
        $seed();
        $join($a = $unit('T-A'), $user = $t->user(), UnitRole::Staff, UnitRole::Controller);
        $t->check($access()->allows($user, $a, P::CreateEntries), 'quyền của kế toán viên');
        $t->check($access()->allows($user, $a, P::ViewAudit), 'quyền của kiểm soát viên');
        $t->check(! $access()->allows($user, $a, P::ApproveEntries), 'không có thêm quyền khác');
        $t->check($access()->unitsFor($user)->count() === 1, 'đơn vị không bị lặp');
    },

    '12 xóa thành viên thì mất quyền ngay' => function (Harness $t) use ($unit, $join, $seed, $access, $url) {
        $seed();
        [$member] = $join($a = $unit('T-A'), $user = $t->user(), UnitRole::Staff);
        $t->check($t->request($user, "$url/{$a->id}")->getStatusCode() === 200, 'trước khi xóa');
        $member->delete();
        $t->check($t->request($user, "$url/{$a->id}")->getStatusCode() === 404, 'sau khi xóa');
        $t->denied(404, fn () => $access()->authorize($user, $a->id, P::View), 'gọi thẳng service');
    },

    '13 mất access Accounting thì bị từ chối dù còn là thành viên' => function (Harness $t) use ($unit, $join, $seed, $access) {
        $seed();
        $join($a = $unit('T-A'), $user = $t->user(), UnitRole::Chief);
        $user->can('access Accounting'); // Nạp sẵn quan hệ cũ vào biến, như một job đang chạy.
        User::findOrFail($user->id)->revokePermissionTo('access Accounting');
        $t->denied(403, fn () => $access()->authorize($user, $a->id, P::View), 'authorize');
        $t->check(! $access()->allows($user, $a, P::View), 'allows');
        $t->check($access()->unitsFor($user)->isEmpty(), 'unitsFor');
    },

    '14 database chặn trùng (đơn vị, người, vai trò)' => function (Harness $t) use ($unit, $join) {
        $join($a = $unit('T-A'), $user = $t->user(), UnitRole::Staff);
        $t->duplicate(fn () => $join($a, $user, UnitRole::Staff), 'trùng thành viên');
        $join($a, $user, UnitRole::Chief);
        $t->check($a->members()->count() === 2, 'được giữ hai vai trò khác nhau');
    },

    '15 database chặn trùng mã đơn vị' => function (Harness $t) use ($unit) {
        $unit('T-A');
        $t->duplicate(fn () => $unit('T-A'), 'trùng mã đơn vị');
        $t->check(Unit::where('code', 'T-A')->count() === 1, 'transaction vẫn dùng được sau lỗi');
    },

    '16 chạy seeder quyền hai lần' => function (Harness $t) use ($seed) {
        $foreign = Role::create(['name' => 'test.other', 'guard_name' => 'web']);
        $foreign->givePermissionTo(Permission::firstOrCreate(['name' => 'access Accounting', 'guard_name' => 'web']));
        $seed();
        $seed();
        $t->check(Permission::where('name', 'like', 'accounting.%')->count() === 9, '9 quyền');
        $t->check(Role::where('name', 'like', 'accounting.%')->count() === 3, '3 vai trò');
        $t->check($foreign->fresh()->permissions->pluck('name')->all() === ['access Accounting'], 'vai trò khác giữ nguyên');
    },

    '17 tắt phân hệ thì route mới trả 404' => function (Harness $t) use ($url) {
        SystemModule::updateOrCreate(['code' => 'Accounting'], ['label' => 'Kế toán', 'enabled' => false]);
        $t->check($t->request($t->user(), $url)->getStatusCode() === 404, '404');
    },

    '18 trang mẫu của code nền vẫn mở được' => function (Harness $t) {
        $t->check($t->request($t->user(), '/modules/accounting/examples')->getStatusCode() === 200, '200');
    },

    '19 trait BelongsToUnit lọc theo đơn vị' => function (Harness $t) use ($unit, $join) {
        // Mượn acc_unit_members vì bảng nghiệp vụ có unit_id thuộc các phần sau.
        $model = new class extends Model
        {
            use BelongsToUnit;

            protected $table = 'acc_unit_members';
        };
        $join($a = $unit('T-A'), $user = $t->user(), UnitRole::Staff);
        $join($unit('T-B'), $t->user(), UnitRole::Staff);
        $rows = $model->newQuery()->visibleTo($user)->get();
        $t->check($rows->pluck('unit_id')->map(fn ($id) => (int) $id)->all() === [$a->id], 'chỉ có dòng của A');
        $t->check($rows->first()->unit->is($a), 'quan hệ unit()');
        $t->check($model->newQuery()->visibleTo($t->user(access: false))->count() === 0, 'không có quyền vào phân hệ thì rỗng');
    },

    '20 Super Admin thấy mọi đơn vị (tạm, chờ G0-13)' => function (Harness $t) use ($unit, $access) {
        $a = $unit('T-A');
        $admin = $t->user(access: false, superAdmin: true);
        $t->check($access()->authorize($admin, $a->id, P::ApproveEntries)->is($a), 'qua mọi kiểm tra đơn vị');
        $t->denied(404, fn () => $access()->find($admin, $a->id + 1000), 'đơn vị không tồn tại vẫn 404');
    },

    '21 seeder mẫu: chặn ngoài local/testing, báo thiếu tài khoản, chạy lại được' => function (Harness $t) {
        $seed = fn () => (new AccountingDemoSeeder)->run();
        $fails = function (string $needle) use ($seed, $t) {
            try {
                $seed();
            } catch (LogicException $e) {
                $t->check(str_contains($e->getMessage(), $needle), "báo '$needle'");

                return;
            }
            throw new RuntimeException("Seeder không báo '$needle'");
        };
        app()->instance('env', 'production');
        try {
            $fails('APP_ENV');
        } finally {
            app()->instance('env', 'testing');
        }
        UnitMember::query()->delete();
        $emails = array_map(fn ($n) => "sv.accounting.0$n@erp.test", range(1, 4));
        User::whereIn('email', $emails)->get()->each(fn ($u) => $u->update(['email' => 'moved-'.$u->email]));
        $fails('--per-module=4');
        foreach ($emails as $email) {
            $t->user()->update(['email' => $email]);
        }
        $seed();
        $seed();
        $t->check(UnitMember::count() === 4, '4 thành viên, không nhân đôi');
    },
];