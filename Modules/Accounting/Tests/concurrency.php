<?php

/**
 * Thử nhiều tiến trình lấy số cùng lúc. Chỉ chạy trên máy cá nhân; tự xóa dữ liệu thử.
 *   docker compose --profile mysql exec -T app php Modules/Accounting/Tests/concurrency.php
 */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Accounting\Enums\DocumentType;
use Modules\Accounting\Models\Unit;
use Modules\Accounting\Services\Sequences;

require dirname(__DIR__, 3).'/vendor/autoload.php';
$app = require dirname(__DIR__, 3).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment(['local', 'testing'])) {
    exit('Chỉ chạy khi APP_ENV là local hoặc testing.'.PHP_EOL);
}

if (isset($argv[1])) { // tiến trình con: lấy 25 số
    for ($i = 0; $i < 25; $i++) {
        echo DB::transaction(fn () => app(Sequences::class)->next((int) $argv[1], 2026, DocumentType::Entry)).PHP_EOL;
    }
    exit(0);
}

$unit = Unit::create(['code' => 'CC-'.Str::random(10), 'name' => 'Thử đồng thời', 'base_currency' => 'VND', 'timezone' => 'UTC']);
try {
    $children = [];
    for ($i = 0; $i < 8; $i++) {
        $process = proc_open([PHP_BINARY, __FILE__, (string) $unit->id], [1 => ['pipe', 'w'], 2 => STDERR], $pipes);
        $children[] = [$process, $pipes[1]];
    }
    $numbers = [];
    $failed = 0;
    foreach ($children as [$process, $pipe]) {
        array_push($numbers, ...array_filter(explode(PHP_EOL, stream_get_contents($pipe))));
        fclose($pipe);
        $failed += proc_close($process) === 0 ? 0 : 1;
    }
    $numbers = array_map('intval', $numbers);
    sort($numbers);
    $ok = $failed === 0 && $numbers === range(1, 200);
    echo ($ok ? 'PASS' : 'FAIL').': 8 tiến trình, '.count(array_unique($numbers)).'/200 số khác nhau.'.PHP_EOL;
} finally {
    DB::table('acc_sequences')->where('unit_id', $unit->id)->delete();
    $unit->delete();
}
exit($ok ? 0 : 1);
