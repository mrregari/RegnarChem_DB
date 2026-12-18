<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrdnanceRecipe extends Model
{
    protected $fillable = ['user_id', 'title', 'description', 'visibility', 'payload', 'composition_hash'];

    protected $casts = ['payload' => 'array'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function ratings(): HasMany
    {
        return $this->hasMany(OrdnanceRecipeRating::class, 'recipe_id');
    }

    public function favorites(): HasMany
    {
        return $this->hasMany(OrdnanceRecipeFavorite::class, 'recipe_id');
    }
}
