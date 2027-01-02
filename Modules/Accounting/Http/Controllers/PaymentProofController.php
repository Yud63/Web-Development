<?php

namespace Modules\Accounting\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Accounting\Exceptions\AccountingException;
use Modules\Accounting\Services\PaymentProofService;

class PaymentProofController
{
    public function store(Request $request, PaymentProofService $proofs, string $payment): RedirectResponse
    {
        $data = $request->validate([
            'version' => ['required', 'integer', 'min:1'],
            'bank_reference' => ['required', 'string', 'max:100'],
            'paid_date' => ['required', 'date_format:Y-m-d'],
        ]);
        try {
            $proofs->confirm($request->user(), $payment, (int) $data['version'], $data['bank_reference'], $data['paid_date']);
        } catch (AccountingException $e) {
            return back()->withInput()->with('accounting_error', ['code' => $e->errorCode, 'message' => $e->getMessage()]);
        }

        return redirect('/modules/accounting/payments/'.$payment)->with('status', 'Đã ghi sổ khoản chi. Đang chờ Invoicing phân bổ.');
    }
}
