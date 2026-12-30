<?php

/**
 * 8 tiến trình cùng duyệt một bút toán: đúng một tiến trình ghi sổ. Chỉ chạy trên máy cá nhân; tự xóa dữ liệu thử.
 *   docker compose --profile mysql exec -T app php Modules/Accounting/Tests/posting_concurrency.php
 */

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Enums\EntryStatus;
use Modules\Accounting\Exceptions\AccountingException;
use Modules\Accounting\Services\PostingService;
use Modules\Accounting\Tests\EntryFactory;
use Modules\Accounting\Tests\Harness;

require dirname(__DIR__, 3).'/vendor/autoload.php';
$app = require dirname(__DIR__, 3).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment(['local', 'testing'])) {
    exit('Chỉ chạy khi APP_ENV là local hoặc testing.'.PHP_EOL);
}

if (isset($argv[1])) { // tiến trình con: chờ tới cùng một thời điểm rồi duyệt
    [, $userId, $entryId, $at] = $argv;
    $user = User::findOrFail($userId);
    time_sleep_until((float) $at);
    try {
        app(PostingService::class)->approve($user, $entryId, 1);
        echo 'posted';
    } catch (AccountingException $e) {
        echo $e->errorCode;
    }
    exit(0);
}

$factory = new EntryFactory(new Harness, 'CC-'.bin2hex(random_bytes(4)));
$unitId = $factory->unit->id;
$users = [$factory->staff->id, $factory->chief->id, $factory->chief2->id, $factory->controller->id];
$ok = false;
try {
    $entry = $factory->entry(EntryStatus::Submitted);
    $at = microtime(true) + 4;
    $children = [];
    for ($i = 0; $i < 8; $i++) {
        $chief = $i % 2 ? $factory->chief->id : $factory->chief2->id;
        $children[] = [proc_open([PHP_BINARY, __FILE__, (string) $chief, $entry->id, (string) $at], [1 => ['pipe', 'w'], 2 => STDERR], $pipes), $pipes[1]];
    }
    $results = [];
    foreach ($children as [$process, $pipe]) {
        $results[] = stream_get_contents($pipe);
        proc_close($process);
    }
    $counts = array_count_values($results);
    $rows = DB::table('acc_postings')->where('entry_id', $entry->id)->count();
    $ok = ($counts['posted'] ?? 0) === 1 && ($counts['invalid_transition'] ?? 0) === 7 && $rows === 1;
    echo ($ok ? 'PASS' : 'FAIL').': 8 người duyệt cùng lúc, '.$rows.' lần ghi sổ. '.json_encode($counts).PHP_EOL;
} finally {
    $entries = DB::table('acc_entries')->where('unit_id', $unitId)->pluck('id');
    DB::table('acc_postings')->where('unit_id', $unitId)->delete();
    DB::table('acc_entry_lines')->whereIn('entry_id', $entries)->delete();
    DB::table('acc_accounts')->where('unit_id', $unitId)->update(['parent_id' => null]);
    foreach (['acc_entries', 'acc_sequences', 'acc_audits', 'acc_periods', 'acc_accounts', 'acc_unit_members'] as $table) {
        DB::table($table)->where('unit_id', $unitId)->delete();
    }
    DB::table('acc_units')->where('id', $unitId)->delete();
    User::whereIn('id', $users)->get()->each->delete();
}
exit($ok ? 0 : 1);
