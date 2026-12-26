<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'SENJU Omakase')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen bg-surface-alt text-text" x-data="{ sidebarOpen: false }">
    <a href="#konten" class="sr-only focus:not-sr-only focus:absolute focus:z-50 focus:top-2 focus:left-2 focus:bg-surface focus:text-ink focus:px-4 focus:py-2 focus:rounded-md focus:border focus:border-ink">
        Lewati ke konten
    </a>

    <div class="min-h-screen lg:flex">
        <div x-show="sidebarOpen" x-cloak @click="sidebarOpen = false" class="fixed inset-0 bg-ink/50 z-30 lg:hidden" aria-hidden="true"></div>

        <aside class="fixed inset-y-0 left-0 z-40 w-64 bg-ink text-white flex flex-col transition-transform duration-150 lg:static lg:translate-x-0"
               :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'" aria-label="Navigasi utama">
            <div class="h-16 px-4 flex items-center justify-between border-b border-white/15">
                <div>
                    <p class="font-semibold text-white leading-tight">SENJU Omakase</p>
                    <p class="text-xs text-white/70">Inventory dan Akuntansi</p>
                </div>
                <button type="button" class="lg:hidden min-h-11 min-w-11 inline-flex items-center justify-center rounded-md text-white focus-visible:outline-white"
                        @click="sidebarOpen = false" aria-label="Tutup menu">Tutup</button>
            </div>

            <nav class="flex-1 overflow-y-auto py-4 px-2 space-y-1 text-sm">
                <a href="{{ route('dashboard') }}"
                   class="flex items-center min-h-11 px-3 rounded-md {{ request()->routeIs('dashboard') ? 'bg-white/15 text-white font-semibold' : 'text-white/80 hover:bg-white/10 hover:text-white' }} focus-visible:outline-white">
                    Dashboard
                </a>
                <a href="{{ route('profil.index') }}"
                   class="flex items-center min-h-11 px-3 rounded-md {{ request()->routeIs('profil.index') ? 'bg-white/15 text-white font-semibold' : 'text-white/80 hover:bg-white/10 hover:text-white' }} focus-visible:outline-white">
                    Profil
                </a>

                @if(auth()->user()->hasRole(\App\Enums\Peran::PURCHASING))
                    <p class="px-3 pt-4 pb-1 text-xs font-semibold uppercase tracking-wide text-white/55">Purchasing</p>
                    @can('viewAny', \App\Models\Supplier::class)
                        <a href="{{ route('suppliers.index') }}" class="flex items-center min-h-11 px-3 rounded-md {{ request()->routeIs('suppliers.index') ? 'bg-white/15 text-white font-semibold' : 'text-white/80 hover:bg-white/10 hover:text-white' }} focus-visible:outline-white">Supplier</a>
                    @endcan
                    @can('viewAny', \App\Models\PurchaseOrder::class)
                        <a href="{{ route('pembelian.po') }}" class="flex items-center min-h-11 px-3 rounded-md {{ request()->routeIs('pembelian.po') ? 'bg-white/15 text-white font-semibold' : 'text-white/80 hover:bg-white/10 hover:text-white' }} focus-visible:outline-white">Purchase Order</a>
                    @endcan
                    @can('viewAny', \App\Models\PurchaseList::class)
                        <a href="{{ route('pembelian.purchase-list') }}" class="flex items-center min-h-11 px-3 rounded-md {{ request()->routeIs('pembelian.purchase-list') ? 'bg-white/15 text-white font-semibold' : 'text-white/80 hover:bg-white/10 hover:text-white' }} focus-visible:outline-white">Purchase List</a>
                    @endcan
                    @can('viewAny', \App\Models\GoodsReceipt::class)
                        <a href="{{ route('pembelian.penerimaan') }}" class="flex items-center min-h-11 px-3 rounded-md {{ request()->routeIs('pembelian.penerimaan') ? 'bg-white/15 text-white font-semibold' : 'text-white/80 hover:bg-white/10 hover:text-white' }} focus-visible:outline-white">Penerimaan Barang</a>
                    @endcan
                    @can('lihat-laporan-pembelian')
                        <a href="{{ route('pembelian.po-analysis') }}" class="flex items-center min-h-11 px-3 rounded-md {{ request()->routeIs('pembelian.po-analysis') ? 'bg-white/15 text-white font-semibold' : 'text-white/80 hover:bg-white/10 hover:text-white' }} focus-visible:outline-white">PO Analysis</a>
                        <a href="{{ route('pembelian.po-posting') }}" class="flex items-center min-h-11 px-3 rounded-md {{ request()->routeIs('pembelian.po-posting') ? 'bg-white/15 text-white font-semibold' : 'text-white/80 hover:bg-white/10 hover:text-white' }} focus-visible:outline-white">PO Posting</a>
                        <a href="{{ route('pembelian.report-po') }}" class="flex items-center min-h-11 px-3 rounded-md {{ request()->routeIs('pembelian.report-po') ? 'bg-white/15 text-white font-semibold' : 'text-white/80 hover:bg-white/10 hover:text-white' }} focus-visible:outline-white">Report PO</a>
                        <a href="{{ route('pembelian.purchase-aging') }}" class="flex items-center min-h-11 px-3 rounded-md {{ request()->routeIs('pembelian.purchase-aging') ? 'bg-white/15 text-white font-semibold' : 'text-white/80 hover:bg-white/10 hover:text-white' }} focus-visible:outline-white">Report Purchase Aging</a>
                    @endcan
                @elseif(auth()->user()->hasRole(\App\Enums\Peran::INVENTORY))
                    <p class="px-3 pt-4 pb-1 text-xs font-semibold uppercase tracking-wide text-white/55">Inventory</p>
                    @can('viewAny', \App\Models\Warehouse::class)
                        <a href="{{ route('warehouses.index') }}" class="flex items-center min-h-11 px-3 rounded-md {{ request()->routeIs('warehouses.index') ? 'bg-white/15 text-white font-semibold' : 'text-white/80 hover:bg-white/10 hover:text-white' }} focus-visible:outline-white">Warehouse</a>
                    @endcan
                    @can('viewAny', \App\Models\Measurement::class)
                        <a href="{{ route('measurements.index') }}" class="flex items-center min-h-11 px-3 rounded-md {{ request()->routeIs('measurements.index') ? 'bg-white/15 text-white font-semibold' : 'text-white/80 hover:bg-white/10 hover:text-white' }} focus-visible:outline-white">Measurement</a>
                    @endcan
                    @can('viewAny', \App\Models\GoodsReceipt::class)
                        <a href="{{ route('pembelian.penerimaan') }}" class="flex items-center min-h-11 px-3 rounded-md {{ request()->routeIs('pembelian.penerimaan') ? 'bg-white/15 text-white font-semibold' : 'text-white/80 hover:bg-white/10 hover:text-white' }} focus-visible:outline-white">Penerimaan Barang</a>
                    @endcan
                    @can('viewAny', \App\Models\StockBalance::class)
                        <a href="{{ route('stok.index') }}" class="flex items-center min-h-11 px-3 rounded-md {{ request()->routeIs('stok.index') ? 'bg-white/15 text-white font-semibold' : 'text-white/80 hover:bg-white/10 hover:text-white' }} focus-visible:outline-white">Inventory</a>
                    @endcan
                    @can('viewAny', \App\Models\Opname::class)
                        <a href="{{ route('stok.opname') }}" class="flex items-center min-h-11 px-3 rounded-md {{ request()->routeIs('stok.opname') ? 'bg-white/15 text-white font-semibold' : 'text-white/80 hover:bg-white/10 hover:text-white' }} focus-visible:outline-white">Stock Opname</a>
                        <a href="{{ route('stok.opname-posting') }}" class="flex items-center min-h-11 px-3 rounded-md {{ request()->routeIs('stok.opname-posting') ? 'bg-white/15 text-white font-semibold' : 'text-white/80 hover:bg-white/10 hover:text-white' }} focus-visible:outline-white">Stock Opname Posting</a>
                        <a href="{{ route('stok.opname-list') }}" class="flex items-center min-h-11 px-3 rounded-md {{ request()->routeIs('stok.opname-list') ? 'bg-white/15 text-white font-semibold' : 'text-white/80 hover:bg-white/10 hover:text-white' }} focus-visible:outline-white">Stock Opname List</a>
                    @endcan
                @else

                @can('viewAny', \App\Models\Item::class)
                    <p class="px-3 pt-4 pb-1 text-xs font-semibold uppercase tracking-wide text-white/55">Master Data</p>
                @endcan
                @can('viewAny', \App\Models\Item::class)
                    <a href="{{ route('items.index') }}"
                       class="flex items-center min-h-11 px-3 rounded-md {{ request()->routeIs('items.index') ? 'bg-white/15 text-white font-semibold' : 'text-white/80 hover:bg-white/10 hover:text-white' }} focus-visible:outline-white">
                        Item
                    </a>
                @endcan
                @can('viewAny', \App\Models\Supplier::class)
                    <a href="{{ route('suppliers.index') }}"
                       class="flex items-center min-h-11 px-3 rounded-md {{ request()->routeIs('suppliers.index') ? 'bg-white/15 text-white font-semibold' : 'text-white/80 hover:bg-white/10 hover:text-white' }} focus-visible:outline-white">
                        Supplier
                    </a>
                @endcan
                @can('viewAny', \App\Models\Warehouse::class)
                    <a href="{{ route('warehouses.index') }}"
                       class="flex items-center min-h-11 px-3 rounded-md {{ request()->routeIs('warehouses.index') ? 'bg-white/15 text-white font-semibold' : 'text-white/80 hover:bg-white/10 hover:text-white' }} focus-visible:outline-white">
                        Lokasi Simpan
                    </a>
                @endcan

                @can('viewAny', \App\Models\PurchaseOrder::class)
                    <p class="px-3 pt-4 pb-1 text-xs font-semibold uppercase tracking-wide text-white/55">Pembelian</p>
                @endcan
                @can('viewAny', \App\Models\PurchaseOrder::class)
                    <a href="{{ route('pembelian.po') }}"
                       class="flex items-center min-h-11 px-3 rounded-md {{ request()->routeIs('pembelian.po') ? 'bg-white/15 text-white font-semibold' : 'text-white/80 hover:bg-white/10 hover:text-white' }} focus-visible:outline-white">
                        Purchase Order
                    </a>
                @endcan
                @can('viewAny', \App\Models\GoodsReceipt::class)
                    <a href="{{ route('pembelian.penerimaan') }}"
                       class="flex items-center min-h-11 px-3 rounded-md {{ request()->routeIs('pembelian.penerimaan') ? 'bg-white/15 text-white font-semibold' : 'text-white/80 hover:bg-white/10 hover:text-white' }} focus-visible:outline-white">
                        Penerimaan Barang
                    </a>
                @endcan

                @php
                    $bolehMenuStok = auth()->user()->can('viewAny', \App\Models\StockBalance::class)
                        || auth()->user()->can('viewAny', \App\Models\Transfer::class)
                        || auth()->user()->can('viewAny', \App\Models\Waste::class)
                        || auth()->user()->can('viewAny', \App\Models\Opname::class);
                @endphp
                @if($bolehMenuStok)
                    <p class="px-3 pt-4 pb-1 text-xs font-semibold uppercase tracking-wide text-white/55">Stok</p>
                @endif
                @can('viewAny', \App\Models\StockBalance::class)
                    <a href="{{ route('stok.index') }}"
                       class="flex items-center min-h-11 px-3 rounded-md {{ request()->routeIs('stok.index') ? 'bg-white/15 text-white font-semibold' : 'text-white/80 hover:bg-white/10 hover:text-white' }} focus-visible:outline-white">
                        Stok per Batch
                    </a>
                @endcan
                @can('viewAny', \App\Models\Transfer::class)
                    <a href="{{ route('stok.transfer') }}"
                       class="flex items-center min-h-11 px-3 rounded-md {{ request()->routeIs('stok.transfer') ? 'bg-white/15 text-white font-semibold' : 'text-white/80 hover:bg-white/10 hover:text-white' }} focus-visible:outline-white">
                        Transfer Stok
                    </a>
                @endcan
                @can('viewAny', \App\Models\Waste::class)
                    <a href="{{ route('stok.waste') }}"
                       class="flex items-center min-h-11 px-3 rounded-md {{ request()->routeIs('stok.waste') ? 'bg-white/15 text-white font-semibold' : 'text-white/80 hover:bg-white/10 hover:text-white' }} focus-visible:outline-white">
                        Waste
                    </a>
                @endcan
                @can('viewAny', \App\Models\Opname::class)
                    <a href="{{ route('stok.opname') }}"
                       class="flex items-center min-h-11 px-3 rounded-md {{ request()->routeIs('stok.opname') ? 'bg-white/15 text-white font-semibold' : 'text-white/80 hover:bg-white/10 hover:text-white' }} focus-visible:outline-white">
                        Opname
                    </a>
                @endcan

                @php
                    $bolehMenuPenjualan = auth()->user()->can('viewAny', \App\Models\Menu::class)
                        || auth()->user()->can('viewAny', \App\Models\Sale::class)
                        || auth()->user()->can('viewAny', \App\Models\SaleReturn::class);
                @endphp
                @if($bolehMenuPenjualan)
                    <p class="px-3 pt-4 pb-1 text-xs font-semibold uppercase tracking-wide text-white/55">Penjualan</p>
                @endif
                @can('viewAny', \App\Models\Menu::class)
                    <a href="{{ route('resep.index') }}"
                       class="flex items-center min-h-11 px-3 rounded-md {{ request()->routeIs('resep.index') ? 'bg-white/15 text-white font-semibold' : 'text-white/80 hover:bg-white/10 hover:text-white' }} focus-visible:outline-white">
                        Resep dan BOM
                    </a>
                @endcan
                @can('viewAny', \App\Models\Sale::class)
                    <a href="{{ route('penjualan.index') }}"
                       class="flex items-center min-h-11 px-3 rounded-md {{ request()->routeIs('penjualan.index') ? 'bg-white/15 text-white font-semibold' : 'text-white/80 hover:bg-white/10 hover:text-white' }} focus-visible:outline-white">
                        Penjualan
                    </a>
                @endcan
                @can('viewAny', \App\Models\SaleReturn::class)
                    <a href="{{ route('penjualan.koreksi') }}"
                       class="flex items-center min-h-11 px-3 rounded-md {{ request()->routeIs('penjualan.koreksi') ? 'bg-white/15 text-white font-semibold' : 'text-white/80 hover:bg-white/10 hover:text-white' }} focus-visible:outline-white">
                        Koreksi Penjualan
                    </a>
                @endcan

                @if(auth()->user()->hasAnyRole([\App\Enums\Peran::FINANCE, \App\Enums\Peran::MANAJER_AKUNTANSI]))
                    <p class="px-3 pt-4 pb-1 text-xs font-semibold uppercase tracking-wide text-white/55">Akuntansi</p>
                @endif
                @can('viewAny', \App\Models\Account::class)
                    <a href="{{ route('akuntansi.coa') }}"
                       class="flex items-center min-h-11 px-3 rounded-md {{ request()->routeIs('akuntansi.coa') ? 'bg-white/15 text-white font-semibold' : 'text-white/80 hover:bg-white/10 hover:text-white' }} focus-visible:outline-white">
                        COA dan Periode
                    </a>
                @endcan
                @can('viewAny', \App\Models\Journal::class)
                    <a href="{{ route('akuntansi.jurnal') }}"
                       class="flex items-center min-h-11 px-3 rounded-md {{ request()->routeIs('akuntansi.jurnal') ? 'bg-white/15 text-white font-semibold' : 'text-white/80 hover:bg-white/10 hover:text-white' }} focus-visible:outline-white">
                        Jurnal
                    </a>
                @endcan
                @can('viewAny', \App\Models\CashbankAccount::class)
                    <a href="{{ route('akuntansi.kasbank') }}"
                       class="flex items-center min-h-11 px-3 rounded-md {{ request()->routeIs('akuntansi.kasbank') ? 'bg-white/15 text-white font-semibold' : 'text-white/80 hover:bg-white/10 hover:text-white' }} focus-visible:outline-white">
                        Kas-bank dan Hutang
                    </a>
                @endcan
                @can('lihat-laporan')
                    <a href="{{ route('laporan.index') }}"
                       class="flex items-center min-h-11 px-3 rounded-md {{ request()->routeIs('laporan.index') ? 'bg-white/15 text-white font-semibold' : 'text-white/80 hover:bg-white/10 hover:text-white' }} focus-visible:outline-white">
                        Laporan
                    </a>
                @endcan

                @can('viewAny', \App\Models\User::class)
                    <p class="px-3 pt-4 pb-1 text-xs font-semibold uppercase tracking-wide text-white/55">Administrasi</p>
                    <a href="{{ route('admin.users') }}"
                       class="flex items-center min-h-11 px-3 rounded-md {{ request()->routeIs('admin.users') ? 'bg-white/15 text-white font-semibold' : 'text-white/80 hover:bg-white/10 hover:text-white' }} focus-visible:outline-white">
                        Pengguna
                    </a>
                @endcan
                @can('viewAny', \App\Models\AuditLog::class)
                    <a href="{{ route('admin.audit') }}"
                       class="flex items-center min-h-11 px-3 rounded-md {{ request()->routeIs('admin.audit') ? 'bg-white/15 text-white font-semibold' : 'text-white/80 hover:bg-white/10 hover:text-white' }} focus-visible:outline-white">
                        Audit Log
                    </a>
                @endcan
                @endif
            </nav>
        </aside>

        <div class="flex-1 min-w-0 flex flex-col">
            <header class="h-16 bg-surface border-b border-border flex items-center justify-between gap-2 sm:gap-4 px-4 lg:px-8">
                <button type="button" class="lg:hidden shrink-0 min-h-11 min-w-11 inline-flex items-center justify-center rounded-md border border-muted text-ink"
                        @click="sidebarOpen = true" aria-label="Buka menu">Menu</button>
                <div class="flex-1"></div>
                <div class="flex items-center gap-2 sm:gap-3 text-right min-w-0">
                    <livewire:notifikasi.notifikasi-bell />
                    <a href="{{ route('profil.index') }}" class="leading-tight min-w-0 max-w-28 sm:max-w-none rounded-md hover:underline" title="Buka profil">
                        <p class="text-sm font-semibold text-ink truncate">{{ auth()->user()->nama }}</p>
                        <p class="text-xs text-muted truncate">{{ auth()->user()->role?->nama_role }}</p>
                    </a>
                    <form method="POST" action="{{ route('logout') }}" class="shrink-0">
                        @csrf
                        <button type="submit" class="btn-secondary px-3">Keluar</button>
                    </form>
                </div>
            </header>

            <main id="konten" class="flex-1 w-full max-w-7xl mx-auto p-4 md:p-6 lg:p-8 space-y-6">
                @if(session('status'))
                    <div class="alert-success" role="status">{{ session('status') }}</div>
                @endif
                @hasSection('konten')
                    @yield('konten')
                @else
                    {{ $slot ?? '' }}
                @endif
            </main>
        </div>
    </div>

    @livewireScripts
</body>
</html>
