<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('measurements', function (Blueprint $table) {
            $table->id('id_measurement');
            $table->string('kode', 20)->unique();
            $table->string('nama', 80);
            $table->string('simbol', 20);
            $table->string('deskripsi', 255)->nullable();
            $table->boolean('aktif')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('items', function (Blueprint $table) {
            $table->foreignId('id_satuan_beli')->nullable()->after('kategori')
                ->constrained('measurements', 'id_measurement')->nullOnDelete();
            $table->foreignId('id_satuan_pakai')->nullable()->after('id_satuan_beli')
                ->constrained('measurements', 'id_measurement')->nullOnDelete();
        });

        Schema::create('purchase_lists', function (Blueprint $table) {
            $table->id('id_purchase_list');
            $table->string('no_list', 30)->unique();
            $table->date('tgl');
            $table->foreignId('id_supplier')->constrained('suppliers', 'id_supplier')->restrictOnDelete();
            $table->foreignId('id_user')->constrained('users', 'id_user')->restrictOnDelete();
            $table->foreignId('id_po')->nullable()->constrained('purchase_orders', 'id_po')->restrictOnDelete();
            $table->string('catatan', 255)->nullable();
            $table->string('status', 20)->default('DRAFT');
            $table->decimal('total', 18, 2)->default(0);
            $table->date('tgl_posting')->nullable();
            $table->timestamps();
            $table->index(['status', 'tgl']);
        });

        Schema::create('purchase_list_items', function (Blueprint $table) {
            $table->id('id_purchase_list_item');
            $table->foreignId('id_purchase_list')->constrained('purchase_lists', 'id_purchase_list')->restrictOnDelete();
            $table->foreignId('id_item')->constrained('items', 'id_item')->restrictOnDelete();
            $table->decimal('qty', 12, 3);
            $table->decimal('harga', 18, 2);
            $table->decimal('subtotal', 18, 2);
            $table->string('catatan', 255)->nullable();
            $table->timestamps();
            $table->unique(['id_purchase_list', 'id_item']);
        });

        Schema::table('opnames', function (Blueprint $table) {
            $table->string('no_opname', 30)->nullable()->after('id_opname');
            $table->date('tgl_posting')->nullable()->after('id_approver');
            $table->unique('no_opname');
        });
    }

    public function down(): void
    {
        Schema::table('opnames', function (Blueprint $table) {
            $table->dropUnique(['no_opname']);
            $table->dropColumn(['no_opname', 'tgl_posting']);
        });

        Schema::dropIfExists('purchase_list_items');
        Schema::dropIfExists('purchase_lists');

        Schema::table('items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('id_satuan_beli');
            $table->dropConstrainedForeignId('id_satuan_pakai');
        });

        Schema::dropIfExists('measurements');
    }
};
