<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_returns', function (Blueprint $table) {
            $table->id('id_sale_return');
            $table->string('no_retur', 30)->unique();
            $table->date('tgl');
            $table->foreignId('id_sale')->constrained('sales', 'id_sale')->restrictOnDelete();
            $table->foreignId('id_user')->constrained('users', 'id_user')->restrictOnDelete();
            $table->string('jenis', 20);
            $table->string('alasan', 255);
            $table->decimal('subtotal', 18, 2);
            $table->decimal('pb1', 18, 2);
            $table->decimal('total', 18, 2);
            $table->decimal('hpp', 18, 2)->default(0);
            $table->timestamps();
            $table->index(['id_sale', 'tgl']);
            $table->index('tgl');
        });

        Schema::create('sale_return_items', function (Blueprint $table) {
            $table->id('id_sale_return_item');
            $table->foreignId('id_sale_return')->constrained('sale_returns', 'id_sale_return')->restrictOnDelete();
            $table->foreignId('id_sale_item')->constrained('sale_items', 'id_sale_item')->restrictOnDelete();
            $table->decimal('qty', 12, 3);
            $table->decimal('harga', 18, 2);
            $table->decimal('hpp', 18, 2)->default(0);
            $table->timestamps();
            $table->index('id_sale_return');
            $table->index('id_sale_item');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_return_items');
        Schema::dropIfExists('sale_returns');
    }
};
