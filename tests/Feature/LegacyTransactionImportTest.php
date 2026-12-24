<?php

use App\Enums\Peran;
use App\Models\Account;
use App\Models\Batch;
use App\Models\GoodsReceipt;
use App\Models\Item;
use App\Models\LegacyIdMap;
use App\Models\Period;
use App\Models\PoItem;
use App\Models\PurchaseOrder;
use App\Models\Sale;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Services\LegacyTransactionImportService;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->pengguna = buatPengguna(Peran::MANAJER_AKUNTANSI);
    config(['legacy.import_user_id' => $this->pengguna->id_user]);

    $this->akunKas = Account::where('kode', '1-1100')->sole();
    $this->akunHutang = Account::where('kode', '2-1100')->sole();
    legacyTrxPetakan('ms_coa', 'COA-KAS', 'accounts', $this->akunKas->id_akun);
    legacyTrxPetakan('ms_coa', 'COA-HUTANG', 'accounts', $this->akunHutang->id_akun);
});

function legacyTrxPetakan(string $tabelLegacy, string $kunci, string $tabelBaru, int $idBaru): void
{
    LegacyIdMap::query()->create([
        'legacy_table' => $tabelLegacy,
        'legacy_key' => $kunci,
        'new_table' => $tabelBaru,
        'new_id' => $idBaru,
    ]);
}

function legacyTrxJurnal(
    string $kdJv,
    string $tgl,
    array $baris,
    float|int|string $total = 0,
    string $ket = 'Jurnal legacy',
): void {
    DB::table('trx_jv_h')->insert([
        'kd_jv' => $kdJv,
        'tgl_trx' => $tgl.' 00:00:00',
        'kd_doc' => 'DOC-'.$kdJv,
        'ket' => $ket,
        'total' => $total,
    ]);

    foreach ($baris as $nomor => $line) {
        DB::table('trx_jv_det')->insert([
            'kd_jv' => $kdJv,
            'nomor' => $nomor + 1,
            'kd_coa' => $line[0],
            'debet' => $line[1] ?? null,
            'kredit' => $line[2] ?? null,
        ]);
    }
}

it('membuat periode impor dan menutup periode historis', function () {
    $this->artisan('legacy:import-transaksi')
        ->expectsOutputToContain('Impor transaksi legacy selesai')
        ->assertSuccessful();

    expect(Period::count())->toBe(132);
    expect(Period::where('tahun', 2016)->where('bulan', 1)->sole()->status->value)->toBe('TUTUP');
    expect(Period::where('tahun', 2026)->where('bulan', 11)->sole()->status->value)->toBe('TUTUP');
    expect(Period::where('tahun', 2026)->where('bulan', 12)->sole()->status->value)->toBe('BUKA');
    expect(Period::where('status', 'BUKA')->count())->toBe(1);
});

it('mengimpor jurnal seimbang, menormalisasi baris negatif, dan menyesuaikan pembulatan', function () {
    legacyTrxJurnal('JVA/2026/12/00001', '2026-12-05', [
        ['COA-KAS', 150000, 0],
        ['COA-HUTANG', 0, 150000],
    ], 150000, 'Penerimaan kas');

    // Baris kredit negatif dipindah menjadi debit positif agar jurnal tetap seimbang.
    legacyTrxJurnal('JVA/2026/12/00002', '2026-12-06', [
        ['COA-KAS', 50000, 0],
        ['COA-HUTANG', 0, 100000],
        ['COA-HUTANG', 0, -50000],
    ], 100000);

    // Selisih 0,01 masih dalam toleransi pembulatan legacy.
    legacyTrxJurnal('JVA/2026/12/00003', '2026-12-07', [
        ['COA-KAS', 100, 0],
        ['COA-HUTANG', 0, 99.99],
    ], 100);

    // Jurnal total nol berisi baris nonzero harus dilewati seluruhnya.
    legacyTrxJurnal('JVA/2026/12/00004', '2026-12-08', [
        ['COA-KAS', 50, 0],
        ['COA-HUTANG', 0, 50],
    ], 0);

    // Prefix JV (bukan JVA) berasal dari input manual.
    legacyTrxJurnal('JV/2026/12/00001', '2026-12-09', [
        ['COA-KAS', 75000, 0],
        ['COA-HUTANG', 0, 75000],
    ], 75000, 'Jurnal manual');

    // Total header negatif tidak menolak jurnal bila baris setelah normalisasi seimbang.
    legacyTrxJurnal('JVA/2026/12/00005', '2026-12-10', [
        ['COA-KAS', -200000, 0],
        ['COA-HUTANG', 0, -200000],
    ], -200000, 'Pembalikan biaya');

    $hasil = app(LegacyTransactionImportService::class)->imporSemua();

    expect($hasil['jurnal']['baru'])->toBe(5);
    expect($hasil['jurnal']['total_nol'])->toBe(1);
    expect($hasil['jurnal']['gagal'])->toBe(0);
    expect($hasil['jurnal']['total_negatif'])->toBe(1);
    expect($hasil['jurnal']['baris_negatif'])->toBe(3);
    expect($hasil['jurnal']['disesuaikan_pembulatan'])->toBe(1);
    expect($hasil['anomali'])->toHaveKeys([
        'jurnal_total_nol',
        'jurnal_total_nol_berisi_baris',
        'jurnal_baris_negatif',
        'jurnal_pembulatan',
        'jurnal_total_negatif',
    ]);

    expect(DB::table('journals')->count())->toBe(5);
    expect(DB::table('journal_lines')->count())->toBe(11);

    $pertama = DB::table('journals')->where('no_jurnal', 'JVA/2026/12/00001')->sole();
    expect($pertama->tgl)->toBe('2026-12-05');
    expect($pertama->ref_tipe)->toBe('MIGRASI_LEGACY');
    expect($pertama->keterangan)->toBe('Penerimaan kas');
    expect($pertama->sumber)->toBe('OTOMATIS');
    expect((int) $pertama->id_user)->toBe($this->pengguna->id_user);
    expect((int) $pertama->id_periode)
        ->toBe(Period::where('tahun', 2026)->where('bulan', 12)->value('id_periode'));

    $normal = DB::table('journal_lines')->where('id_jurnal', $pertama->id_jurnal)->orderBy('id_line')->get();
    expect($normal)->toHaveCount(2);
    expect(bccomp((string) $normal[0]->debit, '150000', 2))->toBe(0);
    expect(bccomp((string) $normal[1]->kredit, '150000', 2))->toBe(0);

    $negatif = DB::table('journals')->where('no_jurnal', 'JVA/2026/12/00002')->sole();
    $barisNegatif = DB::table('journal_lines')->where('id_jurnal', $negatif->id_jurnal)->orderBy('id_line')->get();
    expect($barisNegatif)->toHaveCount(3);
    expect((string) $barisNegatif[2]->debit)->toBe('50000');
    expect((string) $barisNegatif[2]->kredit)->toBe('0');
    expect(bcadd((string) $barisNegatif[0]->debit, (string) $barisNegatif[2]->debit, 2))->toBe('100000.00');

    $pembulatan = DB::table('journals')->where('no_jurnal', 'JVA/2026/12/00003')->sole();
    $barisPembulatan = DB::table('journal_lines')->where('id_jurnal', $pembulatan->id_jurnal)->orderBy('id_line')->get();
    expect(bccomp((string) $barisPembulatan[1]->kredit, '100', 2))->toBe(0);

    $manual = DB::table('journals')->where('no_jurnal', 'JV/2026/12/00001')->sole();
    expect($manual->sumber)->toBe('MANUAL');

    $totalNegatif = DB::table('journals')->where('no_jurnal', 'JVA/2026/12/00005')->sole();
    $barisTotalNegatif = DB::table('journal_lines')->where('id_jurnal', $totalNegatif->id_jurnal)->orderBy('id_line')->get();
    expect($barisTotalNegatif)->toHaveCount(2);
    expect(bccomp((string) $barisTotalNegatif[0]->debit, '0', 2))->toBe(0);
    expect(bccomp((string) $barisTotalNegatif[0]->kredit, '200000', 2))->toBe(0);
    expect(bccomp((string) $barisTotalNegatif[1]->debit, '200000', 2))->toBe(0);
    expect(bccomp((string) $barisTotalNegatif[1]->kredit, '0', 2))->toBe(0);

    $mapSkip = LegacyIdMap::where('legacy_table', 'trx_jv_h')
        ->where('legacy_key', 'JVA/2026/12/00004')
        ->sole();
    expect($mapSkip->new_table)->toBe('SKIP_TOTAL_NOL');
    expect((int) $mapSkip->new_id)->toBe(0);
    expect(DB::table('journals')->where('no_jurnal', 'JVA/2026/12/00004')->exists())->toBeFalse();

    $ulang = app(LegacyTransactionImportService::class)->imporSemua();
    expect($ulang['jurnal']['baru'])->toBe(0);
    expect($ulang['jurnal']['sudah_ada'])->toBe(6);
    expect(DB::table('journals')->count())->toBe(5);
    expect(DB::table('journal_lines')->count())->toBe(11);
});

it('menolak jurnal tidak seimbang, periode tutup, dan akun yang belum terpetakan', function () {
    Period::query()->create(['bulan' => 11, 'tahun' => 2026, 'status' => 'TUTUP']);

    legacyTrxJurnal('JVA/2026/12/00010', '2026-12-05', [
        ['COA-KAS', 100, 0],
        ['COA-HUTANG', 0, 90],
    ], 100);

    legacyTrxJurnal('JVA/2026/11/00011', '2026-11-05', [
        ['COA-KAS', 100, 0],
        ['COA-HUTANG', 0, 100],
    ], 100);

    legacyTrxJurnal('JVA/2026/12/00012', '2026-12-06', [
        ['COA-TIDAK-ADA', 100, 0],
        ['COA-HUTANG', 0, 100],
    ], 100);

    $hasil = app(LegacyTransactionImportService::class)->imporSemua();

    expect($hasil['jurnal']['baru'])->toBe(0);
    expect($hasil['jurnal']['gagal'])->toBe(3);
    expect(DB::table('journals')->count())->toBe(0);
    expect(LegacyIdMap::where('legacy_table', 'trx_jv_h')->count())->toBe(0);
    expect($hasil['anomali']['jurnal_gagal']['jumlah'])->toBe(3);
});

it('mengimpor header penjualan dengan pemetaan metode bayar secara idempoten', function () {
    $penjualan = [
        ['kd_penjualan' => 'S-001', 'tgl_trx' => '2026-12-10 12:00:00', 'ppn' => 100000, 'grand_total' => 1100000, 'kd_bank' => 'CASH'],
        ['kd_penjualan' => 'S-002', 'tgl_trx' => '2026-12-11 12:00:00', 'ppn' => 50000, 'grand_total' => 550000, 'kd_bank' => 'QR BCA:QR'],
        ['kd_penjualan' => 'S-003', 'tgl_trx' => '2026-12-12 12:00:00', 'ppn' => 30000, 'grand_total' => 330000, 'kd_bank' => 'CREDIT'],
        ['kd_penjualan' => 'S-004', 'tgl_trx' => '2026-12-13 12:00:00', 'ppn' => 0, 'grand_total' => 0, 'kd_bank' => null],
        ['kd_penjualan' => 'S-005', 'tgl_trx' => '2026-12-14 12:00:00', 'ppn' => 200000, 'grand_total' => 100000, 'kd_bank' => 'CASH'],
        ['kd_penjualan' => 'S-006', 'tgl_trx' => null, 'ppn' => 10000, 'grand_total' => 110000, 'kd_bank' => 'CASH'],
    ];

    foreach ($penjualan as $baris) {
        DB::table('trx_penjualan_h')->insert($baris);
    }

    $hasil = app(LegacyTransactionImportService::class)->imporSemua();

    expect($hasil['penjualan']['baru'])->toBe(4);
    expect($hasil['penjualan']['gagal'])->toBe(2);
    expect($hasil['penjualan']['total_nol'])->toBe(1);
    expect($hasil['penjualan']['tanpa_metode'])->toBe(1);
    expect($hasil['penjualan']['metode_bayar'])->toBe(['TUNAI' => 2, 'KARTU' => 1, 'QRIS' => 1]);
    expect($hasil['anomali'])->toHaveKeys(['penjualan_tanpa_metode_bayar', 'penjualan_total_nol', 'penjualan_gagal']);
    expect(DB::table('sales')->count())->toBe(4);

    $satu = Sale::where('no_sale', 'S-001')->sole();
    expect($satu->tgl->toDateString())->toBe('2026-12-10');
    expect($satu->subtotal)->toBe('1000000.00');
    expect($satu->pb1)->toBe('100000.00');
    expect($satu->total)->toBe('1100000.00');
    expect($satu->metode_bayar->value)->toBe('TUNAI');
    expect($satu->status->value)->toBe('SELESAI');
    expect($satu->id_user)->toBe($this->pengguna->id_user);

    expect(Sale::where('no_sale', 'S-002')->sole()->metode_bayar->value)->toBe('QRIS');
    expect(Sale::where('no_sale', 'S-003')->sole()->metode_bayar->value)->toBe('KARTU');

    $kosong = Sale::where('no_sale', 'S-004')->sole();
    expect($kosong->metode_bayar->value)->toBe('TUNAI');
    expect($kosong->subtotal)->toBe('0.00');
    expect($kosong->total)->toBe('0.00');

    expect(DB::table('sales')->where('no_sale', 'S-005')->exists())->toBeFalse();
    expect(DB::table('sales')->where('no_sale', 'S-006')->exists())->toBeFalse();

    $ulang = app(LegacyTransactionImportService::class)->imporSemua();
    expect($ulang['penjualan']['baru'])->toBe(0);
    expect($ulang['penjualan']['sudah_ada'])->toBe(4);
    expect(DB::table('sales')->count())->toBe(4);
});

it('membuat saldo awal stok dari nilai opname terakhir yang dikonversi memakai harga satuan', function () {
    $gudangA = Warehouse::factory()->create(['nama' => 'Chiller Senju']);
    $gudangB = Warehouse::factory()->create(['nama' => 'Freezer Sake']);
    $salmon = Item::factory()->create(['nama' => 'Salmon', 'harga_beli_terakhir' => '400000.00']);
    $tuna = Item::factory()->create(['nama' => 'Tuna', 'harga_beli_terakhir' => '0.00']);
    $ikura = Item::factory()->create(['nama' => 'Ikura', 'harga_beli_terakhir' => '0.00']);

    legacyTrxPetakan('ms_gudang', 'WH1', 'warehouses', $gudangA->id_warehouse);
    legacyTrxPetakan('ms_gudang', 'WH2', 'warehouses', $gudangB->id_warehouse);
    legacyTrxPetakan('ms_barang', 'ITM1', 'items', $salmon->id_item);
    legacyTrxPetakan('ms_barang', 'ITM2', 'items', $tuna->id_item);
    legacyTrxPetakan('ms_barang', 'ITM3', 'items', $ikura->id_item);

    // Harga terakhir Ikura nol, tetapi riwayat pembelian non-nol tersedia sebagai fallback.
    DB::table('trx_pembelian_h')->insert([
        'kd_pembelian' => 'PO/2026/08/00001',
        'tgl_trx' => '2026-08-01 00:00:00',
    ]);
    DB::table('trx_pembelian_det')->insert([
        'kd_pembelian' => 'PO/2026/08/00001',
        'no_urut' => 1,
        'kd_brg' => 'ITM3',
        'kd_satuan' => 'KG',
        'qty_beli' => 1,
        'harga_beli' => 250000,
    ]);

    DB::table('trx_opname_h')->insert([
        ['kd_opname' => 'OP/2026/10/00001', 'tgl_trx' => '2026-10-31 00:00:00', 'ket' => 'Opname lama'],
        ['kd_opname' => 'OP/2026/11/00001', 'tgl_trx' => '2026-11-30 00:00:00', 'ket' => 'Opname terakhir'],
    ]);

    DB::table('trx_opname_det')->insert([
        ['kd_opname' => 'OP/2026/10/00001', 'no_urut' => 1, 'kd_brg' => 'ITM1', 'kd_gudang' => 'WH1', 'qty_sisa' => 9990000],
        ['kd_opname' => 'OP/2026/11/00001', 'no_urut' => 1, 'kd_brg' => 'ITM1', 'kd_gudang' => 'WH1', 'qty_sisa' => 1200000],
        ['kd_opname' => 'OP/2026/11/00001', 'no_urut' => 2, 'kd_brg' => 'ITM2', 'kd_gudang' => 'WH1', 'qty_sisa' => 500000],
        ['kd_opname' => 'OP/2026/11/00001', 'no_urut' => 3, 'kd_brg' => 'ITM1', 'kd_gudang' => 'WH2', 'qty_sisa' => 1600000],
        ['kd_opname' => 'OP/2026/11/00001', 'no_urut' => 4, 'kd_brg' => 'ITM3', 'kd_gudang' => 'WH2', 'qty_sisa' => 1000000],
        ['kd_opname' => 'OP/2026/11/00001', 'no_urut' => 5, 'kd_brg' => 'ITM3', 'kd_gudang' => 'WH1', 'qty_sisa' => 0],
    ]);

    config(['legacy.saldo_awal_kedaluwarsa_hari' => 30]);
    $hasil = app(LegacyTransactionImportService::class)->imporSemua();

    expect($hasil['saldo_awal']['status'])->toBe('baru');
    expect($hasil['saldo_awal']['opname'])->toBe('OP/2026/11/00001');
    expect($hasil['saldo_awal']['purchase_orders'])->toBe(2);
    expect($hasil['saldo_awal']['goods_receipts'])->toBe(2);
    expect($hasil['saldo_awal']['batches'])->toBe(4);
    expect($hasil['saldo_awal']['stock_movements'])->toBe(4);
    expect($hasil['saldo_awal']['gagal'])->toBe(0);
    expect($hasil['anomali']['saldo_awal_harga_nol']['jumlah'])->toBe(1);
    expect($hasil['anomali']['saldo_awal_harga_tidak_diketahui']['jumlah'])->toBe(1);

    $supplier = Supplier::where('nama', 'Saldo Awal Legacy')->sole();
    expect($supplier->termin_hari)->toBe(0);

    $poA = PurchaseOrder::where('no_po', 'SA-PO-WH1')->sole();
    expect($poA->total)->toBe('1700000.00');
    expect($poA->status->value)->toBe('SELESAI');
    expect(PoItem::where('id_po', $poA->id_po)->count())->toBe(2);
    expect(PurchaseOrder::where('no_po', 'SA-PO-WH2')->sole()->total)->toBe('2600000.00');

    $grA = GoodsReceipt::where('no_gr', 'SA-GR-WH1')->sole();
    expect($grA->id_warehouse)->toBe($gudangA->id_warehouse);
    expect($grA->tgl_terima->toDateString())->toBe('2026-11-30');
    expect($grA->no_faktur_supplier)->toBe('SALDO AWAL OP/2026/11/00001');
    expect($grA->status_bayar->value)->toBe('LUNAS');

    $kedaluwarsa = CarbonImmutable::now()->startOfDay()->addDays(30)->toDateString();
    expect(Batch::count())->toBe(4);
    $batchSalmonA = Batch::where('no_batch', 'SA-WH1-'.$salmon->kode)->sole();
    expect($batchSalmonA->tgl_kedaluwarsa->toDateString())->toBe($kedaluwarsa);
    expect($batchSalmonA->qty_awal)->toBe('3.000');
    expect($batchSalmonA->harga_satuan)->toBe('400000.00');
    expect(StockBalance::count())->toBe(4);
    expect(StockMovement::count())->toBe(4);
    expect(StockMovement::where('ref_tipe', 'SALDO_AWAL')->where('tipe_mutasi', 'GR')->count())->toBe(4);

    $tunaMovement = StockMovement::where('id_item', $tuna->id_item)->sole();
    expect($tunaMovement->qty)->toBe('1.000');
    expect($tunaMovement->nilai)->toBe('500000.00');
    expect(StockBalance::where('id_warehouse', $gudangA->id_warehouse)
        ->where('id_batch', $tunaMovement->id_batch)
        ->sole()->qty)->toBe('1.000');

    $ikuraMovement = StockMovement::where('id_item', $ikura->id_item)->sole();
    expect($ikuraMovement->qty)->toBe('4.000');
    expect($ikuraMovement->nilai)->toBe('1000000.00');

    expect(LegacyIdMap::where('legacy_table', 'trx_opname_h')
        ->where('legacy_key', 'OP/2026/11/00001')
        ->sole()->new_table)->toBe('opening_stock');

    $ulang = app(LegacyTransactionImportService::class)->imporSemua();
    expect($ulang['saldo_awal']['status'])->toBe('sudah_ada');
    expect(Batch::count())->toBe(4);
    expect(PurchaseOrder::count())->toBe(2);
    expect(StockMovement::count())->toBe(4);
    expect(StockBalance::count())->toBe(4);
});

it('melaporkan baris saldo awal duplikat, negatif, dan gudang tak terpetakan', function () {
    $gudang = Warehouse::factory()->create();
    $item = Item::factory()->create(['harga_beli_terakhir' => '100000.00']);
    legacyTrxPetakan('ms_gudang', 'WH1', 'warehouses', $gudang->id_warehouse);
    legacyTrxPetakan('ms_barang', 'ITM1', 'items', $item->id_item);

    DB::table('trx_opname_h')->insert([
        'kd_opname' => 'OP/2026/11/00002',
        'tgl_trx' => '2026-11-30 00:00:00',
    ]);

    DB::table('trx_opname_det')->insert([
        ['kd_opname' => 'OP/2026/11/00002', 'no_urut' => 1, 'kd_brg' => 'ITM1', 'kd_gudang' => 'WH1', 'qty_sisa' => 200000],
        ['kd_opname' => 'OP/2026/11/00002', 'no_urut' => 2, 'kd_brg' => 'ITM1', 'kd_gudang' => 'WH1', 'qty_sisa' => 100000],
        ['kd_opname' => 'OP/2026/11/00002', 'no_urut' => 3, 'kd_brg' => 'ITM1', 'kd_gudang' => 'WH-MISSING', 'qty_sisa' => 100000],
        ['kd_opname' => 'OP/2026/11/00002', 'no_urut' => 4, 'kd_brg' => 'ITM1', 'kd_gudang' => 'WH1', 'qty_sisa' => -200000],
    ]);

    $hasil = app(LegacyTransactionImportService::class)->imporSemua();

    expect($hasil['saldo_awal']['status'])->toBe('baru');
    expect($hasil['saldo_awal']['batches'])->toBe(1);
    expect($hasil['saldo_awal']['gagal'])->toBe(3);
    expect($hasil['anomali']['saldo_awal_gagal']['jumlah'])->toBe(3);
    expect(Batch::count())->toBe(1);
    expect(Batch::sole()->qty_awal)->toBe('2.000');
});

it('menggulung balik seluruh dokumen saldo awal bila transaksi gagal di tengah', function () {
    $gudang = Warehouse::factory()->create();
    $item = Item::factory()->create(['harga_beli_terakhir' => '100000.00']);
    legacyTrxPetakan('ms_gudang', 'WH1', 'warehouses', $gudang->id_warehouse);
    legacyTrxPetakan('ms_barang', 'ITM1', 'items', $item->id_item);

    DB::table('trx_opname_h')->insert([
        'kd_opname' => 'OP/2026/11/00003',
        'tgl_trx' => '2026-11-30 00:00:00',
    ]);
    DB::table('trx_opname_det')->insert([
        'kd_opname' => 'OP/2026/11/00003',
        'no_urut' => 1,
        'kd_brg' => 'ITM1',
        'kd_gudang' => 'WH1',
        'qty_sisa' => 200000,
    ]);

    // Nomor PO sintetis sudah dipakai sehingga pembuatan dokumen saldo awal gagal.
    $supplierLama = Supplier::factory()->create();
    PurchaseOrder::query()->create([
        'no_po' => 'SA-PO-WH1',
        'id_supplier' => $supplierLama->id_supplier,
        'id_user' => $this->pengguna->id_user,
        'tgl_po' => '2026-12-01',
        'tgl_dibutuhkan' => '2026-12-01',
        'status' => 'DRAFT',
        'total' => '0.00',
    ]);

    expect(fn () => app(LegacyTransactionImportService::class)->imporSemua())
        ->toThrow(QueryException::class);

    expect(Batch::count())->toBe(0);
    expect(StockBalance::count())->toBe(0);
    expect(StockMovement::count())->toBe(0);
    expect(GoodsReceipt::count())->toBe(0);
    expect(Supplier::where('nama', 'Saldo Awal Legacy')->exists())->toBeFalse();
    expect(LegacyIdMap::where('legacy_table', 'trx_opname_h')->count())->toBe(0);
});

it('menolak impor bila pengguna impor pada konfigurasi tidak ditemukan', function () {
    config(['legacy.import_user_id' => 99999]);

    expect(fn () => app(LegacyTransactionImportService::class)->imporSemua())
        ->toThrow(RuntimeException::class, '99999');
});

it('menunda saldo awal stok bila periode opname terakhir sudah tutup', function () {
    $gudang = Warehouse::factory()->create();
    $item = Item::factory()->create(['harga_beli_terakhir' => '100000.00']);
    legacyTrxPetakan('ms_gudang', 'WH1', 'warehouses', $gudang->id_warehouse);
    legacyTrxPetakan('ms_barang', 'ITM1', 'items', $item->id_item);

    DB::table('trx_opname_h')->insert([
        'kd_opname' => 'OP/2026/11/00004',
        'tgl_trx' => '2026-11-30 00:00:00',
    ]);
    DB::table('trx_opname_det')->insert([
        'kd_opname' => 'OP/2026/11/00004',
        'no_urut' => 1,
        'kd_brg' => 'ITM1',
        'kd_gudang' => 'WH1',
        'qty_sisa' => 200000,
    ]);

    Period::query()->create(['bulan' => 11, 'tahun' => 2026, 'status' => 'TUTUP']);

    $hasil = app(LegacyTransactionImportService::class)->imporSemua();

    expect($hasil['saldo_awal']['status'])->toBe('ditunda');
    expect($hasil['saldo_awal']['gagal'])->toBe(1);
    expect(Batch::count())->toBe(0);
    expect($hasil['anomali']['saldo_awal_gagal']['jumlah'])->toBe(1);
});
