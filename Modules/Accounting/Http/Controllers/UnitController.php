<?php

namespace Modules\Accounting\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Modules\Accounting\Enums\AccountingPermission;
use Modules\Accounting\Services\UnitAccess;

class UnitController
{
    public function __construct(private UnitAccess $access) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $units = $this->access->unitsFor($user)
            ->load(['members' => fn ($query) => $query->where('user_id', $user->getKey())]);

        return view('accounting::units.index', ['units' => $units]);
    }

    public function show(Request $request, int $unit): View
    {
        return view('accounting::units.show', [
            'unit' => $this->access->authorize($request->user(), $unit, AccountingPermission::View),
        ]);
    }
}