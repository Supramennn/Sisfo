<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transfers', function (Blueprint $table) {
            $table->id('id_transfer');
            $table->string('no_transfer', 30)->unique();
            $table->foreignId('wh_asal')->constrained('warehouses', 'id_warehouse')->restrictOnDelete();
            $table->foreignId('wh_tujuan')->constrained('warehouses', 'id_warehouse')->restrictOnDelete();
            $table->foreignId('id_user')->constrained('users', 'id_user')->restrictOnDelete();
            $table->date('tgl');
            $table->string('status', 20)->default('DRAFT');
            $table->timestamps();
            $table->index(['status', 'tgl']);
        });

        Schema::create('transfer_items', function (Blueprint $table) {
            $table->id('id_trf_item');
            $table->foreignId('id_transfer')->constrained('transfers', 'id_transfer')->restrictOnDelete();
            $table->foreignId('id_batch')->constrained('batches', 'id_batch')->restrictOnDelete();
            $table->decimal('qty_kirim', 12, 3);
            $table->decimal('qty_terima', 12, 3)->default(0);
            // Alasan wajib saat qty terima lebih kecil dari qty kirim (FR-07).
            $table->string('alasan_selisih', 255)->nullable();
            $table->timestamps();
            $table->unique(['id_transfer', 'id_batch']);
        });

        Schema::create('wastes', function (Blueprint $table) {
            $table->id('id_waste');
            $table->date('tgl');
            $table->foreignId('id_warehouse')->constrained('warehouses', 'id_warehouse')->restrictOnDelete();
            $table->foreignId('id_user')->constrained('users', 'id_user')->restrictOnDelete();
            $table->string('catatan', 255)->nullable();
            $table->timestamps();
            $table->index(['id_warehouse', 'tgl']);
        });

        Schema::create('waste_items', function (Blueprint $table) {
            $table->id('id_waste_item');
            $table->foreignId('id_waste')->constrained('wastes', 'id_waste')->restrictOnDelete();
            $table->foreignId('id_batch')->constrained('batches', 'id_batch')->restrictOnDelete();
            $table->string('jenis', 20);
            $table->decimal('qty', 12, 3);
            $table->decimal('nilai', 18, 2);
            $table->timestamps();
            $table->index('id_waste');
        });

        Schema::create('opnames', function (Blueprint $table) {
            $table->id('id_opname');
            $table->date('tgl');
            $table->foreignId('id_warehouse')->constrained('warehouses', 'id_warehouse')->restrictOnDelete();
            $table->string('status', 30)->default('DRAFT');
            $table->foreignId('id_user')->constrained('users', 'id_user')->restrictOnDelete();
            $table->foreignId('id_approver')->nullable()->constrained('users', 'id_user')->restrictOnDelete();
            $table->timestamps();
            $table->index(['status', 'tgl']);
        });

        Schema::create('opname_items', function (Blueprint $table) {
            $table->id('id_opname_item');
            $table->foreignId('id_opname')->constrained('opnames', 'id_opname')->restrictOnDelete();
            $table->foreignId('id_item')->constrained('items', 'id_item')->restrictOnDelete();
            $table->decimal('qty_sistem', 12, 3);
            $table->decimal('qty_fisik', 12, 3);
            $table->decimal('selisih', 12, 3);
            $table->decimal('nilai_selisih', 18, 2);
            $table->timestamps();
            $table->unique(['id_opname', 'id_item']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('opname_items');
        Schema::dropIfExists('opnames');
        Schema::dropIfExists('waste_items');
        Schema::dropIfExists('wastes');
        Schema::dropIfExists('transfer_items');
        Schema::dropIfExists('transfers');
    }
};
