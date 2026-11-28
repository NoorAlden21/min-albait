<?php

namespace App\Models;

use App\Enums\AppRole;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'role', 'granted_at'])]
class UserRole extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = 'user_id';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function setKeysForSaveQuery($query)
    {
        $role = $this->getOriginal('role') ?? $this->role;
        $roleValue = $role instanceof AppRole ? $role->value : $role;

        return $query->where('user_id', $this->user_id)->where('role', $roleValue);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => AppRole::class,
            'granted_at' => 'datetime',
        ];
    }
}
