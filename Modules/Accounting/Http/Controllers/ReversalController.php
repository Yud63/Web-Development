<?php

namespace Modules\Accounting\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Accounting\Exceptions\AccountingException;
use Modules\Accounting\Services\ReversalService;

class ReversalController
{
    public function store(Request $request, ReversalService $reversals, string $entry): RedirectResponse
    {
        $data = $request->validate([
            'entry_date' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'max:500'],
            'idempotency_key' => ['required', 'uuid'],
        ]);
        try {
            $reversal = $reversals->create($request->user(), $entry, $data['entry_date'], $data['reason'], $data['idempotency_key']);
        } catch (AccountingException $e) {
            return back()->withInput()->with('accounting_error', ['code' => $e->errorCode, 'message' => $e->getMessage()]);
        }

        return redirect('/modules/accounting/entries/'.$reversal->id)->with('status', 'Đã lập bút toán đảo. Hãy kiểm tra rồi gửi duyệt.');
    }
}
