<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ordnance_recipes', function (Blueprint $table) {
            $table->char('composition_hash', 64)->nullable();
        });

        $seen = [];
        DB::table('ordnance_recipes')->orderBy('id')->chunk(200, function ($recipes) use (&$seen) {
            foreach ($recipes as $recipe) {
                $payload = is_array($recipe->payload)
                    ? $recipe->payload
                    : json_decode($recipe->payload, true);

                $payload = is_array($payload) ? $payload : [];
                $mix = $payload['mix'] ?? [];
                if (!is_array($mix)) {
                    $mix = [];
                }

                ksort($mix, SORT_STRING);
                foreach ($mix as $id => $amount) {
                    $mix[$id] = round((float) $amount, 3);
                }

                $canonical = [
                    'casing' => (string) ($payload['casing'] ?? ''),
                    'damp' => (bool) ($payload['damp'] ?? false),
                    'mix' => $mix,
                ];
                $hash = hash('sha256', json_encode($canonical, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                // Старые дубликаты сохраняем, но не даём им заблокировать индекс для новых записей.
                if (isset($seen[$hash])) {
                    $hash = hash('sha256', $hash . ':legacy:' . $recipe->id);
                }
                $seen[$hash] = true;

                DB::table('ordnance_recipes')->where('id', $recipe->id)->update([
                    'composition_hash' => $hash,
                ]);
            }
        });

        Schema::table('ordnance_recipes', function (Blueprint $table) {
            $table->unique('composition_hash', 'ord_recipe_composition_unique');
        });
    }

    public function down(): void
    {
        Schema::table('ordnance_recipes', function (Blueprint $table) {
            $table->dropUnique('ord_recipe_composition_unique');
            $table->dropColumn('composition_hash');
        });
    }
};
