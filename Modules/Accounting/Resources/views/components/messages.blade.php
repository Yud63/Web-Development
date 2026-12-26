{{--
    Layout đã gọi sẵn. Controller báo thành công:  ->with('status', 'Đã lưu bản nháp.')
    Báo lỗi nghiệp vụ:  back()->withInput()->with('accounting_error', ['code' => $e->errorCode, 'message' => $e->getMessage()])
--}}
@if (session('status'))
    <p role="status" class="mb-6 rounded-xl border border-l-4 border-green-300 bg-green-50 p-4 text-sm text-green-900">{{ session('status') }}</p>
@endif
@if ($error = session('accounting_error'))
    <div role="alert" class="mb-6 rounded-xl border border-l-4 border-red-300 bg-red-50 p-4 text-sm text-red-900">
        <p class="font-semibold">{{ $error['message'] }}</p>
        <p class="mt-1">{{ \Modules\Accounting\Support\ErrorHelp::next($error['code']) }}</p>
        <p class="mt-1 text-xs">Mã lỗi: {{ $error['code'] }}</p>
    </div>
@endif
@if (isset($errors) && $errors->any())
    <div role="alert" class="mb-6 rounded-xl border border-l-4 border-red-300 bg-red-50 p-4 text-sm text-red-900">
        <p class="font-semibold">Kiểm tra lại các ô sau:</p>
        <ul class="mt-1 list-disc pl-5">@foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
    </div>
@endif
