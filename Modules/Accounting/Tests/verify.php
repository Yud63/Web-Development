<?php

/**
 * Kiểm thử phân hệ Kế toán. Chạy trong thư mục code nền:
 *   docker compose --profile mysql exec -T app php Modules/Accounting/Tests/verify.php
 * Chỉ chạy một phần: thêm tên file, ví dụ `... verify.php units`.
 *
 * Mỗi file Tests/cases/<phần>.php trả về mảng ['tên ca' => function (Harness $t) {...}].
 * Mỗi ca chạy trong transaction riêng rồi rollback, nên không để lại dữ liệu và không phụ thuộc nhau.
 */

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Accounting\Tests\Harness;
use Spatie\Permission\PermissionRegistrar;

require dirname(__DIR__, 3).'/vendor/autoload.php';
$app = require dirname(__DIR__, 3).'/bootstrap/app.php';
$app->instance('request', Request::create('http://localhost'));
$app->make(Kernel::class)->bootstrap();
$app->instance('env', 'testing');
config(['cache.default' => 'array', 'permission.cache.store' => 'array', 'session.driver' => 'array']);
Http::preventStrayRequests();

$only = $argv[1] ?? null;
$files = glob(__DIR__.'/cases/'.($only ? basename($only, '.php') : '*').'.php');
if (! $files) {
    fwrite(STDERR, 'Không tìm thấy file kiểm thử: '.($only ?? 'cases/*.php').PHP_EOL);
    exit(1);
}

$harness = new Harness;
$passed = 0;
$failed = 0;
foreach ($files as $file) {
    foreach (require $file as $name => $case) {
        $label = basename($file, '.php').': '.$name;
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        DB::beginTransaction();
        try {
            $case($harness);
            $passed++;
            echo "PASS: $label".PHP_EOL;
        } catch (Throwable $e) {
            $failed++;
            echo "FAIL: $label".PHP_EOL.'      '.get_class($e).': '.$e->getMessage()
                .' ('.basename($e->getFile()).':'.$e->getLine().')'.PHP_EOL;
        } finally {
            DB::rollBack(0);
            Auth::forgetGuards();
        }
    }
}
app(PermissionRegistrar::class)->forgetCachedPermissions();

echo ($failed ? 'FAIL' : 'PASS').": $passed ca đạt, $failed ca lỗi, {$harness->checks} phép kiểm tra. "
    .'Dữ liệu thử đã rollback.'.PHP_EOL;
exit($failed ? 1 : 0);