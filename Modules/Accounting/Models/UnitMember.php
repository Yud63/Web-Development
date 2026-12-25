<?php

namespace Modules\Accounting\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Accounting\Enums\UnitRole;

class UnitMember extends Model
{
    protected $table = 'acc_unit_members';

    protected $fillable = ['unit_id', 'user_id', 'role'];

    protected function casts(): array
    {
        return ['role' => UnitRole::class];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}