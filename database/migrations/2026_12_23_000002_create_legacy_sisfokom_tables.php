<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cermin skema database legacy `sisfo_bams` (SQL Server 2000) agar data dapat diimpor
 * apa adanya sebelum dipetakan ke tabel baru. Tabel legacy tidak berelasi FK ke tabel baru
 * dan sengaja mempertahankan nama kolom lama.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ms_barang', function (Blueprint $table) {
            $table->string('kd_brg', 100)->nullable()->index();
            $table->string('nm_brg1', 100)->nullable();
            $table->string('nm_brg2', 100)->nullable();
            $table->string('tipe_brg', 20)->nullable();
            $table->string('group_brg', 20)->nullable();
            $table->double('stock_min')->nullable();
            $table->double('h_jual')->nullable();
            $table->boolean('stat')->nullable();
        });

        Schema::create('ms_satuan', function (Blueprint $table) {
            $table->string('kd_satuan', 20)->nullable()->index();
            $table->string('nm_satuan', 20)->nullable();
            $table->boolean('stat')->nullable();
        });

        Schema::create('ms_supplier', function (Blueprint $table) {
            $table->string('kd_sup', 50)->nullable()->index();
            $table->string('nm_sup', 50)->nullable();
            $table->string('contact_person', 50)->nullable();
            $table->string('add_sup', 100)->nullable();
            $table->string('telp_sup', 50)->nullable();
            $table->string('fax_sup', 50)->nullable();
            $table->string('email_sup', 50)->nullable();
            $table->string('ket', 100)->nullable();
            $table->boolean('stat')->nullable();
        });

        Schema::create('ms_customer', function (Blueprint $table) {
            $table->string('kd_cus', 20)->nullable()->index();
            $table->string('nm_cus', 50)->nullable();
            $table->string('contact_cus', 50)->nullable();
            $table->string('add_cus', 99)->nullable();
            $table->string('telp_cus', 50)->nullable();
            $table->string('fax_cus', 50)->nullable();
            $table->string('email_cus', 50)->nullable();
            $table->string('kd_sales', 20)->nullable();
            $table->string('ket', 100)->nullable();
            $table->boolean('stat')->nullable();
        });

        Schema::create('ms_gudang', function (Blueprint $table) {
            $table->string('kd_gudang', 20)->nullable()->index();
            $table->string('nm_gudang', 50)->nullable();
            $table->string('alamat_gudang', 50)->nullable();
            $table->text('simbol')->nullable();
            $table->boolean('stat')->nullable();
            $table->string('kd_coa_inventory', 20)->nullable();
            $table->string('kd_coa_sales', 20)->nullable();
            $table->string('kd_coa_cogs', 20)->nullable();
        });

        Schema::create('ms_kas_bank', function (Blueprint $table) {
            $table->string('kd_kas_bank', 20)->nullable()->index();
            $table->string('nm_kas_bank', 50)->nullable();
            $table->smallInteger('tipe_kas_bank')->nullable();
            $table->string('kd_coa', 20)->nullable();
            $table->double('open_balance')->nullable();
            $table->dateTime('open_date')->nullable();
            $table->boolean('stat')->nullable();
        });

        Schema::create('ms_coa', function (Blueprint $table) {
            $table->string('kd_coa', 20)->nullable()->index();
            $table->string('golongan', 50)->nullable();
            $table->string('nm_coa', 100)->nullable();
            $table->double('open_balance')->nullable();
            $table->dateTime('open_date')->nullable();
            $table->boolean('detail')->nullable();
            $table->boolean('stat')->nullable();
        });

        Schema::create('ms_biaya', function (Blueprint $table) {
            $table->string('kd_biaya', 20)->nullable()->index();
            $table->string('nm_biaya', 50)->nullable();
            $table->string('coa_num', 20)->nullable();
            $table->string('ket', 100)->nullable();
            $table->boolean('stat')->nullable();
        });

        Schema::create('ms_hutang', function (Blueprint $table) {
            $table->string('kd_ap', 20)->nullable()->index();
            $table->dateTime('tgl_trx')->nullable();
            $table->string('kd_sup', 50)->nullable()->index();
            $table->string('kd_pembelian', 20)->nullable()->index();
            $table->double('nilai')->nullable();
            $table->double('bayar')->nullable();
            $table->double('diskon')->nullable();
            $table->boolean('stat')->nullable();
            $table->boolean('pos_stat')->nullable();
        });

        Schema::create('ms_piutang', function (Blueprint $table) {
            $table->string('kd_ar', 20)->nullable()->index();
            $table->dateTime('tgl_trx')->nullable();
            $table->string('kd_cus', 50)->nullable();
            $table->string('kd_shift', 20)->nullable();
            $table->string('kd_table', 20)->nullable();
            $table->string('kd_penjualan', 20)->nullable()->index();
            $table->double('nilai')->nullable();
            $table->double('bayar')->nullable();
            $table->double('diskon')->nullable();
            $table->boolean('stat')->nullable();
            $table->boolean('pos_stat')->nullable();
        });

        Schema::create('ms_setting', function (Blueprint $table) {
            $table->integer('nomor')->nullable();
            $table->string('acc_ar', 20)->nullable();
            $table->string('acc_so_foc', 20)->nullable();
            $table->string('acc_so_diskon', 20)->nullable();
            $table->string('acc_so_service_charge', 20)->nullable();
            $table->string('acc_so_ppn', 20)->nullable();
            $table->string('acc_ap', 20)->nullable();
            $table->string('acc_ap_koreksi', 20)->nullable();
            $table->string('acc_ar_diskonrate', 20)->nullable();
            $table->string('acc_ar_otherincome', 20)->nullable();
            $table->string('acc_ar_koreksi', 20)->nullable();
            $table->string('acc_ar_deposit', 20)->nullable();
            $table->string('acc_profit_lost', 20)->nullable();
            $table->string('acc_returnearning', 20)->nullable();
            $table->string('acc_so_tip', 20)->nullable();
            $table->string('inventory1', 50)->nullable();
            $table->string('purchasing1', 50)->nullable();
            $table->string('sales1', 50)->nullable();
            $table->string('finance1', 50)->nullable();
            $table->string('accounting1', 50)->nullable();
        });

        Schema::create('tbl_master_gl', function (Blueprint $table) {
            $table->string('kd_coa', 50)->nullable()->index();
            $table->integer('tahun')->nullable();
            $table->string('nm_coa', 100)->nullable();
            $table->string('golongan', 50)->nullable();
            $table->boolean('detail')->nullable();
            $table->double('open_balance')->nullable();
            for ($bulan = 1; $bulan <= 13; $bulan++) {
                $table->double(sprintf('saldo%02d', $bulan))->nullable();
            }
        });

        Schema::create('temp_master_gl', function (Blueprint $table) {
            $table->integer('nomor')->nullable();
            $table->string('kd_coa', 20)->nullable();
            $table->string('nm_coa', 100)->nullable();
            $table->string('golongan', 50)->nullable();
            $table->boolean('detail')->nullable();
            $table->double('data_bulanan')->nullable();
            $table->double('data_bulanan_prev')->nullable();
            $table->double('data_tahunan')->nullable();
        });

        Schema::create('trx_pembelian_h', function (Blueprint $table) {
            $table->string('kd_pembelian', 20)->nullable()->index();
            $table->dateTime('tgl_trx')->nullable();
            $table->string('kd_sup', 50)->nullable()->index();
            $table->string('no_po', 50)->nullable();
            $table->double('subtotal')->nullable();
            $table->double('diskon_persen')->nullable();
            $table->double('diskon_nilai')->nullable();
            $table->double('total')->nullable();
            $table->double('ppn_persen')->nullable();
            $table->double('ppn_nilai')->nullable();
            $table->double('grand_total')->nullable();
            $table->smallInteger('stat')->nullable();
            $table->boolean('pos_status')->nullable();
        });

        Schema::create('trx_pembelian_det', function (Blueprint $table) {
            $table->string('kd_pembelian', 20)->nullable()->index();
            $table->integer('no_urut')->nullable();
            $table->string('kd_brg', 100)->nullable()->index();
            $table->double('qty_beli')->nullable();
            $table->string('kd_satuan', 20)->nullable();
            $table->string('kd_gudang', 50)->nullable();
            $table->double('harga_beli')->nullable();
            $table->double('total')->nullable();
        });

        Schema::create('trx_penjualan_h', function (Blueprint $table) {
            $table->string('kd_penjualan', 20)->nullable()->index();
            $table->dateTime('tgl_trx')->nullable()->index();
            $table->string('kd_kasir', 50)->nullable();
            $table->string('kd_cus', 50)->nullable();
            $table->string('kd_shift', 20)->nullable();
            $table->string('slsgroup', 50)->nullable();
            $table->string('kd_sales', 50)->nullable();
            $table->string('kd_table', 20)->nullable();
            $table->string('kd_bank', 50)->nullable();
            $table->double('service_charge')->nullable();
            $table->double('ppn')->nullable();
            $table->double('total')->nullable();
            $table->double('grand_total')->nullable();
            $table->double('total_diskon')->nullable();
            $table->double('total_diskon_item')->nullable();
            $table->double('total_foc')->nullable();
            $table->double('tip')->nullable();
            $table->smallInteger('stat')->nullable();
            $table->boolean('pos_status')->nullable();
        });

        Schema::create('trx_penjualan_det', function (Blueprint $table) {
            $table->string('kd_penjualan', 20)->nullable()->index();
            $table->integer('no_urut')->nullable();
            $table->string('kd_brg', 20)->nullable();
            $table->string('nm_brg', 50)->nullable();
            $table->string('kd_gudang', 20)->nullable();
            $table->double('qty_jual')->nullable();
            $table->double('harga_jual')->nullable();
            $table->double('diskon')->nullable();
            $table->double('total')->nullable();
        });

        Schema::create('trx_opname_h', function (Blueprint $table) {
            $table->string('kd_opname', 20)->nullable()->index();
            $table->string('kd_opname_awal', 20)->nullable();
            $table->dateTime('tgl_trx')->nullable();
            $table->dateTime('tgl_trx_awal')->nullable();
            $table->string('ket', 100)->nullable();
            $table->double('total_awal')->nullable();
            $table->double('total_beli')->nullable();
            $table->double('total_opname')->nullable();
            $table->double('total_jual')->nullable();
            $table->boolean('pos_status')->nullable();
        });

        Schema::create('trx_opname_det', function (Blueprint $table) {
            $table->string('kd_opname', 20)->nullable()->index();
            $table->integer('no_urut')->nullable();
            $table->string('kd_brg', 100)->nullable();
            $table->string('kd_satuan', 20)->nullable();
            $table->string('kd_gudang', 50)->nullable();
            $table->double('qty_awal')->nullable();
            $table->double('qty_beli')->nullable();
            $table->double('qty_sisa')->nullable();
            $table->double('qty_jual')->nullable();
        });

        Schema::create('trx_jv_h', function (Blueprint $table) {
            $table->string('kd_jv', 50)->nullable()->index();
            $table->dateTime('tgl_trx')->nullable()->index();
            $table->string('kd_doc', 50)->nullable();
            $table->string('ket', 99)->nullable();
            $table->double('total')->nullable();
            $table->double('debet')->nullable();
            $table->double('kredit')->nullable();
            $table->boolean('pos_status')->nullable();
        });

        Schema::create('trx_jv_det', function (Blueprint $table) {
            $table->string('kd_jv', 50)->nullable()->index();
            $table->integer('nomor')->nullable();
            $table->string('kd_coa', 20)->nullable();
            $table->string('nm_coa', 100)->nullable();
            $table->double('debet')->nullable();
            $table->double('kredit')->nullable();
        });

        Schema::create('trx_biaya', function (Blueprint $table) {
            $table->string('kd_biaya', 20)->nullable()->index();
            $table->dateTime('tgl_trx')->nullable();
            $table->string('kd_sup', 50)->nullable();
            $table->string('kd_pembelian', 20)->nullable()->index();
            $table->double('nilai')->nullable();
            $table->double('bayar')->nullable();
            $table->double('diskon')->nullable();
            $table->boolean('stat')->nullable();
            $table->boolean('pos_stat')->nullable();
        });

        Schema::create('trx_deposit', function (Blueprint $table) {
            $table->string('kd_deposit', 20)->nullable()->index();
            $table->string('kd_pelunasan_piutang', 20)->nullable();
            $table->integer('no_urut')->nullable();
            $table->string('kd_cus', 50)->nullable();
            $table->double('deposit_in')->nullable();
            $table->string('kd_penjualan', 50)->nullable();
            $table->string('remark', 100)->nullable();
        });

        Schema::create('trx_pelunasan_hutang_h', function (Blueprint $table) {
            $table->string('kd_pelunasan_hutang', 20)->nullable()->index();
            $table->dateTime('tgl_pelunasan')->nullable();
            $table->smallInteger('kas_bank')->nullable();
            $table->string('kd_kas_bank', 20)->nullable();
            $table->smallInteger('media_bank')->nullable();
            $table->string('media_no', 50)->nullable();
            $table->double('total_hutang')->nullable();
            $table->double('total_bayar')->nullable();
            $table->double('total_diskon')->nullable();
            $table->double('total_sisa')->nullable();
            $table->boolean('pos_status')->nullable();
        });

        Schema::create('trx_pelunasan_hutang_det', function (Blueprint $table) {
            $table->string('kd_pelunasan_hutang', 20)->nullable()->index();
            $table->string('kd_pembelian', 20)->nullable();
            $table->string('kd_sup', 50)->nullable();
            $table->double('amount')->nullable();
            $table->double('bayar')->nullable();
            $table->double('diskon')->nullable();
            $table->double('sisa')->nullable();
        });

        Schema::create('trx_pelunasan_piutang_h', function (Blueprint $table) {
            $table->string('kd_pelunasan_piutang', 20)->nullable()->index();
            $table->dateTime('tgl_pelunasan')->nullable();
            $table->smallInteger('kas_bank')->nullable();
            $table->string('kd_kas_bank', 20)->nullable();
            $table->smallInteger('media_bank')->nullable();
            $table->string('media_no', 50)->nullable();
            $table->double('total_piutang')->nullable();
            $table->double('total_bayar')->nullable();
            $table->double('total_diskon')->nullable();
            $table->double('total_deposit')->nullable();
            $table->double('disc_rate')->nullable();
            $table->double('other_income')->nullable();
            $table->double('total_after_disc_rate')->nullable();
            $table->boolean('pos_status')->nullable();
        });

        Schema::create('trx_pelunasan_piutang_det', function (Blueprint $table) {
            $table->string('kd_pelunasan_piutang', 20)->nullable()->index();
            $table->integer('no_urut')->nullable();
            $table->string('kd_penjualan', 20)->nullable();
            $table->string('kd_cus', 50)->nullable();
            $table->double('amount')->nullable();
            $table->double('bayar')->nullable();
            $table->double('diskon')->nullable();
            $table->double('deposit')->nullable();
        });
    }

    public function down(): void
    {
        foreach ([
            'trx_pelunasan_piutang_det',
            'trx_pelunasan_piutang_h',
            'trx_pelunasan_hutang_det',
            'trx_pelunasan_hutang_h',
            'trx_deposit',
            'trx_biaya',
            'trx_jv_det',
            'trx_jv_h',
            'trx_opname_det',
            'trx_opname_h',
            'trx_penjualan_det',
            'trx_penjualan_h',
            'trx_pembelian_det',
            'trx_pembelian_h',
            'temp_master_gl',
            'tbl_master_gl',
            'ms_setting',
            'ms_piutang',
            'ms_hutang',
            'ms_biaya',
            'ms_coa',
            'ms_kas_bank',
            'ms_gudang',
            'ms_customer',
            'ms_supplier',
            'ms_satuan',
            'ms_barang',
        ] as $tabel) {
            Schema::dropIfExists($tabel);
        }
    }
};
