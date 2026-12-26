<?php

namespace Modules\Accounting\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Accounting\Support\CurrentUnit;
use Modules\Accounting\Support\Navigation;

class OverviewController
{
    public function __construct(private CurrentUnit $current, private Navigation $navigation) {}

    public function show(Request $request): View
    {
        $unit = $this->current->get($request->user());

        return view('accounting::overview', [
            'unit' => $unit,
            'items' => $this->navigation->for($request->user(), $unit),
        ]);
    }

    /** Về trang tổng quan, vì trang đang mở có thể là hồ sơ của đơn vị cũ. */
    public function selectUnit(Request $request): RedirectResponse
    {
        $data = $request->validate(['unit_id' => ['required', 'integer', 'min:1']]);
        $unit = $this->current->select($request->user(), (int) $data['unit_id']);

        return redirect()->route('modules.accounting.overview')->with('status', "Đã chuyển sang {$unit->name}.");
    }
}
