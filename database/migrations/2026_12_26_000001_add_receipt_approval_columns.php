<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('goods_receipts', function (Blueprint $table) {
            $table->string('status', 20)->default('SELESAI')->after('status_bayar');
            $table->foreignId('id_approver')->nullable()->after('id_user')
                ->constrained('users', 'id_user')->restrictOnDelete();
            $table->date('tgl_approval')->nullable()->after('status');
            $table->string('alasan_tolak', 255)->nullable()->after('tgl_approval');
            $table->index(['status', 'tgl_terima']);
        });

        Schema::table('gr_items', function (Blueprint $table) {
            $table->string('no_batch', 80)->nullable()->after('harga_satuan');
            $table->date('tgl_kedaluwarsa')->nullable()->after('no_batch');
        });
    }

    public function down(): void
    {
        Schema::table('gr_items', function (Blueprint $table) {
            $table->dropColumn(['no_batch', 'tgl_kedaluwarsa']);
        });

        Schema::table('goods_receipts', function (Blueprint $table) {
            $table->dropIndex(['status', 'tgl_terima']);
            $table->dropConstrainedForeignId('id_approver');
            $table->dropColumn(['status', 'tgl_approval', 'alasan_tolak']);
        });
    }
};
