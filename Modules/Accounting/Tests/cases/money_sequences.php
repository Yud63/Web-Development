<?php

use Illuminate\Support\Facades\DB;
use Modules\Accounting\Database\Seeders\AccountingCurrencySeeder;
use Modules\Accounting\Enums\DocumentType;
use Modules\Accounting\Models\Currency;
use Modules\Accounting\Models\Unit;
use Modules\Accounting\Services\Sequences;
use Modules\Accounting\Support\Money;
use Modules\Accounting\Tests\Harness;

/** ACC-CHG-00, Phần 2: tiền và đánh số chứng từ. */
$vnd = new Currency(['code' => 'VND', 'name' => 'VND', 'precision' => 0]);
$usd = new Currency(['code' => 'USD', 'name' => 'USD', 'precision' => 2]);
$unit = fn (string $code): Unit => Unit::create([
    'code' => $code, 'name' => $code, 'base_currency' => 'VND', 'timezone' => 'Asia/Ho_Chi_Minh',
]);
$fails = function (Harness $t, string $class, Closure $action, string $label): void {
    try {
        $action();
    } catch (Throwable $e) {
        $t->check($e instanceof $class, "$label (nhận ".get_class($e).')');

        return;
    }
    throw new RuntimeException("$label (không báo lỗi)");
};
$next = fn (Unit $unit, int $year = 2026): int => app(Sequences::class)->next($unit->id, $year, DocumentType::Entry);

return [
    '01 cộng số lẻ không sai lệch' => function (Harness $t) use ($usd) {
        $sum = Money::of(0, $usd);
        for ($i = 0; $i < 1000; $i++) {
            $sum = $sum->plus(Money::of('0.10', $usd));
        }
        $t->check((string) $sum === '100.00', '1000 lần 0.10 bằng 100.00');
        $t->check(Money::of('0.1', $usd)->plus(Money::of('0.2', $usd))->equals(Money::of('0.3', $usd)), '0.1 + 0.2 = 0.3');
        $t->check((string) Money::of('1', $usd)->minus(Money::of('1.01', $usd)) === '-0.01', 'trừ ra số âm');
    },

    '02 từ chối float, sai dạng, thừa số lẻ, quá lớn' => function (Harness $t) use ($vnd, $usd, $fails) {
        foreach ([1.5, 100.0, null, true, '', '1e5', '1,000', ' 1', "1\n", '12345678901234567'] as $bad) {
            $fails($t, InvalidArgumentException::class, fn () => Money::of($bad, $usd), 'từ chối '.var_export($bad, true));
        }
        $fails($t, InvalidArgumentException::class, fn () => Money::of('100.5', $vnd), 'VND không có số lẻ');
        $fails($t, InvalidArgumentException::class, fn () => Money::of('1.005', $usd), 'USD 2 số lẻ');
        $max = Money::of('9999999999999999', $vnd);
        $fails($t, InvalidArgumentException::class, fn () => $max->plus(Money::of(1, $vnd)), 'cộng vượt giới hạn');
    },

    '03 không trộn hai loại tiền' => function (Harness $t) use ($vnd, $usd, $fails) {
        foreach (['plus', 'minus', 'compare', 'equals'] as $method) {
            $fails($t, InvalidArgumentException::class, fn () => Money::of(1, $vnd)->$method(Money::of(1, $usd)), $method);
        }
    },

    '04 quy đổi làm tròn nửa lên' => function (Harness $t) use ($vnd, $usd, $fails) {
        foreach ([['0.01', '50', '1'], ['0.01', '49', '0'], ['-0.01', '50', '-1'], ['10.55', '25000.5', '263755']] as [$amount, $rate, $want]) {
            $got = (string) Money::of($amount, $usd)->convert($rate, $vnd);
            $t->check($got === $want, "$amount x $rate = $want (nhận $got)");
        }
        foreach (['0', '-1', 25000.5] as $bad) {
            $fails($t, InvalidArgumentException::class, fn () => Money::of(1, $usd)->convert($bad, $vnd), 'tỷ giá sai');
        }
    },

    '05 lưu và đọc lại decimal(20,4)' => function (Harness $t) use ($vnd, $usd) {
        $t->check(Money::of('1.5', $usd)->toDatabase() === '1.5000', '4 số lẻ');
        $t->check((string) Money::of('100000.0000', $vnd) === '100000', 'đọc lại VND');
    },

    '06 seeder tiền tệ chạy hai lần, không ghi đè' => function (Harness $t) {
        (new AccountingCurrencySeeder)->run();
        Currency::findOrFail('USD')->update(['name' => 'Tên đã sửa']);
        (new AccountingCurrencySeeder)->run();
        $t->check(Currency::whereIn('code', ['VND', 'USD'])->count() === 2, 'không nhân đôi');
        $t->check(Currency::findOrFail('VND')->precision === 0 && Currency::findOrFail('USD')->precision === 2, 'đúng số lẻ');
        $t->check(Currency::findOrFail('USD')->name === 'Tên đã sửa', 'không ghi đè');
        $t->duplicate(fn () => Currency::create(['code' => 'VND', 'name' => 'x', 'precision' => 0]), 'chặn trùng mã');
    },

    '07 số tăng liên tục, tách theo đơn vị và năm' => function (Harness $t) use ($unit, $next) {
        [$a, $b] = [$unit('T-A'), $unit('T-B')];
        $t->check([$next($a), $next($a), $next($a)] === [1, 2, 3], '1, 2, 3');
        $t->check($next($b) === 1, 'đơn vị khác bắt đầu từ 1');
        $t->check($next($a, 2027) === 1, 'năm khác bắt đầu từ 1');
        $t->check($next($a) === 4, 'dãy cũ không đổi');
    },

    '08 nghiệp vụ hủy thì số được trả lại' => function (Harness $t) use ($unit, $next) {
        $a = $unit('T-A');
        $next($a);
        try {
            DB::transaction(function () use ($a, $next, $t) {
                $t->check($next($a) === 2, 'lấy số 2');
                throw new DomainException;
            });
        } catch (DomainException) {
        }
        $t->check($next($a) === 2, 'số 2 được cấp lại');
    },

    '09 cấp số ngoài transaction bị từ chối' => function (Harness $t) use ($unit, $next, $fails) {
        $a = $unit('T-A');
        DB::rollBack(0);
        $fails($t, LogicException::class, fn () => $next($a), 'báo lỗi');
    },
];
