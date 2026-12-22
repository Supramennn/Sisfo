<?php

use App\Enums\ItemKategori;
use App\Enums\JenisMenu;
use App\Enums\JenisWaste;
use App\Enums\MetodeBayar;
use App\Enums\Peran;
use App\Enums\PeriodeStatus;
use App\Enums\StatusBayar;
use App\Enums\StatusOpname;
use App\Enums\StatusSale;
use App\Enums\TipeKasBank;
use App\Enums\WarehouseTipe;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\CashbankAccount;
use App\Models\GoodsReceipt;
use App\Models\Item;
use App\Models\Journal;
use App\Models\JournalLine;
use App\Models\JournalMapping;
use App\Models\Menu;
use App\Models\Payment;
use App\Models\Period;
use App\Models\PurchaseOrder;
use App\Models\Recipe;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\AccountingService;
use App\Services\InventoryService;
use App\Services\OpnameService;
use App\Services\PurchasingService;
use App\Services\ReceivingService;
use App\Services\SalesService;
use App\Services\WasteService;
use Illuminate\Support\Facades\DB;

function m6Akun(string $kode): Account
{
    return Account::query()->where('kode', $kode)->firstOrFail();
}

function m6BarisJurnal(Journal $journal, string $kode): ?JournalLine
{
    return $journal->lines()->where('id_akun', m6Akun($kode)->id_akun)->first();
}

function m6JurnalRef(string $tipe, int $id): ?Journal
{
    return Journal::query()
        ->where('ref_tipe', $tipe)
        ->where('ref_id', $id)
        ->with('lines')
        ->first();
}

function m6TotalJurnal(Journal $journal): array
{
    $debit = '0.00';
    $kredit = '0.00';

    foreach ($journal->lines as $line) {
        $debit = bcadd($debit, (string) $line->debit, 2);
        $kredit = bcadd($kredit, (string) $line->kredit, 2);
    }

    return ['debit' => $debit, 'kredit' => $kredit];
}

/**
 * @param  array<int, array{item: Item, qty: string, harga: string}>  $lines
 * @param  array<string, mixed>  $data
 */
function m6PoSiapTerima(User $purchasing, array $lines, array $data = []): PurchaseOrder
{
    $supplier = Supplier::factory()->create();
    $service = app(PurchasingService::class);

    $po = $service->simpanDraft(array_merge([
        'id_supplier' => $supplier->id_supplier,
        'id_user' => $purchasing->id_user,
        'tgl_po' => '2026-12-20',
        'tgl_dibutuhkan' => '2026-12-21',
        'items' => array_map(fn (array $line) => [
            'id_item' => $line['item']->id_item,
            'qty' => $line['qty'],
            'harga' => $line['harga'],
        ], $lines),
    ], $data));

    return $service->kirim($po);
}

/**
 * @param  array<int, array{item: Item, qty: string, no_batch: string, tgl_kedaluwarsa?: string, qty_ditolak?: string, alasan_tolak?: string}>  $lines
 * @param  array<string, mixed>  $data
 */
function m6Terima(PurchaseOrder $po, Warehouse $warehouse, array $lines, array $data = []): GoodsReceipt
{
    $payload = array_merge([
        'id_po' => $po->id_po,
        'id_warehouse' => $warehouse->id_warehouse,
        'tgl_terima' => '2026-12-22',
        'no_faktur_supplier' => 'INV-M6',
        'suhu_terima' => '3.5',
        'items' => array_map(fn (array $line) => [
            'id_item' => $line['item']->id_item,
            'qty_diterima' => $line['qty'],
            'qty_ditolak' => $line['qty_ditolak'] ?? '0',
            'no_batch' => $line['no_batch'],
            'tgl_kedaluwarsa' => $line['tgl_kedaluwarsa'] ?? '2026-12-25',
            'alasan_tolak' => $line['alasan_tolak'] ?? '',
        ], $lines),
    ], $data);

    return app(ReceivingService::class)->simpanPenerimaan($payload);
}

function m6Item(string $nama, ItemKategori $kategori, string $satuanBeli = 'kg', string $satuanPakai = 'g', string $konversi = '1000.000'): Item
{
    return Item::factory()->create([
        'nama' => $nama,
        'kategori' => $kategori,
        'satuan_beli' => $satuanBeli,
        'satuan_pakai' => $satuanPakai,
        'konversi' => $konversi,
        'harga_beli_terakhir' => '400000.00',
    ]);
}

function m6MenuSalmon(Item $item, string $hargaJual = '1000000.00', string $qtyBersih = '100.000'): Menu
{
    $menu = Menu::factory()->create([
        'nama' => 'Nigiri Salmon M6',
        'jenis' => JenisMenu::ALA_CARTE,
        'harga_jual' => $hargaJual,
        'aktif' => true,
    ]);

    Recipe::factory()->create([
        'id_menu' => $menu->id_menu,
        'id_item' => $item->id_item,
        'qty_bersih' => $qtyBersih,
        'yield_persen' => '100.00',
    ]);

    return $menu;
}

it('membentuk jurnal penerimaan barang seimbang sesuai kategori persediaan', function () {
    $purchasing = buatPengguna(Peran::PURCHASING);
    $inventory = buatPengguna(Peran::INVENTORY);
    $this->actingAs($inventory);

    $salmon = m6Item('Salmon Norwegia', ItemKategori::SEAFOOD);
    $nori = m6Item('Nori', ItemKategori::KERING, 'pack', 'lembar', '50.000');
    $po = m6PoSiapTerima($purchasing, [
        ['item' => $salmon, 'qty' => '10', 'harga' => '400000'],
        ['item' => $nori, 'qty' => '2', 'harga' => '50000'],
    ]);

    $warehouse = Warehouse::factory()->create(['nama' => 'Chiller Seafood']);
    $gr = m6Terima($po, $warehouse, [
        ['item' => $salmon, 'qty' => '10', 'no_batch' => 'SAL-M6'],
        ['item' => $nori, 'qty' => '2', 'no_batch' => 'NRI-M6', 'tgl_kedaluwarsa' => '2027-01-30'],
    ]);

    $journal = m6JurnalRef('GR', (int) $gr->id_gr);
    expect($journal)->not->toBeNull();
    expect($journal->sumber->value)->toBe('OTOMATIS');

    $total = m6TotalJurnal($journal);
    expect(bccomp($total['debit'], $total['kredit'], 2))->toBe(0);
    expect(bccomp((string) m6BarisJurnal($journal, '1-1300')->debit, '4000000', 2))->toBe(0);
    expect(bccomp((string) m6BarisJurnal($journal, '1-1310')->debit, '100000', 2))->toBe(0);
    expect(bccomp((string) m6BarisJurnal($journal, '2-1100')->kredit, '4100000', 2))->toBe(0);
    expect($journal->lines)->toHaveCount(3);
});

it('membentuk jurnal penjualan tunai dengan PB1 dan HPP aktual', function () {
    $sales = buatPengguna(Peran::SALES);
    $this->actingAs($sales);

    $kitchen = Warehouse::factory()->create(['nama' => 'Kitchen', 'tipe' => WarehouseTipe::KITCHEN]);
    $salmon = m6Item('Salmon Norwegia', ItemKategori::SEAFOOD);
    buatBatchStok($salmon, $kitchen, '1.000', '400000.00', '2026-12-25', 'SAL-M6', '2026-12-22');
    $menu = m6MenuSalmon($salmon);

    $sale = app(SalesService::class)->catat([
        'tgl' => '2026-12-22',
        'id_user' => $sales->id_user,
        'metode_bayar' => MetodeBayar::TUNAI->value,
        'items' => [['id_menu' => $menu->id_menu, 'qty' => '1']],
    ]);

    expect($sale->status)->toBe(StatusSale::SELESAI);

    $journal = m6JurnalRef('SALE', (int) $sale->id_sale);
    expect($journal)->not->toBeNull();

    $total = m6TotalJurnal($journal);
    expect(bccomp($total['debit'], $total['kredit'], 2))->toBe(0);
    expect(bccomp((string) m6BarisJurnal($journal, '1-1100')->debit, '1100000', 2))->toBe(0);
    expect(bccomp((string) m6BarisJurnal($journal, '4-1000')->kredit, '1000000', 2))->toBe(0);
    expect(bccomp((string) m6BarisJurnal($journal, '2-1200')->kredit, '100000', 2))->toBe(0);
    expect(bccomp((string) m6BarisJurnal($journal, '5-1000')->debit, '40000', 2))->toBe(0);
    expect(bccomp((string) m6BarisJurnal($journal, '1-1300')->kredit, '40000', 2))->toBe(0);

    $totalHpp = '0.00';
    foreach (SaleItem::query()->where('id_sale', $sale->id_sale)->pluck('hpp') as $hpp) {
        $totalHpp = bcadd($totalHpp, (string) $hpp, 2);
    }

    $saldoHpp = DB::table('journal_lines')
        ->where('id_akun', m6Akun('5-1000')->id_akun)
        ->select(['debit', 'kredit'])
        ->get()
        ->reduce(fn (string $bawa, object $row) => bcadd($bawa, bcsub((string) $row->debit, (string) $row->kredit, 2), 2), '0.00');

    expect(bccomp($totalHpp, '40000', 2))->toBe(0);
    expect(bccomp((string) app(SalesService::class)->hppPeriode(12, 2026), '40000', 2))->toBe(0);
    expect(bccomp($saldoHpp, '40000', 2))->toBe(0);
});

it('membentuk jurnal penjualan non tunai ke akun bank', function () {
    $sales = buatPengguna(Peran::SALES);
    $this->actingAs($sales);

    $kitchen = Warehouse::factory()->create(['nama' => 'Kitchen', 'tipe' => WarehouseTipe::KITCHEN]);
    $salmon = m6Item('Salmon Norwegia', ItemKategori::SEAFOOD);
    buatBatchStok($salmon, $kitchen, '1.000', '400000.00', '2026-12-25', 'SAL-KARTU', '2026-12-22');
    $menu = m6MenuSalmon($salmon, '500000.00');

    $sale = app(SalesService::class)->catat([
        'tgl' => '2026-12-22',
        'id_user' => $sales->id_user,
        'metode_bayar' => MetodeBayar::KARTU->value,
        'items' => [['id_menu' => $menu->id_menu, 'qty' => '1']],
    ]);

    $journal = m6JurnalRef('SALE', (int) $sale->id_sale);
    expect(bccomp((string) m6BarisJurnal($journal, '1-1200')->debit, '550000', 2))->toBe(0);
    expect(bccomp((string) m6BarisJurnal($journal, '2-1200')->kredit, '50000', 2))->toBe(0);
});

it('membentuk jurnal waste sesuai kategori item', function () {
    $inventory = buatPengguna(Peran::INVENTORY);
    $this->actingAs($inventory);

    $warehouse = Warehouse::factory()->create(['nama' => 'Chiller Seafood']);
    $salmon = m6Item('Salmon Norwegia', ItemKategori::SEAFOOD);
    $nori = m6Item('Nori', ItemKategori::KERING, 'pack', 'lembar', '50.000');

    $batchSalmon = buatBatchStok($salmon, $warehouse, '5.000', '400000.00', '2026-12-25', 'SAL-W6', '2026-12-22');
    $batchNori = buatBatchStok($nori, $warehouse, '5.000', '50000.00', '2027-01-30', 'NRI-W6', '2026-12-22');

    $waste = app(WasteService::class)->catat([
        'tgl' => '2026-12-22',
        'id_warehouse' => $warehouse->id_warehouse,
        'catatan' => 'Sisa trimming',
        'items' => [
            ['id_batch' => $batchSalmon->id_batch, 'jenis' => JenisWaste::TRIMMING->value, 'qty' => '1.5'],
            ['id_batch' => $batchNori->id_batch, 'jenis' => JenisWaste::TRIMMING->value, 'qty' => '1'],
        ],
    ]);

    $journal = m6JurnalRef('WASTE', (int) $waste->id_waste);
    expect($journal)->not->toBeNull();

    $total = m6TotalJurnal($journal);
    expect(bccomp($total['debit'], $total['kredit'], 2))->toBe(0);
    expect(bccomp((string) m6BarisJurnal($journal, '5-2000')->debit, '650000', 2))->toBe(0);
    expect(bccomp((string) m6BarisJurnal($journal, '1-1300')->kredit, '600000', 2))->toBe(0);
    expect(bccomp((string) m6BarisJurnal($journal, '1-1310')->kredit, '50000', 2))->toBe(0);
});

it('membentuk jurnal opname kurang dan lebih sesuai kategori', function () {
    $inventory = buatPengguna(Peran::INVENTORY);
    $this->actingAs($inventory);

    $warehouse = Warehouse::factory()->create(['nama' => 'Chiller Seafood']);
    $salmon = m6Item('Salmon Norwegia', ItemKategori::SEAFOOD);
    buatBatchStok($salmon, $warehouse, '100.000', '400000.00', '2026-12-25', 'SAL-O6', '2026-12-22');

    $service = app(OpnameService::class);
    $opnameKurang = $service->mulai([
        'tgl' => '2026-12-22',
        'id_warehouse' => $warehouse->id_warehouse,
        'id_user' => $inventory->id_user,
    ]);
    $lineSalmon = $opnameKurang->items()->where('id_item', $salmon->id_item)->firstOrFail();
    $service->simpanDraft($opnameKurang, [$lineSalmon->id_opname_item => '99.000']);
    $opnameKurang = $service->ajukan($opnameKurang->fresh());

    expect($opnameKurang->status)->toBe(StatusOpname::SELESAI);
    $journalKurang = m6JurnalRef('OPNAME', (int) $opnameKurang->id_opname);
    expect($journalKurang)->not->toBeNull();
    expect(bccomp((string) m6BarisJurnal($journalKurang, '5-3000')->debit, '400000', 2))->toBe(0);
    expect(bccomp((string) m6BarisJurnal($journalKurang, '1-1300')->kredit, '400000', 2))->toBe(0);

    $warehouseKering = Warehouse::factory()->create(['nama' => 'Gudang Kering', 'tipe' => WarehouseTipe::KERING]);
    $nori = m6Item('Nori', ItemKategori::KERING, 'pack', 'lembar', '50.000');
    buatBatchStok($nori, $warehouseKering, '100.000', '50000.00', '2027-01-30', 'NRI-O6', '2026-12-22');

    $opnameLebih = $service->mulai([
        'tgl' => '2026-12-22',
        'id_warehouse' => $warehouseKering->id_warehouse,
        'id_user' => $inventory->id_user,
    ]);
    $lineNori = $opnameLebih->items()->where('id_item', $nori->id_item)->firstOrFail();
    $service->simpanDraft($opnameLebih, [$lineNori->id_opname_item => '101.000']);
    $opnameLebih = $service->ajukan($opnameLebih->fresh());

    $journalLebih = m6JurnalRef('OPNAME', (int) $opnameLebih->id_opname);
    expect($journalLebih)->not->toBeNull();
    expect(bccomp((string) m6BarisJurnal($journalLebih, '1-1310')->debit, '50000', 2))->toBe(0);
    expect(bccomp((string) m6BarisJurnal($journalLebih, '5-3000')->kredit, '50000', 2))->toBe(0);
});

it('mencatat pembayaran hutang supplier, mengurangi hutang dan kas-bank, serta menolak kelebihan bayar', function () {
    $purchasing = buatPengguna(Peran::PURCHASING);
    $inventory = buatPengguna(Peran::INVENTORY);
    $finance = buatPengguna(Peran::FINANCE);

    $salmon = m6Item('Salmon Norwegia', ItemKategori::SEAFOOD);
    $po = m6PoSiapTerima($purchasing, [['item' => $salmon, 'qty' => '10', 'harga' => '400000']]);
    $warehouse = Warehouse::factory()->create(['nama' => 'Chiller Seafood']);
    $this->actingAs($inventory);
    $gr = m6Terima($po, $warehouse, [['item' => $salmon, 'qty' => '10', 'no_batch' => 'SAL-P6']]);

    $service = app(AccountingService::class);
    $kas = CashbankAccount::query()->where('tipe', TipeKasBank::KAS->value)->firstOrFail();
    $bank = CashbankAccount::query()->where('tipe', TipeKasBank::BANK->value)->firstOrFail();

    $payment = $service->catatPembayaran([
        'id_gr' => $gr->id_gr,
        'id_kasbank' => $kas->id_kasbank,
        'tgl' => '2026-12-22',
        'jumlah' => '1500000',
    ], $finance);

    expect($payment->jumlah)->toBe('1500000.00');
    expect($gr->fresh()->status_bayar)->toBe(StatusBayar::BELUM_LUNAS);

    $journal = m6JurnalRef('PAYMENT', (int) $payment->id_bayar);
    expect($journal)->not->toBeNull();
    expect(bccomp((string) m6BarisJurnal($journal, '2-1100')->debit, '1500000', 2))->toBe(0);
    expect(bccomp((string) m6BarisJurnal($journal, '1-1100')->kredit, '1500000', 2))->toBe(0);

    $hutang = collect($service->daftarHutang())->firstWhere('id_gr', $gr->id_gr);
    expect($hutang)->not->toBeNull();
    expect(bccomp($hutang['sisa'], '2500000', 2))->toBe(0);

    $saldoKas = collect($service->saldoKasBank())->firstWhere('id_kasbank', $kas->id_kasbank);
    expect(bccomp($saldoKas['saldo'], '-1500000', 2))->toBe(0);

    $jumlahPayment = Payment::query()->count();
    $jumlahJournal = Journal::query()->count();
    expect(fn () => $service->catatPembayaran([
        'id_gr' => $gr->id_gr,
        'id_kasbank' => $kas->id_kasbank,
        'tgl' => '2026-12-22',
        'jumlah' => '3000000',
    ], $finance))->toThrow(DomainException::class);

    expect(Payment::query()->count())->toBe($jumlahPayment);
    expect(Journal::query()->count())->toBe($jumlahJournal);
    expect(fn () => $payment->update(['jumlah' => '1.00']))->toThrow(LogicException::class);
    expect(fn () => $payment->delete())->toThrow(LogicException::class);

    $pelunasan = $service->catatPembayaran([
        'id_gr' => $gr->id_gr,
        'id_kasbank' => $bank->id_kasbank,
        'tgl' => '2026-12-22',
        'jumlah' => '2500000',
    ], $finance);

    expect($gr->fresh()->status_bayar)->toBe(StatusBayar::LUNAS);
    $journalBank = m6JurnalRef('PAYMENT', (int) $pelunasan->id_bayar);
    expect(bccomp((string) m6BarisJurnal($journalBank, '2-1100')->debit, '2500000', 2))->toBe(0);
    expect(bccomp((string) m6BarisJurnal($journalBank, '1-1200')->kredit, '2500000', 2))->toBe(0);
    expect($service->daftarHutang())->toBe([]);
});

it('menolak jurnal manual tidak seimbang, jurnal balik, dan jurnal di periode tutup', function () {
    $finance = buatPengguna(Peran::FINANCE);
    $service = app(AccountingService::class);
    $kas = m6Akun('1-1100');
    $pendapatan = m6Akun('4-1000');

    $journal = $service->catatJurnalManual([
        'tgl' => '2026-12-22',
        'keterangan' => 'Penyesuaian kas',
        'lines' => [
            ['id_akun' => $kas->id_akun, 'debit' => '100000', 'kredit' => '0'],
            ['id_akun' => $pendapatan->id_akun, 'debit' => '0', 'kredit' => '100000'],
        ],
    ], $finance);

    expect($journal->no_jurnal)->toBe('JU-0001');
    expect($journal->sumber->value)->toBe('MANUAL');
    expect(bccomp(m6TotalJurnal($journal)['debit'], '100000', 2))->toBe(0);

    $jumlahJournal = Journal::query()->count();
    expect(fn () => $service->catatJurnalManual([
        'tgl' => '2026-12-22',
        'keterangan' => 'Tidak seimbang',
        'lines' => [
            ['id_akun' => $kas->id_akun, 'debit' => '100000', 'kredit' => '0'],
            ['id_akun' => $pendapatan->id_akun, 'debit' => '0', 'kredit' => '90000'],
        ],
    ], $finance))->toThrow(DomainException::class);
    expect(Journal::query()->count())->toBe($jumlahJournal);

    expect(fn () => $journal->update(['keterangan' => 'Diubah']))->toThrow(LogicException::class);
    expect(fn () => $journal->delete())->toThrow(LogicException::class);
    expect(fn () => $journal->lines->first()->delete())->toThrow(LogicException::class);

    $balik = $service->balikJurnal($journal, $finance);
    expect($balik->ref_tipe)->toBe('KOREKSI');
    expect($balik->ref_id)->toBe($journal->id_jurnal);
    expect(bccomp((string) m6BarisJurnal($balik, '1-1100')->kredit, '100000', 2))->toBe(0);
    expect(bccomp((string) m6BarisJurnal($balik, '4-1000')->debit, '100000', 2))->toBe(0);

    expect(fn () => $service->balikJurnal($journal, $finance))->toThrow(DomainException::class);

    Period::factory()->create(['bulan' => 11, 'tahun' => 2026, 'status' => PeriodeStatus::TUTUP]);
    $jumlahJournal = Journal::query()->count();
    expect(fn () => $service->catatJurnalManual([
        'tgl' => '2026-11-15',
        'keterangan' => 'Periode tertutup',
        'lines' => [
            ['id_akun' => $kas->id_akun, 'debit' => '50000', 'kredit' => '0'],
            ['id_akun' => $pendapatan->id_akun, 'debit' => '0', 'kredit' => '50000'],
        ],
    ], $finance))->toThrow(DomainException::class);
    expect(Journal::query()->count())->toBe($jumlahJournal);
});

it('menolak pembayaran di periode tutup tanpa membuat payment atau jurnal', function () {
    $purchasing = buatPengguna(Peran::PURCHASING);
    $inventory = buatPengguna(Peran::INVENTORY);
    $finance = buatPengguna(Peran::FINANCE);

    $salmon = m6Item('Salmon Norwegia', ItemKategori::SEAFOOD);
    $po = m6PoSiapTerima($purchasing, [['item' => $salmon, 'qty' => '10', 'harga' => '400000']]);
    $warehouse = Warehouse::factory()->create(['nama' => 'Chiller Seafood']);
    $this->actingAs($inventory);
    $gr = m6Terima($po, $warehouse, [['item' => $salmon, 'qty' => '10', 'no_batch' => 'SAL-P7']]);

    $periode = Period::query()->where('bulan', 12)->where('tahun', 2026)->firstOrFail();
    $periode->update(['status' => PeriodeStatus::TUTUP->value]);

    $kas = CashbankAccount::query()->where('tipe', TipeKasBank::KAS->value)->firstOrFail();
    $jumlahPayment = Payment::query()->count();
    $jumlahJournal = Journal::query()->count();

    expect(fn () => app(AccountingService::class)->catatPembayaran([
        'id_gr' => $gr->id_gr,
        'id_kasbank' => $kas->id_kasbank,
        'tgl' => '2026-12-22',
        'jumlah' => '1000000',
    ], $finance))->toThrow(DomainException::class);

    expect(Payment::query()->count())->toBe($jumlahPayment);
    expect(Journal::query()->count())->toBe($jumlahJournal);
});

it('membatalkan seluruh posting penjualan bila jurnal gagal di tengah', function () {
    $sales = buatPengguna(Peran::SALES);
    $this->actingAs($sales);

    $kitchen = Warehouse::factory()->create(['nama' => 'Kitchen', 'tipe' => WarehouseTipe::KITCHEN]);
    $salmon = m6Item('Salmon Norwegia', ItemKategori::SEAFOOD);
    $batch = buatBatchStok($salmon, $kitchen, '1.000', '400000.00', '2026-12-25', 'SAL-ATOM', '2026-12-22');
    $menu = m6MenuSalmon($salmon);

    JournalMapping::query()->whereIn('event', ['penjualan_pendapatan:KAS', 'penjualan_pendapatan'])->delete();

    $baseline = [
        'sale' => Sale::query()->count(),
        'sale_item' => SaleItem::query()->count(),
        'mutasi' => StockMovement::query()->count(),
        'jurnal' => Journal::query()->count(),
        'line' => JournalLine::query()->count(),
        'audit' => AuditLog::query()->count(),
    ];

    expect(fn () => app(SalesService::class)->catat([
        'tgl' => '2026-12-22',
        'id_user' => $sales->id_user,
        'metode_bayar' => MetodeBayar::TUNAI->value,
        'items' => [['id_menu' => $menu->id_menu, 'qty' => '1']],
    ]))->toThrow(DomainException::class);

    expect(Sale::query()->count())->toBe($baseline['sale']);
    expect(SaleItem::query()->count())->toBe($baseline['sale_item']);
    expect(StockMovement::query()->count())->toBe($baseline['mutasi']);
    expect(Journal::query()->count())->toBe($baseline['jurnal']);
    expect(JournalLine::query()->count())->toBe($baseline['line']);
    expect(AuditLog::query()->count())->toBe($baseline['audit']);
    expect(bccomp(app(InventoryService::class)->saldoBatch($kitchen->id_warehouse, $batch->id_batch), '1.000', 3))->toBe(0);
});

it('membatalkan seluruh penerimaan bila jurnal penerimaan gagal', function () {
    $purchasing = buatPengguna(Peran::PURCHASING);
    $inventory = buatPengguna(Peran::INVENTORY);
    $this->actingAs($inventory);

    $salmon = m6Item('Salmon Norwegia', ItemKategori::SEAFOOD);
    $po = m6PoSiapTerima($purchasing, [['item' => $salmon, 'qty' => '10', 'harga' => '400000']]);
    $warehouse = Warehouse::factory()->create(['nama' => 'Chiller Seafood']);

    JournalMapping::query()->whereIn('event', ['penerimaan_barang:SEAFOOD', 'penerimaan_barang'])->delete();

    $baseline = [
        'gr' => GoodsReceipt::query()->count(),
        'batch' => Batch::query()->count(),
        'mutasi' => StockMovement::query()->count(),
        'jurnal' => Journal::query()->count(),
        'audit' => AuditLog::query()->count(),
        'saldo' => DB::table('stock_balances')->count(),
    ];

    expect(fn () => m6Terima($po, $warehouse, [['item' => $salmon, 'qty' => '10', 'no_batch' => 'SAL-GAGAL']]))
        ->toThrow(DomainException::class);

    expect(GoodsReceipt::query()->count())->toBe($baseline['gr']);
    expect(Batch::query()->count())->toBe($baseline['batch']);
    expect(StockMovement::query()->count())->toBe($baseline['mutasi']);
    expect(Journal::query()->count())->toBe($baseline['jurnal']);
    expect(AuditLog::query()->count())->toBe($baseline['audit']);
    expect(DB::table('stock_balances')->count())->toBe($baseline['saldo']);
    expect($po->fresh()->status->value)->toBe('DIKIRIM');
    expect(bccomp((string) $salmon->fresh()->harga_beli_terakhir, '400000', 2))->toBe(0);
});

it('menolak penjualan yang menunggu stok sebelum jurnal dibuat lalu mencatat jurnal saat disetujui', function () {
    $sales = buatPengguna(Peran::SALES);
    $inventory = buatPengguna(Peran::INVENTORY);

    $kitchen = Warehouse::factory()->create(['nama' => 'Kitchen', 'tipe' => WarehouseTipe::KITCHEN]);
    $salmon = m6Item('Salmon Norwegia', ItemKategori::SEAFOOD);
    $batch = buatBatchStok($salmon, $kitchen, '0.050', '400000.00', '2026-12-25', 'SAL-KURANG', '2026-12-22');
    $menu = m6MenuSalmon($salmon);

    $this->actingAs($sales);
    $sale = app(SalesService::class)->catat([
        'tgl' => '2026-12-22',
        'id_user' => $sales->id_user,
        'metode_bayar' => MetodeBayar::TUNAI->value,
        'items' => [['id_menu' => $menu->id_menu, 'qty' => '1']],
    ]);

    expect($sale->status)->toBe(StatusSale::MENUNGGU_STOK);
    expect(Journal::query()->where('ref_tipe', 'SALE')->where('ref_id', $sale->id_sale)->exists())->toBeFalse();

    buatBatchStok($salmon, $kitchen, '1.000', '400000.00', '2026-12-26', 'SAL-TAMBAH', '2026-12-22');
    $disetujui = app(SalesService::class)->setujuiStok($sale->fresh(), $inventory);

    expect($disetujui->status)->toBe(StatusSale::SELESAI);
    expect(Journal::query()->where('ref_tipe', 'SALE')->where('ref_id', $sale->id_sale)->exists())->toBeTrue();
    expect(bccomp(app(InventoryService::class)->saldoBatch($kitchen->id_warehouse, $batch->id_batch), '0', 3))->toBe(0);
});
