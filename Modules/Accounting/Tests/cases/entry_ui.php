<?php

use Illuminate\Support\Str;
use Modules\Accounting\Enums\EntryStatus;
use Modules\Accounting\Models\Entry;
use Modules\Accounting\Tests\EntryFactory;
use Modules\Accounting\Tests\Harness;

/** ACC-CHG-01, Phần 5: màn hình bút toán và cả luồng ACC-MF-01 qua HTTP. */
$url = '/modules/accounting/entries';
$form = fn (EntryFactory $f, array $override = []): array => $f->data($override + [
    'unit_id' => $f->unit->id, 'type' => 'manual', 'idempotency_key' => (string) Str::uuid()]);
$start = function (Harness $t): EntryFactory {
    session()->flush();

    return new EntryFactory($t);
};

return [
    '01 cả luồng: lập, từ chối, sửa, gửi lại, duyệt' => function (Harness $t) use ($start, $form, $url) {
        $f = $start($t);
        $t->check($t->request($f->staff, $url, 'POST', $form($f))->isRedirect(), 'lập');
        $entry = Entry::where('unit_id', $f->unit->id)->sole();
        $act = fn ($user, string $action, array $data = []) => $t->request($user, "$url/{$entry->id}/$action", 'POST', $data + ['version' => $entry->fresh()->version]);
        $act($f->staff, 'submit');
        $act($f->chief, 'reject', ['reason' => 'Sai diễn giải']);
        $t->check(str_contains($t->request($f->staff, "$url/{$entry->id}")->getContent(), 'Sai diễn giải'), 'người lập thấy lý do');
        $t->request($f->staff, "$url/{$entry->id}", 'PUT', $f->data(['description' => 'Đã sửa', 'version' => $entry->fresh()->version]));
        $act($f->staff, 'submit');
        $act($f->chief, 'approve');
        $t->check($entry->fresh()->status === EntryStatus::Posted, 'đã ghi sổ');
        $html = $t->request($f->staff, $url)->getContent();
        $t->check(str_contains($html, 'BT-2026-000001') && str_contains($html, '500.000') && str_contains($html, 'Đã sửa'), 'có trong danh sách');
    },

    '02 lỗi nghiệp vụ hiện thông báo, không ra trang lỗi' => function (Harness $t) use ($start, $form, $url) {
        $f = $start($t);
        $t->request($f->staff, $url, 'POST', $form($f, ['lines' => [$f->line('111', '2', '0'), $f->line('511', '0', '1')]]));
        $entry = Entry::where('unit_id', $f->unit->id)->sole();
        $t->check($t->request($f->staff, "$url/{$entry->id}/submit", 'POST', ['version' => 1])->isRedirect(), 'quay lại');
        $t->check(session('accounting_error')['code'] === 'unbalanced', 'báo lệch');
    },

    '03 số tiền có dấu chấm ngăn cách bị chặn, không hiểu thành 1 đồng' => function (Harness $t) use ($start, $form, $url) {
        $f = $start($t);
        $t->request($f->staff, $url, 'POST', $form($f, ['lines' => [$f->line('111', '1.000', '0'), $f->line('511', '0', '1.000')]]));
        $t->check(Entry::where('unit_id', $f->unit->id)->doesntExist(), 'không lưu');
    },

    '04 nút bấm đúng người' => function (Harness $t) use ($start, $url) {
        $f = $start($t);
        $page = fn ($user, Entry $entry) => $t->request($user, "$url/{$entry->id}")->getContent();
        $draft = $f->entry();
        $t->check(str_contains($page($f->staff, $draft), 'Gửi duyệt') && ! str_contains($page($f->chief, $draft), 'Gửi duyệt'), 'gửi duyệt');
        $waiting = $f->entry(EntryStatus::Submitted);
        $t->check(str_contains($page($f->chief, $waiting), 'Duyệt và ghi sổ') && ! str_contains($page($f->staff, $waiting), 'Duyệt và ghi sổ'), 'duyệt');
        $own = $f->entry(EntryStatus::Submitted, ['created_by' => $f->chief->id]);
        $t->check(! str_contains($page($f->chief, $own), 'Duyệt và ghi sổ'), 'người lập không thấy nút duyệt');
    },

    '05 sai quyền, sai đơn vị, mã sai dạng' => function (Harness $t) use ($start, $url) {
        $f = $start($t);
        $id = $f->entry(EntryStatus::Submitted)->id;
        $t->check($t->request(null, $url)->getStatusCode() === 302, 'chưa đăng nhập');
        $t->check($t->request($f->controller, "$url/create")->getStatusCode() === 403, 'kiểm soát viên không lập');
        $t->check($t->request($f->staff, "$url/$id/approve", 'POST', ['version' => 1])->getStatusCode() === 403, 'kế toán viên không duyệt');
        $other = new EntryFactory($t, 'T-KHAC');
        $t->check($t->request($other->chief, "$url/$id")->getStatusCode() === 404, 'đơn vị khác');
        $t->check($t->request($f->staff, "$url/abc")->getStatusCode() === 404, 'mã sai dạng');
    },

    '06 form lập và sửa mở được, giữ nội dung cũ' => function (Harness $t) use ($start, $url) {
        $f = $start($t);
        $t->check(str_contains($t->request($f->staff, "$url/create")->getContent(), 'Lưu bản nháp'), 'form lập');
        $html = $t->request($f->staff, "$url/{$f->entry()->id}/edit")->getContent();
        $t->check(str_contains($html, 'value="500000"') && str_contains($html, 'PT-01'), 'form sửa');
    },
];
