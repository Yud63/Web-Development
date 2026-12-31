<?php

namespace Modules\Accounting\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Modules\Accounting\Enums\AccountingPermission;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Services\LedgerService;
use Modules\Accounting\Services\UnitAccess;
use Modules\Accounting\Support\CurrentUnit;

class LedgerController
{
    public function __construct(private CurrentUnit $current, private UnitAccess $access, private LedgerService $ledger) {}

    public function index(Request $request): View
    {
        $unit = $this->current->get($request->user()) ?? abort(404);
        $this->access->authorize($request->user(), $unit->id, AccountingPermission::View);
        $data = $request->validate([
            'account_id' => ['nullable', 'integer', 'min:1'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $today = now($unit->timezone);
        $from = $data['from'] ?? $today->copy()->startOfMonth()->toDateString();
        $to = $data['to'] ?? $today->copy()->endOfMonth()->toDateString();

        return view('accounting::ledger.index', [
            'accounts' => Account::where('unit_id', $unit->id)->where('is_postable', true)->orderBy('code')->get(),
            'from' => $from, 'to' => $to,
            'ledger' => isset($data['account_id'])
                ? $this->ledger->account($request->user(), $unit->id, (int) $data['account_id'], $from, $to) : null,
        ]);
    }
}
