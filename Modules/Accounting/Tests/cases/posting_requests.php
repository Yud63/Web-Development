<?php

use Modules\Accounting\Enums\EntryStatus;
use Modules\Accounting\Enums\InvoiceType;
use Modules\Accounting\Enums\OpenItemStatus;
use Modules\Accounting\Enums\PostingRequestStatus as Status;
use Modules\Accounting\Models\AccountMapping;
use Modules\Accounting\Models\Entry;
use Modules\Accounting\Models\OpenItem;
use Modules\Accounting\Models\OutboxMessage;
use Modules\Accounting\Models\PostingRequest;
use Modules\Accounting\Services\AccountMappings;
use Modules\Accounting\Services\EntryService;
use Modules\Accounting\Services\OpenItems;
use Modules\Accounting\Services\PostingRequestService;
use Modules\Accounting\Services\PostingService;
use Modules\Accounting\Services\ReversalService;
use Modules\Accounting\Tests\DebtFactory;
use Modules\Accounting\Tests\Harness;

/** ACC-CHG-02, Phần 2: nhận hóa đơn, lập bút toán công nợ (ACC-AC-02, ACC-RQ-CORE-02). */
$service = fn (): PostingRequestService => app(PostingRequestService::class);
/** Gửi duyệt rồi duyệt bút toán của một hóa đơn. */
$post = function (DebtFactory $d, PostingRequest $request): void {
    $entry = app(EntryService::class)->submit($d->f->staff, $request->entry_id, $request->entry->version);
    app(PostingService::class)->approve($d->f->chief, $entry->id, $entry->version);
};
$items = fn (DebtFactory $d) => OpenItem::where('unit_id', $d->f->unit->id);
$lines = fn (PostingRequest $request): array => $request->entry->lines->load('account')
    ->mapWithKeys(fn ($line) => [$line->account->code => [(int) $line->debit, (int) $line->credit]])->all();

return [
    '01 gửi cùng hóa đơn ba lần: một bút toán, một khoản nợ' => function (Harness $t) use ($service, $post, $items) {
        $d = new DebtFactory($t);
        $message = $d->message();
        $first = $service()->receive($message);
        $second = $service()->receive(['event_id' => 'gui-lai'] + $message);
        $service()->draft($d->f->staff, $first->id, '2026-03-10');
        $post($d, $service()->draft($d->f->staff, $first->id, '2026-03-10'));
        $third = $service()->receive($message);
        $t->check($first->id === $second->id && $first->id === $third->id && $third->status === Status::Posted, 'trả về kết quả đã có');
        $t->check(Entry::where('unit_id', $d->f->unit->id)->count() === 1 && $items($d)->count() === 1, 'chỉ phát sinh một lần');
        $t->check($items($d)->sole()->money('open_amount')->format() === '1.100.000', 'nợ 1.100.000');
    },

    '02 đúng tài khoản cho từng loại hóa đơn' => function (Harness $t) use ($service, $lines) {
        $d = new DebtFactory($t);
        $draft = fn (InvoiceType $type, array $override = []) => $lines($service()->draft($d->f->staff, $service()->receive($d->message($override, $type))->id, '2026-03-10'));
        $t->check($draft(InvoiceType::PurchaseGoods) == ['331' => [0, 1100000], '156' => [1000000, 0], '1331' => [100000, 0]], 'mua hàng');
        $t->check($draft(InvoiceType::PurchaseService) == ['331' => [0, 1100000], '642' => [1000000, 0], '1331' => [100000, 0]], 'mua dịch vụ');
        $t->check($draft(InvoiceType::Sale) == ['131' => [1100000, 0], '511' => [0, 1000000], '33311' => [0, 100000]], 'bán hàng');
        $noTax = ['lines' => [['net' => '300000', 'tax' => '0'], ['net' => '200000', 'tax' => '0']], 'total' => '500000'];
        $t->check($draft(InvoiceType::PurchaseService, $noTax) == ['331' => [0, 500000], '642' => [500000, 0]], 'không thuế, nhiều dòng');
    },

    '03 ghi sổ xong thì báo mã bút toán về Invoicing' => function (Harness $t) use ($service, $post) {
        $d = new DebtFactory($t);
        $request = $service()->draft($d->f->staff, $service()->receive($d->message())->id, '2026-03-10');
        $sent = fn () => OutboxMessage::where('topic', 'posting.completed')->get()->filter(fn ($m) => $m->payload['source_id'] === $request->source_id);
        $t->check($sent()->isEmpty(), 'chưa duyệt thì chưa báo');
        $post($d, $request);
        $t->check($sent()->sole()->payload['entry_no'] === 'BT-2026-000001', 'có số bút toán');
    },

    '04 thiếu tài khoản thì treo, bổ sung xong thì lập được' => function (Harness $t) use ($service) {
        $d = new DebtFactory($t);
        AccountMapping::where('unit_id', $d->f->unit->id)->where('line_kind', 'tax')->delete();
        $id = $service()->receive($d->message())->id;
        $held = $service()->draft($d->f->staff, $id, '2026-03-10');
        $t->check($held->status === Status::Held && $held->error_code === 'mapping_missing', 'đang treo');
        $t->check(Entry::where('unit_id', $d->f->unit->id)->doesntExist(), 'không có bút toán dở');
        $service()->draft($d->f->staff, $id, '2026-03-10');
        $t->check(OutboxMessage::where('topic', 'posting.held')->get()->filter(fn ($m) => $m->payload['source_id'] === $held->source_id)->count() === 1, 'báo Invoicing một lần');
        app(AccountMappings::class)->loadDefaults($d->f->unit->id);
        $t->check($service()->draft($d->f->staff, $id, '2026-03-10')->status === Status::Drafted, 'lập được');
    },

    '05 sai tổng, sai tiền tệ, kỳ khóa thì treo; sai mẫu thì không nhận' => function (Harness $t) use ($service) {
        $d = new DebtFactory($t);
        $t->check($service()->receive($d->message(['total' => '1100001']))->error_code === 'invoice_total_mismatch', 'lệch 1 đồng');
        $t->check($service()->receive($d->message(['currency' => 'USD']))->error_code === 'currency_not_supported', 'USD');
        $id = $service()->receive($d->message())->id;
        $d->f->closePeriod(3);
        $t->check($service()->draft($d->f->staff, $id, '2026-03-10')->error_code === 'period_closed', 'kỳ khóa');
        $t->check($service()->draft($d->f->staff, $id, '2026-04-01')->status === Status::Drafted, 'chọn kỳ mở thì được');
        $d->f->fails('invalid_message', fn () => $service()->receive($d->message(['partner_ref' => ''])), 'thiếu đối tượng');
        $d->f->fails('invalid_message', fn () => $service()->receive($d->message(['total' => 1100000.0])), 'tiền là float');
    },

    '06 cùng phiên bản mà khác nội dung thì báo lỗi' => function (Harness $t) use ($service) {
        $d = new DebtFactory($t);
        $message = $d->message();
        $service()->receive($message);
        $d->f->fails('idempotency_mismatch', fn () => $service()->receive(['partner_name' => 'Công ty B'] + $message), 'khác nội dung');
        $d->f->fails('idempotency_mismatch', fn () => $service()->receive(['source_id' => 'HD-KHAC'] + $message), 'dùng lại mã sự kiện');
    },

    '07 hóa đơn đã ghi sổ mà bị sửa: phải đảo rồi ghi lại' => function (Harness $t) use ($service, $post, $items) {
        $d = new DebtFactory($t);
        $message = $d->message();
        $old = $service()->draft($d->f->staff, $service()->receive($message)->id, '2026-03-10');
        $post($d, $old);
        $new = $service()->receive(['event_id' => 'v2', 'source_version' => 2, 'total' => '2200000',
            'lines' => [['net' => '2000000', 'tax' => '200000']]] + $message);
        $t->check($new->status === Status::NeedsAdjustment, 'cần điều chỉnh');
        $t->check($service()->draft($d->f->staff, $new->id, '2026-03-10')->status === Status::NeedsAdjustment, 'chưa đảo thì chưa ghi được');
        $reversal = app(ReversalService::class)->create($d->f->staff, $old->entry_id, '2026-03-12', 'Hóa đơn sửa', 'dao-1');
        $reversal = app(EntryService::class)->submit($d->f->staff, $reversal->id, 1);
        app(PostingService::class)->approve($d->f->chief, $reversal->id, 2);
        $t->check($old->fresh()->status === Status::Superseded && $items($d)->sole()->status === OpenItemStatus::Reversed, 'bản cũ hết hiệu lực');
        $post($d, $service()->draft($d->f->staff, $new->id, '2026-03-12'));
        $t->check($items($d)->where('status', 'open')->sole()->money('open_amount')->format() === '2.200.000', 'nợ theo bản mới');
    },

    '08 bản mới tới khi bản cũ chưa có bút toán; bản cũ tới muộn' => function (Harness $t) use ($service) {
        $d = new DebtFactory($t);
        $message = $d->message();
        $v2 = $service()->receive(['event_id' => 'b', 'source_version' => 2] + $message);
        $v3 = $service()->receive(['event_id' => 'c', 'source_version' => 3] + $message);
        $v1 = $service()->receive($message);
        $t->check([$v1->status, $v2->fresh()->status, $v3->fresh()->status] === [Status::Superseded, Status::Superseded, Status::Received], 'chỉ bản 3 còn hiệu lực');
        $d->f->fails('source_changed', fn () => $service()->draft($d->f->staff, $v1->id, '2026-03-10'), 'không lập từ bản cũ');
    },

    '09 không đảo được bút toán khi khoản nợ đang có đề nghị chi' => function (Harness $t) use ($service, $post, $items) {
        $d = new DebtFactory($t);
        $request = $service()->draft($d->f->staff, $service()->receive($d->message())->id, '2026-03-10');
        $post($d, $request);
        $item = $items($d)->sole();
        app(OpenItems::class)->reserve($item, $item->available());
        $reversal = app(ReversalService::class)->create($d->f->staff, $request->entry_id, '2026-03-12', 'Thử đảo', 'dao-2');
        app(EntryService::class)->submit($d->f->staff, $reversal->id, 1);
        $d->f->fails('open_item_in_use', fn () => app(PostingService::class)->approve($d->f->chief, $reversal->id, 2), 'đang giữ chỗ');
        $t->check($reversal->fresh()->status === EntryStatus::Submitted && $request->fresh()->status === Status::Posted, 'không đổi gì');
    },

    '10 hủy nháp thì lập lại được, sửa nháp không đổi được số tiền' => function (Harness $t) use ($service, $lines) {
        $d = new DebtFactory($t);
        $request = $service()->draft($d->f->staff, $service()->receive($d->message())->id, '2026-03-10');
        app(EntryService::class)->update($d->f->staff, $request->entry_id, 1, $d->f->data(['description' => 'Đổi diễn giải']));
        $t->check($lines($request->fresh())['331'] === [0, 1100000], 'giữ nguyên số tiền');
        app(EntryService::class)->cancel($d->f->staff, $request->entry_id, 2, 'Lập nhầm ngày');
        $t->check($request->fresh()->status === Status::Received, 'trở lại hàng chờ');
        $again = $service()->draft($d->f->staff, $request->id, '2026-03-11');
        $t->check($again->entry_id !== $request->entry_id && $again->status === Status::Drafted, 'bút toán mới');
    },

    '11 sai quyền, sai đơn vị' => function (Harness $t) use ($service) {
        $d = new DebtFactory($t);
        $other = new DebtFactory($t, 'T-KHAC');
        $id = $service()->receive($d->message())->id;
        $t->denied(403, fn () => $service()->draft($d->f->controller, $id, '2026-03-10'), 'kiểm soát viên');
        $t->denied(404, fn () => $service()->draft($other->f->staff, $id, '2026-03-10'), 'đơn vị khác');
    },
];
