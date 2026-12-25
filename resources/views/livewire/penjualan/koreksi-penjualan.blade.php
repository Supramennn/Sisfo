@use('App\Support\Format')

<div class="space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <h1 class="h1">Koreksi Penjualan</h1>
            <p class="text-sm text-muted mt-1">
                Void penuh atau retur sebagian untuk penjualan berstatus SELESAI. Dokumen penjualan asli tidak diubah;
                stok dikembalikan ke batch asal dan jurnal dibalik sebagai dokumen koreksi bertanggal hari ini.
            </p>
            <p class="text-sm text-muted mt-1">
                Sales dapat mengoreksi transaksi hari yang sama. Manajer Accounting dapat mengoreksi transaksi tanggal lama.
            </p>
        </div>
        @can('viewAny', \App\Models\Sale::class)
            <a href="{{ route('penjualan.index') }}" class="btn-secondary shrink-0">Kembali ke Penjualan</a>
        @endcan
    </div>

    <section class="card space-y-4" aria-labelledby="judul-filter">
        <h2 id="judul-filter" class="h2">Filter Penjualan</h2>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div>
                <label for="koreksi-dari" class="label">Dari tanggal</label>
                <input id="koreksi-dari" type="date" wire:model.live="dari" class="input">
            </div>
            <div>
                <label for="koreksi-sampai" class="label">Sampai tanggal</label>
                <input id="koreksi-sampai" type="date" wire:model.live="sampai" class="input">
            </div>
            <div>
                <label for="koreksi-cari" class="label">Cari no. penjualan</label>
                <input id="koreksi-cari" type="search" wire:model.live.debounce.400ms="cari" class="input" placeholder="SL-0001">
            </div>
        </div>
    </section>

    @if($saleAktif)
        <section class="card space-y-4 border-ink" aria-labelledby="judul-koreksi-aktif">
            <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <h2 id="judul-koreksi-aktif" class="h2">Koreksi {{ $saleAktif->no_sale }}</h2>
                    <p class="text-sm text-muted mt-1">
                        {{ Format::tanggal($saleAktif->tgl) }} | Kasir {{ $saleAktif->user?->nama ?? '-' }} |
                        Total {{ Format::rupiah($saleAktif->total) }}
                    </p>
                </div>
                <button type="button" wire:click="tutupKoreksi" class="btn-secondary shrink-0">Tutup Panel</button>
            </div>

            <div class="flex flex-wrap gap-3" role="group" aria-label="Jenis koreksi">
                <button type="button" wire:click="pilihJenis('RETUR')"
                        class="{{ $jenis === 'RETUR' ? 'btn-primary' : 'btn-secondary' }}"
                        aria-pressed="{{ $jenis === 'RETUR' ? 'true' : 'false' }}">
                    Retur Sebagian
                </button>
                <button type="button" wire:click="pilihJenis('VOID')"
                        class="{{ $jenis === 'VOID' ? 'btn-danger' : 'btn-secondary' }}"
                        aria-pressed="{{ $jenis === 'VOID' ? 'true' : 'false' }}"
                        @disabled($saleAktif->returns->isNotEmpty())>
                    Void Penuh
                </button>
            </div>

            @if($saleAktif->returns->isNotEmpty())
                <p class="text-sm text-muted">Void penuh hanya dapat dilakukan bila penjualan belum memiliki retur. Gunakan retur untuk sisa qty.</p>
            @endif

            @error('koreksi')
                <div class="alert-error" role="alert">{{ $message }}</div>
            @enderror

            @if($jenis === 'VOID')
                <div class="alert-warning" role="status">
                    Void penuh membatalkan seluruh penjualan {{ $saleAktif->no_sale }}: seluruh stok dikembalikan ke batch asal,
                    pendapatan, PB1, dan HPP dibalik lewat jurnal koreksi.
                </div>
            @else
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr>
                                <th scope="col">Menu</th>
                                <th scope="col" class="text-right">Qty Terjual</th>
                                <th scope="col" class="text-right">Sisa Dapat Diretur</th>
                                <th scope="col" class="text-right">Qty Retur</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($saleAktif->items as $saleItem)
                                @php($sisa = $sisaAktif[$saleItem->id_sale_item] ?? '0.000')
                                <tr wire:key="retur-item-{{ $saleItem->id_sale_item }}">
                                    <td class="font-medium text-ink">{{ $saleItem->menu?->nama ?? '-' }}</td>
                                    <td class="num">{{ Format::qty($saleItem->qty) }}</td>
                                    <td class="num">{{ Format::qty($sisa) }}</td>
                                    <td class="text-right">
                                        <label class="sr-only" for="qty-retur-{{ $saleItem->id_sale_item }}">
                                            Qty retur {{ $saleItem->menu?->nama ?? 'item' }}
                                        </label>
                                        <input id="qty-retur-{{ $saleItem->id_sale_item }}"
                                               type="number" min="0" step="0.001" max="{{ $sisa }}"
                                               wire:model="qtyRetur.{{ $saleItem->id_sale_item }}"
                                               class="input w-32 text-right tabular-nums">
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <div>
                <label for="koreksi-alasan" class="label">Alasan koreksi (wajib)</label>
                <textarea id="koreksi-alasan" wire:model="alasan" class="input" rows="3" maxlength="255" required
                          placeholder="Contoh: pesanan dibatalkan pelanggan, salah input qty"></textarea>
                @error('alasan') <p class="error">{{ $message }}</p> @enderror
            </div>

            <div class="flex flex-wrap gap-3 border-t border-border pt-4">
                @if($jenis === 'VOID')
                    <button type="button" wire:click="simpanVoid"
                            wire:confirm="Void penjualan {{ $saleAktif->no_sale }}? Stok kembali ke batch asal dan jurnal dibalik."
                            class="btn-danger" wire:loading.attr="disabled" wire:target="simpanVoid">
                        Simpan Void Penuh
                    </button>
                @else
                    <button type="button" wire:click="simpanRetur"
                            wire:confirm="Simpan retur sebagian untuk {{ $saleAktif->no_sale }}? Stok kembali ke batch asal dan jurnal dibalik."
                            class="btn-primary" wire:loading.attr="disabled" wire:target="simpanRetur">
                        Simpan Retur
                    </button>
                @endif
                <button type="button" wire:click="tutupKoreksi" class="btn-secondary">Batal</button>
            </div>
        </section>
    @endif

    <section class="space-y-4" aria-labelledby="judul-daftar-sale">
        <h2 id="judul-daftar-sale" class="h2">Penjualan Selesai</h2>

        @if($sales->isEmpty())
            <div class="card text-center py-8">
                <p class="text-sm text-muted">Tidak ada penjualan selesai pada rentang tanggal ini.</p>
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
                            <th scope="col" class="text-right">Total</th>
                            <th scope="col">Status Koreksi</th>
                            <th scope="col" class="text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($sales as $sale)
                            @php($status = $statusKoreksi[$sale->id_sale] ?? 'NORMAL')
                            <tr wire:key="sale-koreksi-{{ $sale->id_sale }}">
                                <td class="font-medium text-ink whitespace-nowrap">{{ $sale->no_sale }}</td>
                                <td class="whitespace-nowrap">{{ Format::tanggal($sale->tgl) }}</td>
                                <td>{{ $sale->user?->nama ?? '-' }}</td>
                                <td class="min-w-48">
                                    @foreach($sale->items as $saleItem)
                                        @php($sisa = $sisaQty[$sale->id_sale][$saleItem->id_sale_item] ?? '0.000')
                                        <p class="text-sm">
                                            {{ $saleItem->menu?->nama ?? '-' }} x {{ Format::qty($saleItem->qty) }}
                                            @if($status === 'DIRETUR')
                                                <span class="text-muted">(sisa {{ Format::qty($sisa) }})</span>
                                            @endif
                                        </p>
                                    @endforeach
                                </td>
                                <td class="num font-medium text-ink">{{ Format::rupiah($sale->total) }}</td>
                                <td>
                                    @if($status === 'VOID')
                                        <span class="badge badge-danger">Void</span>
                                    @elseif($status === 'DIRETUR')
                                        <span class="badge badge-warning">Retur sebagian</span>
                                    @else
                                        <span class="badge badge-success">Belum dikoreksi</span>
                                    @endif
                                </td>
                                <td class="text-right">
                                    @if($status === 'VOID')
                                        <span class="text-sm text-muted">Sudah void</span>
                                    @elseif($semuaHabis[$sale->id_sale] ?? false)
                                        <span class="text-sm text-muted">Semua item diretur</span>
                                    @else
                                        @can('koreksi', $sale)
                                            <button type="button" wire:click="bukaKoreksi({{ $sale->id_sale }})" class="btn-secondary px-3">
                                                Koreksi
                                            </button>
                                        @else
                                            <span class="text-sm text-muted">Hanya hari ini / Manajer</span>
                                        @endcan
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div>{{ $sales->links() }}</div>
        @endif
    </section>

    <section class="space-y-4" aria-labelledby="judul-riwayat-koreksi">
        <h2 id="judul-riwayat-koreksi" class="h2">Riwayat Koreksi</h2>

        @if($riwayat->isEmpty())
            <div class="card text-center py-8">
                <p class="text-sm text-muted">Belum ada dokumen koreksi pada rentang tanggal ini.</p>
            </div>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col">No. Retur</th>
                            <th scope="col">Tanggal</th>
                            <th scope="col">No. Penjualan</th>
                            <th scope="col">Jenis</th>
                            <th scope="col">Alasan</th>
                            <th scope="col" class="text-right">Subtotal</th>
                            <th scope="col" class="text-right">PB1</th>
                            <th scope="col" class="text-right">Total</th>
                            <th scope="col">Pengguna</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($riwayat as $retur)
                            <tr wire:key="riwayat-{{ $retur->id_sale_return }}">
                                <td class="font-medium text-ink whitespace-nowrap">{{ $retur->no_retur }}</td>
                                <td class="whitespace-nowrap">{{ Format::tanggal($retur->tgl) }}</td>
                                <td class="whitespace-nowrap">{{ $retur->sale?->no_sale ?? '-' }}</td>
                                <td><span class="badge {{ $retur->jenis->badgeClass() }}">{{ $retur->jenis->label() }}</span></td>
                                <td class="min-w-48">{{ $retur->alasan }}</td>
                                <td class="num">{{ Format::rupiah($retur->subtotal) }}</td>
                                <td class="num">{{ Format::rupiah($retur->pb1) }}</td>
                                <td class="num font-medium text-ink">{{ Format::rupiah($retur->total) }}</td>
                                <td>{{ $retur->user?->nama ?? '-' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</div>
