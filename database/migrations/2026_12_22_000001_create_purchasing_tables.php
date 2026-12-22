<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id('id_po');
            $table->string('no_po', 30)->unique();
            $table->foreignId('id_supplier')->constrained('suppliers', 'id_supplier')->restrictOnDelete();
            $table->foreignId('id_user')->constrained('users', 'id_user')->restrictOnDelete();
            $table->date('tgl_po');
            $table->date('tgl_dibutuhkan');
            $table->string('status', 20)->default('DRAFT');
            $table->decimal('total', 18, 2)->default(0);
            $table->timestamps();
            $table->index(['status', 'tgl_po']);
        });

        Schema::create('po_items', function (Blueprint $table) {
            $table->id('id_po_item');
            $table->foreignId('id_po')->constrained('purchase_orders', 'id_po')->restrictOnDelete();
            $table->foreignId('id_item')->constrained('items', 'id_item')->restrictOnDelete();
            $table->decimal('qty', 12, 3);
            $table->decimal('harga', 18, 2);
            $table->decimal('subtotal', 18, 2);
            $table->timestamps();
            $table->unique(['id_po', 'id_item']);
        });

        Schema::create('goods_receipts', function (Blueprint $table) {
            $table->id('id_gr');
            $table->string('no_gr', 30)->unique();
            $table->foreignId('id_po')->constrained('purchase_orders', 'id_po')->restrictOnDelete();
            $table->foreignId('id_warehouse')->constrained('warehouses', 'id_warehouse')->restrictOnDelete();
            $table->foreignId('id_user')->constrained('users', 'id_user')->restrictOnDelete();
            $table->date('tgl_terima');
            $table->string('no_faktur_supplier', 80);
            $table->decimal('suhu_terima', 5, 2);
            $table->string('status_bayar', 20)->default('BELUM_LUNAS');
            $table->timestamps();
            $table->index(['id_po', 'tgl_terima']);
        });

        Schema::create('gr_items', function (Blueprint $table) {
            $table->id('id_gr_item');
            $table->foreignId('id_gr')->constrained('goods_receipts', 'id_gr')->restrictOnDelete();
            $table->foreignId('id_item')->constrained('items', 'id_item')->restrictOnDelete();
            $table->decimal('qty_diterima', 12, 3)->default(0);
            $table->decimal('qty_ditolak', 12, 3)->default(0);
            $table->decimal('harga_satuan', 18, 2);
            $table->string('alasan_tolak', 255)->nullable();
            $table->timestamps();
            $table->unique(['id_gr', 'id_item']);
        });

        Schema::create('batches', function (Blueprint $table) {
            $table->id('id_batch');
            $table->foreignId('id_item')->constrained('items', 'id_item')->restrictOnDelete();
            $table->foreignId('id_gr_item')->constrained('gr_items', 'id_gr_item')->restrictOnDelete();
            $table->string('no_batch', 80);
            $table->date('tgl_terima');
            $table->date('tgl_kedaluwarsa');
            $table->decimal('qty_awal', 12, 3);
            $table->decimal('harga_satuan', 18, 2);
            $table->timestamps();
            $table->index(['id_item', 'tgl_kedaluwarsa']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('batches');
        Schema::dropIfExists('gr_items');
        Schema::dropIfExists('goods_receipts');
        Schema::dropIfExists('po_items');
        Schema::dropIfExists('purchase_orders');
    }
};
