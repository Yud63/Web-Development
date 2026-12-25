<?php

namespace Modules\Accounting\Tests;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** Hàm dùng chung cho các file trong Tests/cases/. Image Docker không có PHPUnit. */
final class Harness
{
    public int $checks = 0;

    public function check(bool $ok, string $label): void
    {
        if (! $ok) {
            throw new RuntimeException($label);
        }
        $this->checks++;
    }

    /** Thao tác phải bị từ chối với đúng mã HTTP. */
    public function denied(int $status, Closure $action, string $label): void
    {
        try {
            $action();
        } catch (HttpExceptionInterface $e) {
            $this->check($e->getStatusCode() === $status, "$label (nhận {$e->getStatusCode()}, cần $status)");

            return;
        } catch (ModelNotFoundException) {
            $this->check($status === 404, "$label (nhận 404, cần $status)");

            return;
        }
        throw new RuntimeException("$label (không bị từ chối)");
    }

    /** Database phải chặn trùng. Transaction con là bắt buộc: PostgreSQL hủy cả transaction khi gặp lỗi. */
    public function duplicate(Closure $action, string $label): void
    {
        try {
            DB::transaction($action);
        } catch (UniqueConstraintViolationException) {
            $this->check(true, $label);

            return;
        }
        throw new RuntimeException("$label (database không chặn)");
    }

    /** Tài khoản tạm, bị rollback sau khi chạy. */
    public function user(bool $access = true, bool $superAdmin = false): User
    {
        $user = User::create([
            'name' => 'Accounting verifier',
            'email' => 'acc-'.Str::lower(Str::random(16)).'@test.invalid',
            'password' => Str::random(30),
            'is_super_admin' => $superAdmin,
        ]);
        if ($access) {
            $user->givePermissionTo(Permission::firstOrCreate(['name' => 'access Accounting', 'guard_name' => 'web']));
        }

        return $user->fresh();
    }

    /** Gọi HTTP qua kernel; $user = null là chưa đăng nhập. */
    public function request(?User $user, string $uri, string $method = 'GET', array $data = []): Response
    {
        Auth::forgetGuards();
        if ($user) {
            Auth::guard('web')->setUser($user);
        }
        $request = Request::create('http://localhost'.$uri, $method, $data, [], [], ['HTTP_ACCEPT' => 'text/html']);

        return app(Kernel::class)->handle($request);
    }
}