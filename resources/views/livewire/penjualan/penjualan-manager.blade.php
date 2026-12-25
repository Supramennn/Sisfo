@use('App\Support\Format')
@use('App\Support\Uang')
@use('App\Enums\StatusSale')

<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="h1">Penjualan</h1>
            <p class="text-sm text-muted mt-1">Catat penjualan menu dan paket. Stok bahan dipotong FEFO sesuai resep.</p>
        </div>
        <div class="flex flex-wrap items-center gap-3">
            @unless($bolehJual)
                <p class="text-sm text-muted">Peran Anda memantau antrean kekurangan stok dan memberi persetujuan.</p>
            @endunless
            @can('viewAny', \App\Models\SaleReturn::class)
                <a href="{{ route('penjualan.koreksi') }}" class="btn-secondary">Koreksi Penjualan</a>
            @endcan
        </div>
    </div>

    @if($receipt)
        <section class="card space-y-4 border-ink" aria-labelledby="judul-bukti">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <h2 id="judul-bukti" class="h2">Bukti Penjualan</h2>
                    <p class="text-sm text-muted mt-1">{{ $receipt->no_sale }} | {{ Format::tanggal($receipt->tgl) }}</p>
                </div>
                <span class="badge {{ $receipt->status->badgeClass() }} self-start">{{ $receipt->status->label() }}</span>
            </div>

            <dl class="grid grid-cols-1 gap-2 text-sm sm:grid-cols-3">
                <div>
                    <dt class="text-muted">Kasir</dt>
                    <dd class="font-medium text-ink">{{ $receipt->user?->nama ?? '-' }}</dd>
                </div>
                <div>
                    <dt class="text-muted">Metode bayar</dt>
                    <dd class="font-medium text-ink">{{ $receipt->metode_bayar->label() }}</dd>
                </div>
                <div>
                    <dt class="text-muted">Total</dt>
                    <dd class="font-semibold text-ink tabular-nums">{{ Format::rupiah($receipt->total) }}</dd>
                </div>
            </dl>

            @if($receipt->status === StatusSale::MENUNGGU_STOK)
                <div class="alert-warning" role="status">
                    Stok bahan belum cukup. Penjualan menunggu persetujuan Inventory sebelum stok dipotong. Bukti tetap dapat dicetak.
                </div>
            @endif

            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col">Menu</th>
                            <th scope="col" class="text-right">Qty</th>
                            <th scope="col" class="text-right">Harga</th>
                            <th scope="col" class="text-right">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($receipt->items as $itemSale)
                            <tr>
                                <td>{{ $itemSale->menu?->nama ?? '-' }}</td>
                                <td class="num">{{ Format::qty($itemSale->qty) }}</td>
                                <td class="num">{{ Format::rupiah($itemSale->harga) }}</td>
                                <td class="num">{{ Format::rupiah(Uang::kali((string) $itemSale->qty, (string) $itemSale->harga)) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <dl class="ml-auto max-w-xs space-y-1 text-sm">
                <div class="flex justify-between gap-4">
                    <dt class="text-muted">Subtotal</dt>
                    <dd class="tabular-nums">{{ Format::rupiah($receipt->subtotal) }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-muted">PB1 {{ $pb1Teks }}%</dt>
                    <dd class="tabular-nums">{{ Format::rupiah($receipt->pb1) }}</dd>
                </div>
                <div class="flex justify-between gap-4 border-t border-border pt-1">
                    <dt class="font-semibold text-ink">Total</dt>
                    <dd class="font-semibold text-ink tabular-nums">{{ Format::rupiah($receipt->total) }}</dd>
                </div>
            </dl>

            <div class="flex flex-wrap gap-3 border-t border-border pt-4">
                <button type="button" onclick="window.print()" class="btn-primary">Cetak Bukti</button>
                <button type="button" wire:click="tutupBukti" class="btn-secondary">Tutup</button>
            </div>
        </section>
    @endif

    @if($bolehJual)
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
            <section class="lg:col-span-2 space-y-4" aria-labelledby="judul-pilih-menu">
                <h2 id="judul-pilih-menu" class="h2">Pilih Menu</h2>

                @if($menusPerJenis->isEmpty())
                    <div class="card text-center py-8">
                        <p class="text-sm text-muted">Belum ada menu aktif. Minta Inventory mengisi menu dan resep terlebih dahulu.</p>
                    </div>
                @else
                    @foreach($menusPerJenis as $jenis => $daftarMenu)
                        <div class="space-y-2">
                            <h3 class="text-sm font-semibold uppercase tracking-wide text-muted">{{ $jenisLabels[$jenis] ?? $jenis }}</h3>
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                @foreach($daftarMenu as $menu)
                                    <button type="button" wire:click="tambahMenu({{ $menu->id_menu }})"
                                            class="card text-left hover:border-accent focus-visible:border-accent transition-colors"
                                            wire:key="menu-jual-{{ $menu->id_menu }}">
                                        <p class="font-semibold text-ink">{{ $menu->nama }}</p>
                                        <p class="text-sm text-muted mt-1 tabular-nums">{{ Format::rupiah($menu->harga_jual) }}</p>
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                @endif
            </section>

            <aside class="card space-y-4 h-fit" aria-labelledby="judul-keranjang">
                <h2 id="judul-keranjang" class="h2">Keranjang</h2>

                @error('penjualan')
                    <div class="alert-error" role="alert">{{ $message }}</div>
                @enderror
                @error('keranjang')
                    <div class="alert-error" role="alert">{{ $message }}</div>
                @enderror

                @if($total['baris'] === [])
                    <p class="text-sm text-muted">Keranjang kosong. Pilih menu di sebelah kiri untuk menambah item.</p>
                @else
                    <ul class="divide-y divide-border border-y border-border">
                        @foreach($total['baris'] as $baris)
                            <li class="py-3 space-y-2" wire:key="keranjang-{{ $baris['menu']->id_menu }}">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <p class="text-sm font-medium text-ink">{{ $baris['menu']->nama }}</p>
                                        <p class="text-xs text-muted">{{ Format::rupiah($baris['harga']) }} / porsi</p>
                                    </div>
                                    <p class="text-sm font-medium text-ink tabular-nums whitespace-nowrap">{{ Format::rupiah($baris['subtotal']) }}</p>
                                </div>
                                <div class="flex items-center gap-2">
                                    <button type="button" wire:click="kurangMenu({{ $baris['menu']->id_menu }})" class="btn-secondary px-3"
                                            aria-label="Kurangi {{ $baris['menu']->nama }}">-</button>
                                    <span class="min-w-8 text-center text-sm font-semibold tabular-nums">{{ Format::qty($baris['qty']) }}</span>
                                    <button type="button" wire:click="tambahMenu({{ $baris['menu']->id_menu }})" class="btn-secondary px-3"
                                            aria-label="Tambah {{ $baris['menu']->nama }}">+</button>
                                    <button type="button" wire:click="hapusMenu({{ $baris['menu']->id_menu }})" class="btn-danger px-3 ml-auto">
                                        Hapus
                                    </button>
                                </div>
                            </li>
                        @endforeach
                    </ul>

                    <dl class="space-y-1 text-sm">
                        <div class="flex justify-between gap-4">
                            <dt class="text-muted">Subtotal</dt>
                            <dd class="tabular-nums">{{ Format::rupiah($total['subtotal']) }}</dd>
                        </div>
                        <div class="flex justify-between gap-4">
                            <dt class="text-muted">PB1 {{ $pb1Teks }}%</dt>
                            <dd class="tabular-nums">{{ Format::rupiah($total['pb1']) }}</dd>
                        </div>
                        <div class="flex justify-between gap-4 border-t border-border pt-1">
                            <dt class="font-semibold text-ink">Total</dt>
                            <dd class="font-semibold text-ink tabular-nums">{{ Format::rupiah($total['total']) }}</dd>
                        </div>
                    </dl>
                @endif

                @if($shortages !== [])
                    <div class="alert-warning space-y-1" role="status">
                        <p class="font-semibold">Stok bahan kurang</p>
                        <ul class="list-disc pl-5 space-y-0.5">
                            @foreach($shortages as $kurang)
                                <li>
                                    {{ $kurang['nama'] }} di {{ $kurang['warehouse'] }}: butuh
                                    {{ Format::qty($kurang['butuh'], $kurang['satuan_beli']) }}, tersedia
                                    {{ Format::qty($kurang['tersedia'], $kurang['satuan_beli']) }}.
                                </li>
                            @endforeach
                        </ul>
                        <p>Penjualan tetap dapat disimpan dan menunggu persetujuan Inventory.</p>
                    </div>
                @endif

                <form wire:submit="simpan"
                      wire:confirm="Simpan penjualan sebesar {{ Format::rupiah($total['total']) }}? Stok bahan dipotong FEFO dan penjualan tidak dapat dihapus."
                      class="space-y-4">
                    <div>
                        <label for="jual-tgl" class="label">Tanggal penjualan</label>
                        <input id="jual-tgl" type="date" wire:model="tgl" class="input" required>
                        @error('tgl') <p class="error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="jual-metode" class="label">Metode bayar</label>
                        <select id="jual-metode" wire:model="metode_bayar" class="input" required>
                            @foreach($metodeOptions as $opsi)
                                <option value="{{ $opsi->value }}">{{ $opsi->label() }}</option>
                            @endforeach
                        </select>
                        @error('metode_bayar') <p class="error">{{ $message }}</p> @enderror
                    </div>

                    <div class="flex flex-wrap gap-3">
                        <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="simpan"
                                @disabled($total['baris'] === [])>
                            <span wire:loading.remove wire:target="simpan">Simpan Penjualan</span>
                            <span wire:loading wire:target="simpan">Menyimpan...</span>
                        </button>
                        @if($total['baris'] !== [])
                            <button type="button" wire:click="kosongkanKeranjang" class="btn-secondary">Kosongkan</button>
                        @endif
                    </div>
                </form>
            </aside>
        </div>
    @endif

    @if($pending->isNotEmpty())
        <section class="space-y-4" aria-labelledby="judul-pending">
            <h2 id="judul-pending" class="h2">Menunggu persetujuan stok</h2>

            @error('approval')
                <div class="alert-error" role="alert">{{ $message }}</div>
            @enderror

            @foreach($pending as $sale)
                <article class="card space-y-3" wire:key="pending-{{ $sale->id_sale }}">
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                        <div>
                            <h3 class="font-semibold text-ink">{{ $sale->no_sale }} | {{ Format::tanggal($sale->tgl) }}</h3>
                            <p class="text-sm text-muted mt-0.5">Dicatat oleh {{ $sale->user?->nama ?? '-' }} | Total {{ Format::rupiah($sale->total) }}</p>
                        </div>
                        <span class="badge {{ $sale->status->badgeClass() }} self-start">{{ $sale->status->label() }}</span>
                    </div>

                    <p class="text-sm text-text">
                        @foreach($sale->items as $itemSale)
                            {{ $itemSale->menu?->nama ?? '-' }} x {{ Format::qty($itemSale->qty) }}@if(! $loop->last), @endif
                        @endforeach
                    </p>

                    @if(($pendingKurang[$sale->id_sale] ?? []) !== [])
                        <div class="alert-warning">
                            <p class="font-semibold">Stok belum cukup</p>
                            <ul class="list-disc pl-5 mt-1 space-y-0.5">
                                @foreach($pendingKurang[$sale->id_sale] as $kurang)
                                    <li>
                                        {{ $kurang['nama'] }} di {{ $kurang['warehouse'] }}: butuh
                                        {{ Format::qty($kurang['butuh'], $kurang['satuan_beli']) }}, tersedia
                                        {{ Format::qty($kurang['tersedia'], $kurang['satuan_beli']) }}.
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    @can('setujuiStok', $sale)
                        <div class="flex flex-wrap gap-3">
                            <button type="button" wire:click="setujui({{ $sale->id_sale }})"
                                    wire:confirm="Setujui {{ $sale->no_sale }}? Stok bahan akan dipotong FEFO dan penjualan selesai."
                                    class="btn-primary" wire:loading.attr="disabled" wire:target="setujui">
                                Setujui Stok
                            </button>
                            <button type="button" wire:click="tolak({{ $sale->id_sale }})"
                                    wire:confirm="Tolak {{ $sale->no_sale }}? Penjualan dibatalkan dan stok tidak berubah."
                                    class="btn-danger" wire:loading.attr="disabled" wire:target="tolak">
                                Tolak
                            </button>
                        </div>
                    @else
                        <p class="text-sm text-muted">Menunggu persetujuan Inventory sebelum stok dipotong.</p>
                    @endcan
                </article>
            @endforeach
        </section>
    @endif

    <section class="space-y-4" aria-labelledby="judul-riwayat">
        <h2 id="judul-riwayat" class="h2">Riwayat Penjualan</h2>

        @if($sales->isEmpty())
            <div class="card text-center py-8">
                <p class="text-sm text-muted">Belum ada penjualan tercatat.</p>
            </div>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col">No. Penjualan</th>
                            <th scope="col">Tanggal</th>
                            <th scope="col">Kasir</th>
                            <th scope="col">Menu</th>
                            <th scope="col" class="text-right">Subtotal</th>
                            <th scope="col" class="text-right">PB1</th>
                            <th scope="col" class="text-right">Total</th>
                            <th scope="col">Metode</th>
                            <th scope="col">Status</th>
                            <th scope="col" class="text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($sales as $sale)
                            <tr wire:key="sale-{{ $sale->id_sale }}">
                                <td class="font-medium text-ink whitespace-nowrap">{{ $sale->no_sale }}</td>
                                <td class="whitespace-nowrap">{{ Format::tanggal($sale->tgl) }}</td>
                                <td>{{ $sale->user?->nama ?? '-' }}</td>
                                <td class="min-w-48">
                                    @foreach($sale->items as $itemSale)
                                        <p class="text-sm">{{ $itemSale->menu?->nama ?? '-' }} x {{ Format::qty($itemSale->qty) }}</p>
                                    @endforeach
                                </td>
                                <td class="num">{{ Format::rupiah($sale->subtotal) }}</td>
                                <td class="num">{{ Format::rupiah($sale->pb1) }}</td>
                                <td class="num font-medium text-ink">{{ Format::rupiah($sale->total) }}</td>
                                <td>{{ $sale->metode_bayar->label() }}</td>
                                <td><span class="badge {{ $sale->status->badgeClass() }}">{{ $sale->status->label() }}</span></td>
                                <td class="text-right">
                                    <button type="button" wire:click="lihatBukti({{ $sale->id_sale }})" class="btn-secondary px-3">Bukti</button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div>{{ $sales->links() }}</div>
        @endif
    </section>
</div>
