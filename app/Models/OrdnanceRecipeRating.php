<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrdnanceRecipeRating extends Model
{
    protected $fillable = ['recipe_id', 'user_id', 'rating'];

    public function recipe(): BelongsTo
    {
        return $this->belongsTo(OrdnanceRecipe::class, 'recipe_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
