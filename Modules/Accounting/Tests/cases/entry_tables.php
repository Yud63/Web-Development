<?php

use Modules\Accounting\Enums\EntryStatus;
use Modules\Accounting\Models\Currency;
use Modules\Accounting\Models\Posting;
use Modules\Accounting\Models\Reversal;
use Modules\Accounting\Support\Money;
use Modules\Accounting\Tests\EntryFactory;
use Modules\Accounting\Tests\Harness;

/** ACC-CHG-01, Phần 1: bảng và model bút toán. */
$blocked = function (Harness $t, Closure $action, string $label): void {
    try {
        $action();
    } catch (LogicException) {
        $t->check(true, $label);

        return;
    }
    throw new RuntimeException("$label (không bị chặn)");
};

return [
    '01 database chặn ghi sổ hai lần, trùng số và đảo hai lần' => function (Harness $t) {
        $f = new EntryFactory($t);
        [$a, $b, $c] = [$f->entry(EntryStatus::Posted), $f->entry(EntryStatus::Posted), $f->entry(EntryStatus::Submitted)];
        $row = fn (string $id, int $no) => ['entry_id' => $id, 'unit_id' => $f->unit->id, 'fiscal_year' => 2026,
            'entry_no' => $no, 'posted_by' => $f->chief->id, 'posted_at' => now()];
        $t->duplicate(fn () => Posting::create($row($a->id, 99)), 'ghi sổ hai lần');
        $t->duplicate(fn () => Posting::create($row($c->id, 1)), 'trùng số bút toán');
        Reversal::create(['original_entry_id' => $a->id, 'reversal_entry_id' => $b->id, 'reason' => 'x']);
        $t->duplicate(fn () => Reversal::create(['original_entry_id' => $a->id, 'reversal_entry_id' => $c->id, 'reason' => 'x']), 'đảo hai lần');
    },

    '02 đã ghi sổ thì không sửa, không xóa' => function (Harness $t) use ($blocked) {
        $entry = (new EntryFactory($t))->entry(EntryStatus::Posted);
        $blocked($t, fn () => $entry->update(['description' => 'sửa']), 'sửa bút toán');
        $blocked($t, fn () => $entry->fresh()->delete(), 'xóa bút toán');
        $blocked($t, fn () => $entry->posting->update(['entry_no' => 9]), 'sửa lần ghi sổ');
    },

    '03 số bút toán và số tiền hiển thị đúng dạng' => function (Harness $t) {
        $f = new EntryFactory($t);
        $t->check($f->entry(EntryStatus::Posted)->posting->number() === 'BT-2026-000001', 'số bút toán');
        $vnd = Currency::find('VND');
        foreach (['0' => '0', '999' => '999', '1500000' => '1.500.000', '-20000' => '-20.000'] as $in => $out) {
            $t->check(Money::of((string) $in, $vnd)->format() === $out, "$in");
        }
    },
];
