<?php

use Modules\Accounting\Enums\EntryStatus;
use Modules\Accounting\Enums\EntryType;
use Modules\Accounting\Models\Entry;
use Modules\Accounting\Models\Reversal;
use Modules\Accounting\Services\EntryService;
use Modules\Accounting\Services\LedgerService;
use Modules\Accounting\Services\PostingService;
use Modules\Accounting\Services\ReversalService;
use Modules\Accounting\Tests\EntryFactory;
use Modules\Accounting\Tests\Harness;

/** ACC-CHG-01, Phần 4: đảo, sổ tài khoản, nhật ký. */
$ledger = fn (EntryFactory $f, string $code, string $from = '2026-03-01', string $to = '2026-03-31'): array => app(LedgerService::class)->account($f->staff, $f->unit->id, $f->account($code), $from, $to);
$reverse = fn (EntryFactory $f, string $id, string $key = 'd1', string $reason = 'Ghi nhầm'): Entry => app(ReversalService::class)->create($f->staff, $id, '2026-03-20', $reason, $key);

return [
    '01 sổ chỉ tính bút toán đã ghi, đúng đầu kỳ, phát sinh, cuối kỳ' => function (Harness $t) use ($ledger) {
        $f = new EntryFactory($t);
        $f->entry(EntryStatus::Posted, ['entry_date' => '2026-02-28']);
        $f->entry(EntryStatus::Posted);
        $f->entry(EntryStatus::Posted, [], [$f->line('642', '200000', '0'), $f->line('111', '0', '200000')]);
        $f->entry(EntryStatus::Posted, ['entry_date' => '2026-04-01']);
        foreach ([EntryStatus::Draft, EntryStatus::Submitted, EntryStatus::Rejected, EntryStatus::Cancelled] as $status) {
            $f->entry($status);
        }
        $book = $ledger($f, '111');
        $t->check((string) $book['opening'] === '500000', 'đầu kỳ');
        $t->check((string) $book['debit'] === '500000' && (string) $book['credit'] === '200000', 'phát sinh');
        $t->check((string) $book['closing'] === '800000' && count($book['rows']) === 2, 'cuối kỳ');
        $t->check((string) $ledger($f, '511')['closing'] === '-1000000', 'tài khoản dư Có là số âm');
    },

    '02 bút toán số dư đầu kỳ nằm ở dòng đầu kỳ, không tính vào phát sinh' => function (Harness $t) use ($ledger) {
        $f = new EntryFactory($t);
        $f->entry(EntryStatus::Posted, ['type' => EntryType::Opening, 'entry_date' => '2026-01-01'], [$f->line('111', '900', '0'), $f->line('411', '0', '900')]);
        $book = $ledger($f, '111', '2026-01-01', '2026-01-31');
        $t->check((string) $book['opening'] === '900' && $book['rows'] === [] && (string) $book['closing'] === '900', 'đầu kỳ 900');
        $t->check((string) $ledger($f, '111')['opening'] === '900', 'tháng sau vẫn mang sang');
    },

    '03 đảo rồi duyệt thì số dư trở về như cũ' => function (Harness $t) use ($ledger, $reverse) {
        $f = new EntryFactory($t);
        $original = $f->entry(EntryStatus::Posted);
        $draft = $reverse($f, $original->id);
        $t->check($draft->type === EntryType::Reversal && $draft->status === EntryStatus::Draft, 'bản đảo là bản nháp');
        $t->check((string) $ledger($f, '111')['closing'] === '500000', 'chưa duyệt thì số dư chưa đổi');
        app(EntryService::class)->submit($f->staff, $draft->id, 1);
        app(PostingService::class)->approve($f->chief, $draft->id, 2);
        $t->check((string) $ledger($f, '111')['closing'] === '0' && (string) $ledger($f, '511')['closing'] === '0', 'số dư về 0');
        $t->check(Reversal::where('original_entry_id', $original->id)->value('reversal_entry_id') === $draft->id, 'có liên kết gốc');
    },

    '04 mỗi bút toán chỉ đảo một lần; bản đảo đã hủy thì lập lại được' => function (Harness $t) use ($reverse) {
        $f = new EntryFactory($t);
        $id = $f->entry(EntryStatus::Posted)->id;
        $draft = $reverse($f, $id);
        $t->check($reverse($f, $id)->id === $draft->id, 'gửi lại cùng yêu cầu trả về bản cũ');
        $f->fails('already_reversed', fn () => $reverse($f, $id, 'd2'), 'lập bản đảo thứ hai');
        app(EntryService::class)->cancel($f->staff, $draft->id, 1, 'Nhầm');
        $t->check($reverse($f, $id, 'd3')->exists, 'lập lại sau khi hủy');
    },

    '05 chỉ đảo bút toán đã ghi sổ, phải có lý do, đúng quyền' => function (Harness $t) use ($reverse) {
        $f = new EntryFactory($t);
        $other = new EntryFactory($t, 'T-KHAC');
        $f->fails('not_reversible', fn () => $reverse($f, $f->entry(EntryStatus::Submitted)->id), 'chưa ghi sổ');
        $id = $f->entry(EntryStatus::Posted)->id;
        $f->fails('reason_required', fn () => $reverse($f, $id, 'd2', ' '), 'thiếu lý do');
        $t->denied(404, fn () => $reverse($other, $id), 'đơn vị khác');
    },

    '06 sửa bản đảo không làm đổi dòng tiền' => function (Harness $t) use ($reverse) {
        $f = new EntryFactory($t);
        $draft = $reverse($f, $f->entry(EntryStatus::Posted)->id);
        $edited = app(EntryService::class)->update($f->staff, $draft->id, 1, $f->data(['entry_date' => '2026-03-25'], '1'));
        $t->check($edited->lines[0]->credit === '500000.0000' && $edited->entry_date->toDateString() === '2026-03-25', 'chỉ đổi ngày');
    },

    '07 màn hình sổ và nhật ký đúng quyền' => function (Harness $t) {
        session()->flush();
        $f = new EntryFactory($t);
        $f->entry(EntryStatus::Posted);
        app(EntryService::class)->create($f->staff, $f->unit->id, $f->data(), 'k');
        $url = '/modules/accounting/ledger?from=2026-03-01&to=2026-03-31&account_id='.$f->account('111');
        $t->check(str_contains($t->request($f->staff, $url)->getContent(), '500.000'), 'thấy số dư');
        $other = new EntryFactory($t, 'T-KHAC');
        $t->check($t->request($other->staff, $url)->getStatusCode() === 404, 'tài khoản của đơn vị khác');
        $t->check($t->request($f->staff, '/modules/accounting/audits')->getStatusCode() === 403, 'kế toán viên không xem nhật ký');
        $t->check(str_contains($t->request($f->controller, '/modules/accounting/audits')->getContent(), 'Lập'), 'kiểm soát viên xem được');
    },
];
