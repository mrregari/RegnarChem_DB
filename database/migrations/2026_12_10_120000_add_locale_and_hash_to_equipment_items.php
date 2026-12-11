<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('equipment_items', function (Blueprint $table) {
            // name — отображаемое имя (русское в приоритете), name_en — оригинал для поиска.
            $table->string('name_en', 255)->nullable()->after('name');
            $table->string('lang', 8)->nullable()->after('description');
            // Отпечаток содержимого: по нему находятся одинаковые предметы в разных форках.
            $table->char('content_hash', 40)->nullable()->after('source_url');
            $table->index(['prototype_id', 'content_hash'], 'equipment_proto_hash_idx');
        });
    }

    public function down(): void
    {
        Schema::table('equipment_items', function (Blueprint $table) {
            $table->dropIndex('equipment_proto_hash_idx');
            $table->dropColumn(['name_en', 'lang', 'content_hash']);
        });
    }
};
