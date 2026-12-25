<?php

namespace Modules\Accounting\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Đơn vị kế toán. Lấy đơn vị theo người dùng qua UnitAccess, không dùng Unit::find() trực tiếp. */
class Unit extends Model
{
    protected $table = 'acc_units';

    protected $fillable = ['code', 'name', 'base_currency', 'timezone', 'is_active'];

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function members(): HasMany
    {
        return $this->hasMany(UnitMember::class);
    }
}