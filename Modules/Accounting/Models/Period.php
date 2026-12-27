<?php

namespace Modules\Accounting\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Accounting\Enums\PeriodStatus;
use Modules\Accounting\Models\Concerns\BelongsToUnit;

/** Kỳ kế toán. Tạo qua Services\Periods để được kiểm tra chồng ngày. */
class Period extends Model
{
    use BelongsToUnit;

    protected $table = 'acc_periods';

    protected $fillable = ['unit_id', 'fiscal_year', 'period_no', 'start_date', 'end_date', 'status'];

    protected $attributes = ['status' => 'open', 'version' => 1];

    protected function casts(): array
    {
        return [
            'fiscal_year' => 'integer',
            'period_no' => 'integer',
            'start_date' => 'date:Y-m-d',
            'end_date' => 'date:Y-m-d',
            'status' => PeriodStatus::class,
            'version' => 'integer',
        ];
    }
}
