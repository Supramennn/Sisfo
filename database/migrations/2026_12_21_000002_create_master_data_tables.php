<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('items', function (Blueprint $table) {
            $table->id('id_item');
            $table->string('kode', 30)->unique();
            $table->string('nama', 120);
            $table->string('kategori', 30);
            $table->string('satuan_beli', 20);
            $table->string('satuan_pakai', 20);
            $table->decimal('konversi', 12, 3);
            $table->unsignedSmallInteger('shelf_life_hari');
            $table->decimal('stok_min', 12, 3)->default(0);
            $table->decimal('harga_beli_terakhir', 18, 2)->default(0);
            $table->boolean('aktif')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['kategori', 'aktif']);
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id('id_supplier');
            $table->string('nama', 120);
            $table->string('kontak', 120)->nullable();
            $table->text('alamat')->nullable();
            $table->unsignedSmallInteger('termin_hari')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('warehouses', function (Blueprint $table) {
            $table->id('id_warehouse');
            $table->string('nama', 100);
            $table->string('tipe', 20);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('accounts', function (Blueprint $table) {
            $table->id('id_akun');
            $table->string('kode', 20)->unique();
            $table->string('nama', 120);
            $table->string('tipe', 20);
            $table->string('saldo_normal', 10);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('periods', function (Blueprint $table) {
            $table->id('id_periode');
            $table->unsignedTinyInteger('bulan');
            $table->unsignedSmallInteger('tahun');
            $table->string('status', 10)->default('BUKA');
            $table->timestamps();
            $table->unique(['bulan', 'tahun']);
        });

        Schema::create('journal_mappings', function (Blueprint $table) {
            $table->id('id_map');
            $table->string('event', 80);
            $table->foreignId('id_akun_debit')->constrained('accounts', 'id_akun')->restrictOnDelete();
            $table->foreignId('id_akun_kredit')->constrained('accounts', 'id_akun')->restrictOnDelete();
            $table->timestamps();
            $table->index('event');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_mappings');
        Schema::dropIfExists('periods');
        Schema::dropIfExists('accounts');
        Schema::dropIfExists('warehouses');
        Schema::dropIfExists('suppliers');
        Schema::dropIfExists('items');
    }
};
