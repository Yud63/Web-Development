<?php

use App\Models\User;
use Illuminate\Support\Facades\Blade;
use Modules\Accounting\Database\Seeders\AccountingPermissionSeeder;
use Modules\Accounting\Enums\UnitRole;
use Modules\Accounting\Models\Unit;
use Modules\Accounting\Models\UnitMember;
use Modules\Accounting\Support\CurrentUnit;
use Modules\Accounting\Support\ErrorHelp;
use Modules\Accounting\Tests\Harness;

/** ACC-CHG-00, Phần 5: khung giao diện. */
$url = '/modules/accounting/overview';
$start = function (): void {
    session()->flush();
    (new AccountingPermissionSeeder)->run();
};
$join = function (string $code, User $user, UnitRole $role): Unit {
    $unit = Unit::firstOrCreate(['code' => $code], ['name' => "Đơn vị $code", 'base_currency' => 'VND', 'timezone' => 'Asia/Ho_Chi_Minh']);
    UnitMember::create(['unit_id' => $unit->id, 'user_id' => $user->id, 'role' => $role]);

    return $unit;
};
$flows = ['Bút toán', 'Công nợ', 'Chi trả', 'Đối soát ngân hàng', 'Khóa kỳ và báo cáo'];

return [
    '01 chặn người chưa đăng nhập và người không có quyền vào phân hệ' => function (Harness $t) use ($start, $url) {
        $start();
        $t->check($t->request(null, $url)->getStatusCode() === 302, 'chưa đăng nhập');
        $t->check($t->request($t->user(access: false), $url)->getStatusCode() === 403, 'không có quyền');
    },

    '02 menu chỉ hiện mục người dùng có quyền' => function (Harness $t) use ($start, $join, $url, $flows) {
        $start();
        foreach ([[UnitRole::Staff, false], [UnitRole::Chief, true], [UnitRole::Controller, true]] as [$role, $audit]) {
            $join('T-A', $user = $t->user(), $role);
            $html = $t->request($user, $url)->getContent();
            foreach ($flows as $label) {
                $t->check(str_contains($html, $label), "{$role->value} thấy $label");
            }
            $t->check(str_contains($html, 'Nhật ký') === $audit, "{$role->value}: mục Nhật ký");
        }
    },

    '03 chưa có đơn vị thì có hướng dẫn, không có mục nghiệp vụ' => function (Harness $t) use ($start, $url, $flows) {
        $start();
        $response = $t->request($t->user(), $url);
        $t->check($response->getStatusCode() === 200, '200');
        $t->check(str_contains($response->getContent(), 'chưa được giao đơn vị nào'), 'có hướng dẫn');
        foreach ($flows as $label) {
            $t->check(! str_contains($response->getContent(), $label), "không có $label");
        }
    },

    '04 chuyển đơn vị, menu đổi theo vai trò ở đơn vị mới' => function (Harness $t) use ($start, $join, $url) {
        $start();
        $join('T-A', $user = $t->user(), UnitRole::Staff);
        $b = $join('T-B', $user, UnitRole::Controller);
        $html = $t->request($user, $url)->getContent();
        $t->check(str_contains($html, 'làm việc ở Đơn vị T-A') && ! str_contains($html, 'Nhật ký'), 'mặc định T-A');
        $response = $t->request($user, '/modules/accounting/current-unit', 'POST', ['unit_id' => $b->id]);
        $t->check($response->getStatusCode() === 302, 'chuyển hướng');
        $html = $t->request($user, $url)->getContent();
        $t->check(str_contains($html, 'làm việc ở Đơn vị T-B') && str_contains($html, 'Nhật ký'), 'đã sang T-B');
    },

    '05 không chọn được đơn vị của người khác; bị thu hồi thì mất ngay' => function (Harness $t) use ($start, $join) {
        $start();
        $a = $join('T-A', $user = $t->user(), UnitRole::Staff);
        $b = $join('T-B', $user, UnitRole::Staff);
        $c = $join('T-C', $t->user(), UnitRole::Staff);
        foreach ([$c->id, $c->id + 1000] as $id) {
            $t->check($t->request($user, '/modules/accounting/current-unit', 'POST', ['unit_id' => $id])->getStatusCode() === 404, '404');
        }
        $current = app(CurrentUnit::class);
        $current->select($user, $b->id);
        $t->check($current->get($user)->is($b), 'đang ở T-B');
        UnitMember::where('unit_id', $b->id)->delete();
        $t->check($current->get($user)->is($a), 'về T-A');
        UnitMember::where('user_id', $user->id)->delete();
        $t->check($current->get($user) === null, 'không còn đơn vị');
    },

    '06 nhãn trạng thái đọc được, giá trị lạ không gây lỗi' => function (Harness $t) {
        $render = fn ($value) => Blade::render('<x-accounting::status :value="$value" />', ['value' => $value]);
        $t->check(str_contains($render('submitted'), 'Chờ duyệt'), 'chuỗi');
        $t->check(str_contains($render('<b>la</b>'), '&lt;b&gt;la&lt;/b&gt;'), 'giá trị lạ được hiện an toàn');
    },

    '07 thông báo lỗi có bước tiếp theo và không chèn được HTML' => function (Harness $t) use ($start, $join, $url) {
        $start();
        $join('T-A', $user = $t->user(), UnitRole::Staff);
        session()->flash('accounting_error', ['code' => 'period_closed', 'message' => 'Kỳ <script>x</script> đã khóa.']);
        $html = $t->request($user, $url)->getContent();
        $t->check(str_contains($html, ErrorHelp::next('period_closed')) && str_contains($html, 'Mã lỗi: period_closed'), 'có hướng dẫn');
        $t->check(! str_contains($html, '<script>x</script>'), 'đã thoát HTML');
        $t->check(ErrorHelp::next('ma_la') !== '', 'mã lạ vẫn có hướng dẫn');
    },

    '08 bảng trống có lời báo' => function (Harness $t) {
        $html = Blade::render('<x-accounting::table caption="Thử" :headers="[\'A\', \'B\']" :empty="true" empty-text="Chưa có bút toán." />');
        $t->check(str_contains($html, 'Chưa có bút toán.') && str_contains($html, 'colspan="2"'), 'lời báo');
    },

    '09 trang mẫu và đường dẫn cũ vẫn giữ nguyên' => function (Harness $t) use ($start) {
        $start();
        $user = $t->user();
        $t->check($t->request($user, '/modules/accounting/examples')->getStatusCode() === 200, 'trang mẫu');
        $t->check($t->request($user, '/modules/accounting')->isRedirect(), 'đường dẫn cũ');
    },
];
