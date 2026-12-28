<?php

namespace App\Models;

use App\Enums\AvailabilityMode;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'kitchen_id',
    'category_id',
    'name_ar',
    'description_ar',
    'image_url',
    'price',
    'compare_at_price',
    'currency',
    'serving_note',
    'availability',
    'prep_minutes',
    'preorder_lead_hours',
    'is_active',
])]
class Dish extends Model
{
    use HasPublicId, SoftDeletes;

    public function kitchen(): BelongsTo
    {
        return $this->belongsTo(Kitchen::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(DishCategory::class, 'category_id');
    }

    public function dietaryTags(): BelongsToMany
    {
        return $this->belongsToMany(DietaryTag::class, 'dish_dietary_tags', 'dish_id', 'tag_id');
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * @var array<string, string>
     */
    protected $attributes = [
        'availability' => 'preorder',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'compare_at_price' => 'decimal:2',
            'availability' => AvailabilityMode::class,
            'prep_minutes' => 'integer',
            'preorder_lead_hours' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
