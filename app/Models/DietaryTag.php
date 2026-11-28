<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['code', 'name_ar'])]
class DietaryTag extends Model
{
    public function dishes(): BelongsToMany
    {
        return $this->belongsToMany(Dish::class, 'dish_dietary_tags', 'tag_id', 'dish_id');
    }
}
