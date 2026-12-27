<?php

namespace Modules\Accounting\Models;

use Illuminate\Database\Eloquent\Model;

class Currency extends Model
{
    protected $table = 'acc_currencies';

    protected $primaryKey = 'code';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = ['code', 'name', 'precision'];

    protected function casts(): array
    {
        return ['precision' => 'integer'];
    }
}
