<?php

use Illuminate\Support\Facades\DB;
use Modules\Accounting\Enums\EntryStatus;
use Modules\Accounting\Enums\InvoicePart;
use Modules\Accounting\Enums\InvoiceType;
use Modules\Accounting\Enums\OpenItemStatus;
use Modules\Accounting\Enums\PaymentStatus;
use Modules\Accounting\Events\EntryStatusChanged;
use Modules\Accounting\Models\AccountMapping;
use Modules\Accounting\Models\Currency;
use Modules\Accounting\Models\OpenItem;
use Modules\Accounting\Models\PaymentProof;
use Modules\Accounting\Models\Posting;
use Modules\Accounting\Services\AccountMappings;
use Modules\Accounting\Services\OpenItems;
use Modules\Accounting\Services\PostingService;
use Modules\Accounting\Support\Money;
use Modules\Accounting\Tests\DebtFactory;
use Modules\Accounting\Tests\Harness;

/** ACC-CHG-02, ACC-CHG-03, Phần 1: bảng, model, bảng chọn tài khoản, số tiền khoản nợ. */
$vnd = fn (string $amount): Money => Money::of($amount, Currency::find('VND'));

return [
    '01 database chặn hóa đơn trùng và khoản nợ trùng' => function (Harness $t) {
        $d = new DebtFactory($t);
        $item = $d->item();
        $same = $item->postingRequest->replicate(['event_id']);
        $t->duplicate(fn () => $same->fill(['event_id' => 'khac'])->save(), 'cùng hóa đơn, cùng phiên bản');
        $event = $item->postingRequest->replicate();
        $t->duplicate(fn () => $event->fill(['source_version' => 2])->save(), 'cùng mã sự kiện');
        $t->duplicate(fn () => $item->replicate()->save(), 'hai khoản nợ cho một hóa đơn');
    },

    '02 database chặn dùng lại mã giao dịch ngân hàng' => function (Harness $t) {
        $d = new DebtFactory($t);
        $proof = fn (string $ref) => PaymentProof::create(['payment_request_id' => $d->payment(PaymentStatus::AwaitingPayment, [[$d->item(), '1000']])->id,
            'pay_account_id' => $d->f->account('112'), 'bank_reference' => $ref, 'paid_date' => '2026-03-16', 'amount' => '1000',
            'entry_id' => $d->f->entry(EntryStatus::Posted)->id, 'confirmed_by' => $d->f->staff->id]);
        $proof('FT001');
        $t->duplicate(fn () => $proof('FT001'), 'trùng mã giao dịch');
        $t->check($proof('FT002')->exists, 'mã khác thì được');
    },

    '03 bảng chọn tài khoản: đúng mặc định, thiếu thì báo lỗi' => function (Harness $t) {
        $d = new DebtFactory($t);
        $unit = $d->f->unit->id;
        $code = fn (InvoiceType $type, InvoicePart $part) => app(AccountMappings::class)->account($unit, $type, $part)->code;
        $t->check([$code(InvoiceType::Sale, InvoicePart::Total), $code(InvoiceType::Sale, InvoicePart::Net), $code(InvoiceType::Sale, InvoicePart::Tax)] === ['131', '511', '33311'], 'hóa đơn bán');
        $t->check([$code(InvoiceType::PurchaseGoods, InvoicePart::Net), $code(InvoiceType::PurchaseService, InvoicePart::Net)] === ['156', '642'], 'hóa đơn mua');
        AccountMapping::where('unit_id', $unit)->where('document_type', 'purchase_goods')->where('line_kind', 'net')->delete();
        $d->f->fails('mapping_missing', fn () => $code(InvoiceType::PurchaseGoods, InvoicePart::Net), 'thiếu tài khoản');
    },

    '04 chỉ Kế toán trưởng đổi bảng chọn tài khoản, phần tổng phải vào 131 hoặc 331' => function (Harness $t) {
        $d = new DebtFactory($t);
        $set = fn ($user, InvoicePart $part, string $code) => app(AccountMappings::class)->set($user, $d->f->unit->id, InvoiceType::PurchaseService, $part, $d->f->account($code));
        $t->denied(403, fn () => $set($d->f->staff, InvoicePart::Net, '641'), 'kế toán viên');
        $t->check($set($d->f->chief, InvoicePart::Net, '641')->account->code === '641', 'kế toán trưởng');
        $d->f->fails('account_not_postable', fn () => $set($d->f->chief, InvoicePart::Total, '111'), 'phần tổng sai tài khoản');
        $d->f->fails('account_not_postable', fn () => $set($d->f->chief, InvoicePart::Tax, '133'), 'tài khoản tổng hợp');
    },

    '05 giữ chỗ, trả chỗ, giảm nợ: số tiền luôn đúng' => function (Harness $t) use ($vnd) {
        $d = new DebtFactory($t);
        $items = app(OpenItems::class);
        $item = $d->item('1100000');
        $items->reserve($item, $vnd('600000'));
        $t->check($item->available()->format() === '500.000' && $item->status === OpenItemStatus::Open, 'giữ chỗ 600.000');
        $d->f->fails('exceeds_open_amount', fn () => $items->reserve($item, $vnd('500001')), 'vượt phần còn lại 1 đồng');
        $items->settle($item, $vnd('600000'));
        $t->check($item->money('open_amount')->format() === '500.000' && $item->status === OpenItemStatus::Partial, 'còn nợ 500.000');
        $items->reserve($item, $vnd('500000'));
        $items->release($item, $vnd('500000'));
        $t->check($item->available()->format() === '500.000', 'hủy thì trả lại chỗ');
        $items->reserve($item, $vnd('500000'));
        $items->settle($item, $vnd('500000'));
        $t->check($item->fresh()->status === OpenItemStatus::Settled, 'trả hết');
    },

    '06 không đảo được khoản nợ đang giữ chỗ hoặc đã trả' => function (Harness $t) use ($vnd) {
        $d = new DebtFactory($t);
        $items = app(OpenItems::class);
        [$free, $held] = [$d->item(), $d->item()];
        $items->reserve($held, $vnd('1'));
        $d->f->fails('open_item_in_use', fn () => $items->reverse($held), 'đang giữ chỗ');
        $items->reverse($free);
        $t->check($free->fresh()->status === OpenItemStatus::Reversed && $free->available()->format() === '0', 'đã đảo');
    },

    '07 lỗi ở nơi nghe sự kiện thì không ghi sổ' => function (Harness $t) {
        $d = new DebtFactory($t);
        $id = $d->f->entry(EntryStatus::Submitted)->id;
        $broken = true;
        app('events')->listen(EntryStatusChanged::class, function () use (&$broken): void {
            if ($broken) {
                throw new RuntimeException('hỏng');
            }
        });
        try {
            DB::transaction(fn () => app(PostingService::class)->approve($d->f->chief, $id, 1));
        } catch (RuntimeException) {
        } finally {
            $broken = false;
        }
        $t->check(Posting::where('entry_id', $id)->doesntExist(), 'không có dòng ghi sổ');
        $t->check(OpenItem::where('unit_id', $d->f->unit->id)->doesntExist(), 'không có khoản nợ');
    },
];
