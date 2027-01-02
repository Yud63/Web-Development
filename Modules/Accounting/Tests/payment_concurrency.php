<?php

/**
 * 8 đề nghị chi cho cùng một khoản nợ, duyệt cùng lúc: đúng một đề nghị được duyệt. Chỉ chạy trên máy cá nhân; tự xóa dữ liệu thử.
 *   docker compose --profile mysql exec -T app php Modules/Accounting/Tests/payment_concurrency.php
 */

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Enums\PaymentStatus;
use Modules\Accounting\Exceptions\AccountingException;
use Modules\Accounting\Services\PaymentService;
use Modules\Accounting\Tests\DebtFactory;
use Modules\Accounting\Tests\Harness;

require dirname(__DIR__, 3).'/vendor/autoload.php';
$app = require dirname(__DIR__, 3).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment(['local', 'testing'])) {
    exit('Chỉ chạy khi APP_ENV là local hoặc testing.'.PHP_EOL);
}

if (isset($argv[1])) { // tiến trình con: chờ tới cùng một thời điểm rồi duyệt
    [, $userId, $paymentId, $at] = $argv;
    $user = User::findOrFail($userId);
    time_sleep_until((float) $at);
    try {
        app(PaymentService::class)->approve($user, $paymentId, 1);
        echo 'approved';
    } catch (AccountingException $e) {
        echo $e->errorCode;
    }
    exit(0);
}

$d = new DebtFactory(new Harness, 'CC-'.bin2hex(random_bytes(4)));
$unitId = $d->f->unit->id;
$users = [$d->f->staff->id, $d->f->chief->id, $d->f->chief2->id, $d->f->controller->id];
$ok = false;
try {
    $item = $d->item('1100000');
    $payments = [];
    for ($i = 0; $i < 8; $i++) {
        $payments[] = $d->payment(PaymentStatus::Submitted, [[$item, '1100000']])->id;
    }
    $at = microtime(true) + 4;
    $children = [];
    foreach ($payments as $i => $id) {
        $chief = $i % 2 ? $d->f->chief->id : $d->f->chief2->id;
        $children[] = [proc_open([PHP_BINARY, __FILE__, (string) $chief, $id, (string) $at], [1 => ['pipe', 'w'], 2 => STDERR], $pipes), $pipes[1]];
    }
    $results = [];
    foreach ($children as [$process, $pipe]) {
        $results[] = stream_get_contents($pipe);
        proc_close($process);
    }
    $counts = array_count_values($results);
    $reserved = $item->fresh()->money('reserved_amount')->format();
    $ok = ($counts['approved'] ?? 0) === 1 && ($counts['exceeds_open_amount'] ?? 0) === 7 && $reserved === '1.100.000';
    echo ($ok ? 'PASS' : 'FAIL').": 8 đề nghị cùng lúc, giữ chỗ $reserved trên nợ 1.100.000. ".json_encode($counts).PHP_EOL;
} finally {
    DB::table('acc_payment_items')->whereIn('payment_request_id', DB::table('acc_payment_requests')->where('unit_id', $unitId)->pluck('id'))->delete();
    foreach (['acc_payment_requests', 'acc_open_items', 'acc_posting_requests', 'acc_account_mappings'] as $table) {
        DB::table($table)->where('unit_id', $unitId)->delete();
    }
    DB::table('acc_accounts')->where('unit_id', $unitId)->update(['parent_id' => null]);
    foreach (['acc_audits', 'acc_periods', 'acc_accounts', 'acc_unit_members'] as $table) {
        DB::table($table)->where('unit_id', $unitId)->delete();
    }
    DB::table('acc_units')->where('id', $unitId)->delete();
    User::whereIn('id', $users)->get()->each->delete();
}
exit($ok ? 0 : 1);
