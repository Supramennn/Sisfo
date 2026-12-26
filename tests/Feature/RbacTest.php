<?php

use App\Enums\Peran;
use App\Livewire\Akuntansi\AccountPeriodManager;
use App\Models\Role;
use Database\Seeders\RoleSeeder;
use Livewire\Livewire;

it('menolak Sales membuka menu akuntansi dan administrasi', function () {
    $sales = buatPengguna(Peran::SALES);

    foreach (['/akuntansi/coa', '/akuntansi/jurnal', '/akuntansi/kas-bank', '/laporan', '/admin/pengguna', '/admin/audit', '/master/item', '/master/supplier', '/master/warehouse', '/pembelian/po', '/pembelian/penerimaan'] as $url) {
        $this->actingAs($sales)->get($url)->assertForbidden();
    }

    $this->actingAs($sales)->get('/dashboard')
        ->assertOk()
        ->assertDontSee('COA dan Periode')
        ->assertDontSee('Jurnal')
        ->assertDontSee('Kas-bank dan Hutang')
        ->assertDontSee('Audit Log')
        ->assertDontSee('Laporan')
        ->assertDontSee('Master Data')
        ->assertDontSee('Purchase Order')
        ->assertDontSee('Penerimaan Barang');
});

it('membatasi Inventory pada item dan lokasi simpan', function () {
    $inventory = buatPengguna(Peran::INVENTORY);

    $this->actingAs($inventory)->get('/master/item')->assertOk()->assertSee('Master Item');
    $this->actingAs($inventory)->get('/master/warehouse')->assertOk();
    $this->actingAs($inventory)->get('/pembelian/penerimaan')->assertOk()->assertSee('Penerimaan Barang');
    $this->actingAs($inventory)->get('/master/supplier')->assertForbidden();
    $this->actingAs($inventory)->get('/akuntansi/coa')->assertForbidden();
    $this->actingAs($inventory)->get('/akuntansi/jurnal')->assertForbidden();
    $this->actingAs($inventory)->get('/akuntansi/kas-bank')->assertForbidden();
    $this->actingAs($inventory)->get('/laporan')->assertForbidden();
    $this->actingAs($inventory)->get('/admin/audit')->assertForbidden();
});

it('membatasi Purchasing pada item dan supplier', function () {
    $purchasing = buatPengguna(Peran::PURCHASING);

    $this->actingAs($purchasing)->get('/master/item')->assertOk()->assertDontSee('Tambah Item');
    $this->actingAs($purchasing)->get('/master/supplier')->assertOk()->assertSee('Tambah Supplier');
    $this->actingAs($purchasing)->get('/akuntansi/coa')->assertForbidden();
    $this->actingAs($purchasing)->get('/akuntansi/jurnal')->assertForbidden();
    $this->actingAs($purchasing)->get('/akuntansi/kas-bank')->assertForbidden();
    $this->actingAs($purchasing)->get('/laporan')->assertForbidden();
});

it('memberi Finance akses baca COA dan jurnal tanpa hak ubah', function () {
    $finance = buatPengguna(Peran::FINANCE);

    $this->actingAs($finance)->get('/akuntansi/coa')->assertOk()->assertSee('COA dan Periode');
    $this->actingAs($finance)->get('/akuntansi/jurnal')->assertOk()->assertSee('Jurnal');
    $this->actingAs($finance)->get('/akuntansi/kas-bank')->assertOk()->assertSee('Kas-bank dan Hutang');
    $this->actingAs($finance)->get('/laporan')->assertOk()->assertSee('Laporan');
    $this->actingAs($finance)->get('/pembelian/penerimaan')->assertOk()->assertSee('Penerimaan Barang')->assertDontSee('Catat Penerimaan');
    $this->actingAs($finance)->get('/dashboard')->assertOk()->assertSee('Kas-bank dan Hutang')->assertSee('Laporan')->assertSee('Penerimaan Barang');
    $this->actingAs($finance)->get('/admin/pengguna')->assertForbidden();

    Livewire::actingAs($finance)
        ->test(AccountPeriodManager::class)
        ->call('bukaFormAkun')
        ->assertForbidden();
});

it('mengizinkan Manajer Accounting membuka semua menu', function () {
    $manajer = buatPengguna(Peran::MANAJER_AKUNTANSI);

    $this->actingAs($manajer)->get('/dashboard')->assertOk()->assertSee('Audit Log')->assertSee('Kas-bank dan Hutang');

    foreach (['/master/warehouse', '/akuntansi/coa', '/akuntansi/jurnal', '/akuntansi/kas-bank', '/laporan', '/admin/pengguna', '/admin/audit'] as $url) {
        $this->actingAs($manajer)->get($url)->assertOk();
    }
});

it('membatasi menu stok sesuai peran', function () {
    $sales = buatPengguna(Peran::SALES);

    foreach (['/stok', '/stok/transfer', '/stok/waste', '/stok/opname'] as $url) {
        $this->actingAs($sales)->get($url)->assertForbidden();
    }

    $this->actingAs($sales)->get('/dashboard')
        ->assertOk()
        ->assertDontSee('Stok per Batch')
        ->assertDontSee('Transfer Stok')
        ->assertDontSee('Waste')
        ->assertDontSee('Opname');

    $purchasing = buatPengguna(Peran::PURCHASING);
    $this->actingAs($purchasing)->get('/stok')->assertOk()->assertSee('Stok per batch');
    $this->actingAs($purchasing)->get('/stok/transfer')->assertForbidden();
    $this->actingAs($purchasing)->get('/stok/waste')->assertForbidden();
    $this->actingAs($purchasing)->get('/stok/opname')->assertForbidden();
    $this->actingAs($purchasing)->get('/dashboard')
        ->assertOk()
        ->assertSee('Supplier')
        ->assertSee('Purchase Order')
        ->assertSee('Purchase List')
        ->assertSee('PO Analysis')
        ->assertSee('PO Posting')
        ->assertSee('Report PO')
        ->assertSee('Report Purchase Aging')
        ->assertSee('Penerimaan Barang')
        ->assertDontSee('Stok per Batch')
        ->assertDontSee('Transfer Stok');

    $inventory = buatPengguna(Peran::INVENTORY);
    foreach (['/stok', '/stok/transfer', '/stok/waste', '/stok/opname'] as $url) {
        $this->actingAs($inventory)->get($url)->assertOk();
    }
    $this->actingAs($inventory)->get('/dashboard')
        ->assertOk()
        ->assertSee('Warehouse')
        ->assertSee('Measurement')
        ->assertSee('Inventory')
        ->assertSee('Stock Opname')
        ->assertSee('Stock Opname Posting')
        ->assertSee('Stock Opname List')
        ->assertSee('Penerimaan Barang')
        ->assertDontSee('Transfer Stok')
        ->assertDontSee('Waste')
        ->assertDontSee('Resep dan BOM')
        ->assertDontSee('Purchase Order');

    $this->actingAs($inventory)->get('/master/measurement')->assertOk()->assertSee('Measurement');
    foreach (['/stok/opname-posting', '/stok/opname-list'] as $url) {
        $this->actingAs($inventory)->get($url)->assertOk();
    }

    $this->actingAs($purchasing)->get('/pembelian/purchase-list')->assertOk()->assertSee('Purchase List');
    $this->actingAs($purchasing)->get('/pembelian/penerimaan')->assertOk()->assertSee('Penerimaan Barang')->assertDontSee('Catat Penerimaan');
    foreach (['/pembelian/po-analysis', '/pembelian/po-posting', '/pembelian/report-po', '/pembelian/purchase-aging'] as $url) {
        $this->actingAs($purchasing)->get($url)->assertOk();
    }

    $this->actingAs($inventory)->get('/pembelian/purchase-list')->assertForbidden();
    $this->actingAs($inventory)->get('/pembelian/po-analysis')->assertForbidden();
    $this->actingAs($inventory)->get('/pembelian/report-po')->assertForbidden();
    $this->actingAs($inventory)->get('/pembelian/purchase-aging')->assertForbidden();
    $this->actingAs($inventory)->get('/pembelian/po-posting')->assertForbidden();

    $this->actingAs($sales)->get('/master/measurement')->assertForbidden();
    $this->actingAs($sales)->get('/pembelian/purchase-list')->assertForbidden();
    $this->actingAs($sales)->get('/pembelian/po-analysis')->assertForbidden();

    $manajer = buatPengguna(Peran::MANAJER_AKUNTANSI);
    $this->actingAs($manajer)->get('/stok/opname')->assertOk()->assertSee('Opname');
    $this->actingAs($manajer)->get('/stok')->assertForbidden();
    $this->actingAs($manajer)->get('/stok/transfer')->assertForbidden();
    $this->actingAs($manajer)->get('/stok/waste')->assertForbidden();
    $this->actingAs($manajer)->get('/dashboard')
        ->assertOk()
        ->assertSee('Opname')
        ->assertDontSee('Stok per Batch');
});

it('membatasi menu resep dan penjualan sesuai peran', function () {
    $sales = buatPengguna(Peran::SALES);
    $this->actingAs($sales)->get('/resep')->assertForbidden();
    $this->actingAs($sales)->get('/penjualan')->assertOk()->assertSee('Penjualan');
    $this->actingAs($sales)->get('/dashboard')
        ->assertOk()
        ->assertDontSee('Resep dan BOM')
        ->assertDontSee('Menu aktif');

    $inventory = buatPengguna(Peran::INVENTORY);
    $this->actingAs($inventory)->get('/resep')->assertOk()->assertSee('Resep dan BOM')->assertSee('Tambah Menu');
    $this->actingAs($inventory)->get('/penjualan')->assertOk()->assertSee('Penjualan');
    $this->actingAs($inventory)->get('/dashboard')->assertOk()->assertDontSee('Resep dan BOM');

    foreach ([Peran::PURCHASING, Peran::FINANCE, Peran::MANAJER_AKUNTANSI] as $peran) {
        $pengguna = buatPengguna($peran);
        $this->actingAs($pengguna)->get('/resep')->assertForbidden();
        $this->actingAs($pengguna)->get('/penjualan')->assertForbidden();
    }
});

it('menyimpan pemetaan izin per peran lewat seeder', function () {
    $this->seed(RoleSeeder::class);

    $sales = Role::findByName(Peran::SALES->value, 'web');
    expect($sales->hasPermissionTo('penjualan.kelola'))->toBeTrue();
    expect($sales->hasPermissionTo('penjualan.lihat'))->toBeTrue();
    expect($sales->hasPermissionTo('jurnal.lihat'))->toBeFalse();
    expect($sales->hasPermissionTo('stok.lihat'))->toBeFalse();

    $inventory = Role::findByName(Peran::INVENTORY->value, 'web');
    expect($inventory->hasPermissionTo('receipt.kelola'))->toBeTrue();
    expect($inventory->hasPermissionTo('stok.lihat'))->toBeTrue();
    expect($inventory->hasPermissionTo('transfer.kelola'))->toBeTrue();
    expect($inventory->hasPermissionTo('waste.kelola'))->toBeTrue();
    expect($inventory->hasPermissionTo('opname.kelola'))->toBeTrue();
    expect($inventory->hasPermissionTo('resep.kelola'))->toBeTrue();
    expect($inventory->hasPermissionTo('penjualan.approval'))->toBeTrue();
    expect($inventory->hasPermissionTo('measurement.kelola'))->toBeTrue();
    expect($inventory->hasPermissionTo('purchase.kelola'))->toBeFalse();

    $purchasing = Role::findByName(Peran::PURCHASING->value, 'web');
    expect($purchasing->hasPermissionTo('purchase.kelola'))->toBeTrue();
    expect($purchasing->hasPermissionTo('purchase_list.kelola'))->toBeTrue();
    expect($purchasing->hasPermissionTo('laporan.purchase'))->toBeTrue();
    expect($purchasing->hasPermissionTo('receipt.lihat'))->toBeTrue();
    expect($purchasing->hasPermissionTo('receipt.kelola'))->toBeFalse();
    expect($purchasing->hasPermissionTo('stok.lihat'))->toBeTrue();
    expect($purchasing->hasPermissionTo('transfer.kelola'))->toBeFalse();

    $manajer = Role::findByName(Peran::MANAJER_AKUNTANSI->value, 'web');
    expect($manajer->hasPermissionTo('audit.lihat'))->toBeTrue();
    expect($manajer->hasPermissionTo('approval.opname'))->toBeTrue();
    expect(Role::query()->count())->toBe(5);
});
