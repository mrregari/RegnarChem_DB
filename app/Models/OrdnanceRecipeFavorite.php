<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrdnanceRecipeFavorite extends Model
{
    protected $fillable = ['recipe_id', 'user_id'];

    public function recipe(): BelongsTo
    {
        return $this->belongsTo(OrdnanceRecipe::class, 'recipe_id');
    }
}
