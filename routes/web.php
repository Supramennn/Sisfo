<?php

use App\Http\Controllers\LaporanUnduhController;
use App\Http\Controllers\LoginController;
use App\Livewire\Admin\AuditLogList;
use App\Livewire\Admin\UserManager;
use App\Livewire\Akuntansi\AccountPeriodManager;
use App\Livewire\Akuntansi\CashbankManager;
use App\Livewire\Akuntansi\JournalManager;
use App\Livewire\Dashboard;
use App\Livewire\Laporan\LaporanManager;
use App\Livewire\Master\ItemManager;
use App\Livewire\Master\SupplierManager;
use App\Livewire\Master\WarehouseManager;
use App\Livewire\Pembelian\GoodsReceiptManager;
use App\Livewire\Pembelian\PurchaseOrderManager;
use App\Livewire\Penjualan\PenjualanManager;
use App\Livewire\Penjualan\ResepManager;
use App\Livewire\Stok\OpnameManager;
use App\Livewire\Stok\StockList;
use App\Livewire\Stok\TransferManager;
use App\Livewire\Stok\WasteManager;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\CashbankAccount;
use App\Models\GoodsReceipt;
use App\Models\Item;
use App\Models\Journal;
use App\Models\Menu;
use App\Models\Opname;
use App\Models\PurchaseOrder;
use App\Models\Sale;
use App\Models\StockBalance;
use App\Models\Supplier;
use App\Models\Transfer;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\Waste;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => auth()->check() ? redirect()->route('dashboard') : redirect()->route('login'));

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:30,1')->name('login.store');
});

Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');

Route::middleware(['auth', 'aktif'])->group(function () {
    Route::get('/dashboard', Dashboard::class)->name('dashboard');

    Route::get('/master/item', ItemManager::class)
        ->middleware('can:viewAny,'.Item::class)->name('items.index');
    Route::get('/master/supplier', SupplierManager::class)
        ->middleware('can:viewAny,'.Supplier::class)->name('suppliers.index');
    Route::get('/master/warehouse', WarehouseManager::class)
        ->middleware('can:viewAny,'.Warehouse::class)->name('warehouses.index');

    Route::get('/pembelian/po', PurchaseOrderManager::class)
        ->middleware('can:viewAny,'.PurchaseOrder::class)->name('pembelian.po');
    Route::get('/pembelian/penerimaan', GoodsReceiptManager::class)
        ->middleware('can:viewAny,'.GoodsReceipt::class)->name('pembelian.penerimaan');

    Route::get('/stok', StockList::class)
        ->middleware('can:viewAny,'.StockBalance::class)->name('stok.index');
    Route::get('/stok/transfer', TransferManager::class)
        ->middleware('can:viewAny,'.Transfer::class)->name('stok.transfer');
    Route::get('/stok/waste', WasteManager::class)
        ->middleware('can:viewAny,'.Waste::class)->name('stok.waste');
    Route::get('/stok/opname', OpnameManager::class)
        ->middleware('can:viewAny,'.Opname::class)->name('stok.opname');

    Route::get('/resep', ResepManager::class)
        ->middleware('can:viewAny,'.Menu::class)->name('resep.index');
    Route::get('/penjualan', PenjualanManager::class)
        ->middleware('can:viewAny,'.Sale::class)->name('penjualan.index');

    Route::get('/akuntansi/coa', AccountPeriodManager::class)
        ->middleware('can:viewAny,'.Account::class)->name('akuntansi.coa');
    Route::get('/akuntansi/jurnal', JournalManager::class)
        ->middleware('can:viewAny,'.Journal::class)->name('akuntansi.jurnal');
    Route::get('/akuntansi/kas-bank', CashbankManager::class)
        ->middleware('can:viewAny,'.CashbankAccount::class)->name('akuntansi.kasbank');

    Route::get('/laporan', LaporanManager::class)
        ->middleware('can:lihat-laporan')->name('laporan.index');
    Route::get('/laporan/unduh/{token}', LaporanUnduhController::class)
        ->middleware('can:lihat-laporan')->where('token', '[A-Za-z0-9\-]+')->name('laporan.unduh');

    Route::get('/admin/pengguna', UserManager::class)
        ->middleware('can:viewAny,'.User::class)->name('admin.users');
    Route::get('/admin/audit', AuditLogList::class)
        ->middleware('can:viewAny,'.AuditLog::class)->name('admin.audit');
});
