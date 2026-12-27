<?php

namespace Modules\Accounting\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Accounting\Enums\AccountType;
use Modules\Accounting\Enums\NormalSide;
use Modules\Accounting\Models\Concerns\BelongsToUnit;

class Account extends Model
{
    use BelongsToUnit;

    protected $table = 'acc_accounts';

    protected $fillable = ['unit_id', 'code', 'name', 'type', 'normal_side', 'parent_id', 'is_postable', 'is_active'];

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return [
            'type' => AccountType::class,
            'normal_side' => NormalSide::class,
            'is_postable' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }
}
