<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ordnance_recipes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 100);
            $table->text('description')->nullable();
            $table->enum('visibility', ['public', 'private'])->default('public');
            $table->json('payload');
            $table->timestamps();
            $table->index(['visibility', 'created_at'], 'ord_recipe_visibility_created_idx');
            $table->index(['user_id', 'visibility'], 'ord_recipe_owner_visibility_idx');
        });

        Schema::create('ordnance_recipe_ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recipe_id')->constrained('ordnance_recipes')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->timestamps();
            $table->unique(['recipe_id', 'user_id'], 'ord_recipe_rating_once');
            $table->index(['recipe_id', 'rating'], 'ord_recipe_rating_score_idx');
        });

        Schema::create('ordnance_recipe_favorites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recipe_id')->constrained('ordnance_recipes')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['recipe_id', 'user_id'], 'ord_recipe_favorite_once');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ordnance_recipe_favorites');
        Schema::dropIfExists('ordnance_recipe_ratings');
        Schema::dropIfExists('ordnance_recipes');
    }
};
