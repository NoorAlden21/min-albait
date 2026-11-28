<?php

namespace App\Models;

use App\Enums\DocumentKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['kitchen_id', 'kind', 'storage_key', 'purge_after', 'uploaded_at'])]
class KitchenDocument extends Model
{
    public $timestamps = false;

    public function kitchen(): BelongsTo
    {
        return $this->belongsTo(Kitchen::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => DocumentKind::class,
            'purge_after' => 'datetime',
            'uploaded_at' => 'datetime',
        ];
    }
}
