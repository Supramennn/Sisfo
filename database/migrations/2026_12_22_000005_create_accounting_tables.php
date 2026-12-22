<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('journals', function (Blueprint $table) {
            $table->id('id_jurnal');
            $table->string('no_jurnal', 30)->unique();
            $table->date('tgl');
            $table->foreignId('id_periode')->constrained('periods', 'id_periode')->restrictOnDelete();
            $table->string('ref_tipe', 30);
            $table->unsignedBigInteger('ref_id')->default(0);
            $table->string('keterangan', 255);
            $table->string('sumber', 20)->default('OTOMATIS');
            $table->foreignId('id_user')->constrained('users', 'id_user')->restrictOnDelete();
            $table->timestamps();
            $table->index(['id_periode', 'tgl']);
            $table->index(['ref_tipe', 'ref_id']);
        });

        Schema::create('journal_lines', function (Blueprint $table) {
            $table->id('id_line');
            $table->foreignId('id_jurnal')->constrained('journals', 'id_jurnal')->restrictOnDelete();
            $table->foreignId('id_akun')->constrained('accounts', 'id_akun')->restrictOnDelete();
            $table->decimal('debit', 18, 2)->default(0);
            $table->decimal('kredit', 18, 2)->default(0);
            $table->timestamps();
            $table->index('id_jurnal');
        });

        Schema::create('cashbank_accounts', function (Blueprint $table) {
            $table->id('id_kasbank');
            $table->foreignId('id_akun')->constrained('accounts', 'id_akun')->restrictOnDelete();
            $table->string('nama', 100);
            $table->string('tipe', 10);
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id('id_bayar');
            $table->foreignId('id_gr')->constrained('goods_receipts', 'id_gr')->restrictOnDelete();
            $table->foreignId('id_kasbank')->constrained('cashbank_accounts', 'id_kasbank')->restrictOnDelete();
            $table->foreignId('id_user')->constrained('users', 'id_user')->restrictOnDelete();
            $table->date('tgl');
            $table->decimal('jumlah', 18, 2);
            $table->timestamps();
            $table->index(['id_gr', 'tgl']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::dropIfExists('cashbank_accounts');
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journals');
    }
};
