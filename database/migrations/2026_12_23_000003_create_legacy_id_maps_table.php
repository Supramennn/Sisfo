<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legacy_id_maps', function (Blueprint $table) {
            $table->id('id_map');
            $table->string('legacy_table', 50);
            $table->string('legacy_key', 120);
            $table->string('new_table', 50);
            $table->unsignedBigInteger('new_id');
            $table->timestamps();
            $table->unique(['legacy_table', 'legacy_key']);
            $table->index(['new_table', 'new_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('legacy_id_maps');
    }
};
