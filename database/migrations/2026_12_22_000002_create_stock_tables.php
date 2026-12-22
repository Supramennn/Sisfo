<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_balances', function (Blueprint $table) {
            $table->foreignId('id_warehouse')->constrained('warehouses', 'id_warehouse')->restrictOnDelete();
            $table->foreignId('id_batch')->constrained('batches', 'id_batch')->restrictOnDelete();
            $table->decimal('qty', 12, 3)->default(0);
            $table->timestamps();
            $table->primary(['id_warehouse', 'id_batch']);
            $table->index('id_batch');
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id('id_mutasi');
            $table->date('tgl');
            $table->foreignId('id_item')->constrained('items', 'id_item')->restrictOnDelete();
            $table->foreignId('id_batch')->constrained('batches', 'id_batch')->restrictOnDelete();
            $table->foreignId('id_warehouse')->constrained('warehouses', 'id_warehouse')->restrictOnDelete();
            $table->string('tipe_mutasi', 20);
            $table->decimal('qty', 12, 3);
            $table->decimal('nilai', 18, 2);
            $table->string('ref_tipe', 30);
            $table->unsignedBigInteger('ref_id');
            $table->timestamps();
            $table->index(['id_item', 'tgl']);
            $table->index(['ref_tipe', 'ref_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('stock_balances');
    }
};
