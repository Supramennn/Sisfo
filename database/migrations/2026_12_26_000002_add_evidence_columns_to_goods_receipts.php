<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('goods_receipts', function (Blueprint $table) {
            $table->string('bukti_path', 255)->nullable();
            $table->string('bukti_nama_asli', 255)->nullable();
            $table->string('bukti_mime', 100)->nullable();
            $table->unsignedInteger('bukti_ukuran')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('goods_receipts', function (Blueprint $table) {
            $table->dropColumn(['bukti_path', 'bukti_nama_asli', 'bukti_mime', 'bukti_ukuran']);
        });
    }
};
