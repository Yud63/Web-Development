<?php

namespace Modules\Accounting\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Modules\Accounting\Services\Audit;
use Modules\Accounting\Support\CurrentUnit;

class AuditController
{
    public function __construct(private CurrentUnit $current, private Audit $audit) {}

    /** Audit::forUnit() tự kiểm tra quyền xem nhật ký. */
    public function index(Request $request): View
    {
        $unit = $this->current->get($request->user()) ?? abort(404);

        return view('accounting::audits.index', [
            'logs' => $this->audit->forUnit($request->user(), $unit->id)->with('actor')->simplePaginate(50),
            'timezone' => $unit->timezone,
        ]);
    }
}
