<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Сначала создаём новый индекс, чтобы не оставлять окно без ограничения уникальности.
        Schema::table('ordnance_recipes', function (Blueprint $table) {
            $table->unique(['user_id', 'composition_hash'], 'ord_recipe_owner_composition_unique');
        });
        Schema::table('ordnance_recipes', function (Blueprint $table) {
            $table->dropUnique('ord_recipe_composition_unique');
        });
    }

    public function down(): void
    {
        // Возврат глобального индекса не должен удалять сохранённые записи других владельцев.
        if (DB::table('ordnance_recipes')->whereNotNull('composition_hash')
            ->select('composition_hash')->groupBy('composition_hash')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new \RuntimeException('Откат невозможен: одинаковые составы уже сохранены разными владельцами. Записи не удалены.');
        }
        Schema::table('ordnance_recipes', function (Blueprint $table) {
            $table->unique('composition_hash', 'ord_recipe_composition_unique');
        });
        Schema::table('ordnance_recipes', function (Blueprint $table) {
            $table->dropUnique('ord_recipe_owner_composition_unique');
        });
    }
};
