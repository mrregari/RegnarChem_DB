<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ordnance_reagent_popularity', function (Blueprint $table) {
            $table->id();
            $table->string('upstream_id', 128)->unique();
            $table->unsignedBigInteger('clicks')->default(0);
            $table->unsignedBigInteger('selections')->default(0);
            $table->integer('admin_priority')->default(0);
            $table->timestamps();
            $table->index(
                ['admin_priority', 'selections', 'clicks'],
                'ord_reagent_rank_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ordnance_reagent_popularity');
    }
};
