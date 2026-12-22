<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id('id_log');
            $table->foreignId('id_user')->nullable()->constrained('users', 'id_user')->restrictOnDelete();
            $table->string('tabel', 60);
            $table->unsignedBigInteger('id_record');
            $table->string('aksi', 20);
            $table->json('nilai_lama')->nullable();
            $table->json('nilai_baru')->nullable();
            $table->timestamp('waktu');
            $table->timestamps();
            $table->index(['tabel', 'id_record']);
            $table->index('waktu');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
