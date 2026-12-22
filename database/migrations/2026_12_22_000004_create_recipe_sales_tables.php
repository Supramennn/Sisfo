<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menus', function (Blueprint $table) {
            $table->id('id_menu');
            $table->string('nama', 120);
            $table->string('jenis', 20);
            $table->decimal('harga_jual', 18, 2);
            $table->boolean('aktif')->default(true);
            $table->timestamps();
            $table->index(['jenis', 'aktif']);
        });

        Schema::create('recipes', function (Blueprint $table) {
            $table->id('id_recipe');
            $table->foreignId('id_menu')->constrained('menus', 'id_menu')->restrictOnDelete();
            $table->foreignId('id_item')->constrained('items', 'id_item')->restrictOnDelete();
            $table->decimal('qty_bersih', 12, 3);
            $table->decimal('yield_persen', 5, 2)->default(100);
            $table->timestamps();
            $table->unique(['id_menu', 'id_item']);
        });

        Schema::create('sales', function (Blueprint $table) {
            $table->id('id_sale');
            $table->string('no_sale', 30)->unique();
            $table->date('tgl');
            $table->foreignId('id_user')->constrained('users', 'id_user')->restrictOnDelete();
            $table->decimal('subtotal', 18, 2);
            $table->decimal('pb1', 18, 2);
            $table->decimal('total', 18, 2);
            $table->string('metode_bayar', 30);
            $table->string('status', 20)->default('SELESAI');
            $table->timestamps();
            $table->index(['status', 'tgl']);
        });

        Schema::create('sale_items', function (Blueprint $table) {
            $table->id('id_sale_item');
            $table->foreignId('id_sale')->constrained('sales', 'id_sale')->restrictOnDelete();
            $table->foreignId('id_menu')->constrained('menus', 'id_menu')->restrictOnDelete();
            $table->decimal('qty', 12, 3);
            $table->decimal('harga', 18, 2);
            $table->decimal('hpp', 18, 2)->default(0);
            $table->timestamps();
            $table->index('id_sale');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_items');
        Schema::dropIfExists('sales');
        Schema::dropIfExists('recipes');
        Schema::dropIfExists('menus');
    }
};
