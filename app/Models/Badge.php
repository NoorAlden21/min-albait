<?php

namespace App\Models;

use App\Enums\BadgeScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['code', 'name_ar', 'applies_to', 'is_auto'])]
class Badge extends Model
{
    public function assignments(): HasMany
    {
        return $this->hasMany(BadgeAssignment::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'applies_to' => BadgeScope::class,
            'is_auto' => 'boolean',
        ];
    }
}
