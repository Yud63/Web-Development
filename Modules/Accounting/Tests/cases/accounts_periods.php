<?php

use Illuminate\Support\Facades\DB;
use Modules\Accounting\Database\Seeders\AccountingChartSeeder;
use Modules\Accounting\Enums\PeriodStatus;
use Modules\Accounting\Enums\UnitRole;
use Modules\Accounting\Exceptions\AccountingException;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Models\Period;
use Modules\Accounting\Models\Unit;
use Modules\Accounting\Models\UnitMember;
use Modules\Accounting\Services\Accounts;
use Modules\Accounting\Services\Periods;
use Modules\Accounting\Support\DefaultAccounts;
use Modules\Accounting\Tests\Harness;

/** ACC-CHG-00, Phần 3: tài khoản và kỳ kế toán. */
$unit = fn (string $code): Unit => Unit::firstOrCreate(['code' => $code], [
    'name' => $code, 'base_currency' => 'VND', 'timezone' => 'Asia/Ho_Chi_Minh',
]);
$fails = function (Harness $t, string $want, Closure $action, string $label): void {
    try {
        $action();
    } catch (Throwable $e) {
        $got = $e instanceof AccountingException ? $e->errorCode : get_class($e);
        $t->check($got === $want, "$label (nhận $got: {$e->getMessage()})");

        return;
    }
    throw new RuntimeException("$label (không báo lỗi)");
};
$accounts = fn (): Accounts => app(Accounts::class);
$periods = fn (): Periods => app(Periods::class);
$id = fn (Unit $unit, string $code): int => Account::where('unit_id', $unit->id)->where('code', $code)->firstOrFail()->id;

return [
    '01 nạp tài khoản hai lần không nhân đôi, đúng cha con' => function (Harness $t) use ($unit, $accounts) {
        $a = $unit('T-A');
        $accounts()->loadDefaults($a->id);
        Account::where('unit_id', $a->id)->where('code', '642')->update(['name' => 'Tên đã sửa']);
        $accounts()->loadDefaults($a->id);
        $rows = Account::where('unit_id', $a->id)->with('parent')->get()->keyBy('code');
        $t->check($rows->count() === count(DefaultAccounts::LIST), 'đủ số tài khoản');
        $t->check($rows['642']->name === 'Tên đã sửa', 'không ghi đè');
        foreach (DefaultAccounts::LIST as [$code, , $type, $side, $parent]) {
            $t->check($rows[$code]->parent?->code === $parent, "$code đúng tài khoản cha");
            $t->check($rows[$code]->type === $type && $rows[$code]->normal_side === $side, "$code đúng loại và bên");
        }
    },

    '02 trùng mã trong một đơn vị bị chặn, khác đơn vị thì được' => function (Harness $t) use ($unit) {
        $make = fn (Unit $u) => Account::create(['unit_id' => $u->id, 'code' => '111', 'name' => 'x',
            'type' => 'asset', 'normal_side' => 'debit', 'is_postable' => true]);
        [$a, $b] = [$unit('T-A'), $unit('T-B')];
        $make($a);
        $make($b);
        $t->duplicate(fn () => $make($a), 'database chặn trùng mã');
    },

    '03 chỉ hạch toán vào tài khoản chi tiết, còn dùng, đúng đơn vị' => function (Harness $t) use ($unit, $accounts, $id, $fails) {
        [$a, $b] = [$unit('T-A'), $unit('T-B')];
        $accounts()->loadDefaults($a->id);
        $accounts()->loadDefaults($b->id);
        $t->check($accounts()->postable($a->id, $id($a, '33311'))->code === '33311', 'tài khoản chi tiết dùng được');
        foreach (['133', '333', '3331'] as $code) {
            $fails($t, 'account_not_postable', fn () => $accounts()->postable($a->id, $id($a, $code)), "$code là tổng hợp");
        }
        $fails($t, 'account_not_postable', fn () => $accounts()->postable($a->id, $id($b, '111')), 'của đơn vị khác');
        Account::whereKey($id($a, '111'))->update(['is_active' => false]);
        $fails($t, 'account_not_postable', fn () => $accounts()->postable($a->id, $id($a, '111')), 'đã ngừng dùng');
    },

    '04 tạo 12 kỳ, chạy lại không nhân đôi, đúng năm nhuận' => function (Harness $t) use ($unit, $periods) {
        $a = $unit('T-A');
        $periods()->createYear($a->id, 2028);
        $periods()->createYear($a->id, 2028);
        $rows = Period::where('unit_id', $a->id)->orderBy('period_no')->get();
        $t->check($rows->count() === 12, '12 kỳ');
        $t->check($rows[1]->end_date->toDateString() === '2028-02-29', 'tháng 2 năm nhuận');
        $t->check($rows[11]->end_date->toDateString() === '2028-12-31', 'hết năm');
        $t->check($rows->every(fn ($p) => $p->status === PeriodStatus::Open && $p->version === 1), 'đều đang mở');
    },

    '05 kỳ chồng ngày bị chặn, kỳ liền nhau thì được' => function (Harness $t) use ($unit, $periods, $fails) {
        [$a, $b] = [$unit('T-A'), $unit('T-B')];
        $periods()->create($a->id, 2026, 1, '2026-01-10', '2026-01-20');
        foreach ([['2026-01-20', '2026-01-25'], ['2026-01-01', '2026-01-10'], ['2026-01-12', '2026-01-15'], ['2026-01-01', '2026-01-31']] as [$from, $to]) {
            $fails($t, 'period_overlap', fn () => $periods()->create($a->id, 2026, 2, $from, $to), "$from đến $to");
        }
        $periods()->create($a->id, 2026, 2, '2026-01-21', '2026-01-31');
        $periods()->create($b->id, 2026, 1, '2026-01-10', '2026-01-20');
        $t->duplicate(fn () => $periods()->create($a->id, 2026, 2, '2026-02-01', '2026-02-28'), 'trùng số kỳ');
        $fails($t, InvalidArgumentException::class, fn () => $periods()->create($a->id, 2026, 3, '2026-03-31', '2026-03-01'), 'ngày đầu sau ngày cuối');
        $fails($t, InvalidArgumentException::class, fn () => $periods()->create($a->id, 2026, 3, '2026-02-30', '2026-03-01'), 'ngày không có thật');
    },

    '06 tìm kỳ theo ngày chứng từ' => function (Harness $t) use ($unit, $periods, $fails) {
        [$a, $b] = [$unit('T-A'), $unit('T-B')];
        $periods()->createYear($a->id, 2026);
        foreach (['2026-01-01' => 1, '2026-01-31' => 1, '2026-02-01' => 2, '2026-12-31' => 12] as $date => $no) {
            $t->check($periods()->forDate($a->id, $date)->period_no === $no, "$date thuộc kỳ $no");
        }
        $fails($t, 'period_not_found', fn () => $periods()->forDate($a->id, '2027-01-01'), 'chưa có kỳ');
        $fails($t, 'period_not_found', fn () => $periods()->forDate($b->id, '2026-01-01'), 'đơn vị khác');
        $fails($t, InvalidArgumentException::class, fn () => $periods()->forDate($a->id, '01/01/2026'), 'sai dạng ngày');
    },

    '07 kỳ đã khóa không nhận bút toán' => function (Harness $t) use ($unit, $periods, $fails) {
        $a = $unit('T-A');
        $periods()->createYear($a->id, 2026);
        $set = fn (PeriodStatus $s) => Period::where('unit_id', $a->id)->where('period_no', 1)->update(['status' => $s->value]);
        $t->check($periods()->forPosting($a->id, '2026-01-15')->period_no === 1, 'kỳ mở');
        $set(PeriodStatus::Reconciling);
        $t->check($periods()->forPosting($a->id, '2026-01-15')->period_no === 1, 'kỳ đang đối soát');
        $set(PeriodStatus::Closed);
        $fails($t, 'period_closed', fn () => $periods()->forPosting($a->id, '2026-01-15'), 'kỳ đã khóa');
        DB::rollBack(0);
        $fails($t, LogicException::class, fn () => $periods()->forPosting($a->id, '2026-01-15'), 'ngoài transaction');
    },

    '08 chỉ thấy tài khoản và kỳ của đơn vị mình' => function (Harness $t) use ($unit, $accounts, $periods) {
        [$a, $b] = [$unit('T-A'), $unit('T-B')];
        foreach ([$a, $b] as $u) {
            $accounts()->loadDefaults($u->id);
            $periods()->createYear($u->id, 2026);
        }
        UnitMember::create(['unit_id' => $a->id, 'user_id' => ($user = $t->user())->id, 'role' => UnitRole::Staff]);
        foreach ([Account::class, Period::class] as $model) {
            $t->check($model::visibleTo($user)->distinct()->pluck('unit_id')->all() === [$a->id], class_basename($model));
        }
    },

    '09 seeder mẫu chạy hai lần không nhân đôi' => function (Harness $t) use ($unit) {
        $ids = [$unit('DEMO-A')->id, $unit('DEMO-B')->id];
        (new AccountingChartSeeder)->run();
        (new AccountingChartSeeder)->run();
        $t->check(Account::whereIn('unit_id', $ids)->whereIn('code', array_column(DefaultAccounts::LIST, 0))->count() === 2 * count(DefaultAccounts::LIST), 'tài khoản');
        $t->check(Period::whereIn('unit_id', $ids)->whereIn('fiscal_year', [2026, 2027])->count() === 48, '2 đơn vị, 2 năm, 12 kỳ');
    },
];
