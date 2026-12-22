@use('App\Support\Format')

<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="h1">Resep dan BOM</h1>
            <p class="text-sm text-muted mt-1">Kelola menu, bahan resep, qty bersih, yield, dan HPP standar per porsi.</p>
        </div>
        @can('create', \App\Models\Menu::class)
            @if(! $formMenuOpen)
                <button type="button" wire:click="bukaFormMenu" class="btn-primary">Tambah Menu</button>
            @endif
        @endcan
    </div>

    @error('menu')
        <div class="alert-error" role="alert">{{ $message }}</div>
    @enderror

    @if($formMenuOpen)
        <form wire:submit="simpanMenu" class="card space-y-5">
            <div class="flex flex-col gap-1">
                <h2 class="h2">{{ $editingMenuId ? 'Ubah Menu' : 'Tambah Menu' }}</h2>
                <p class="text-sm text-muted">Harga jual disimpan sebagai harga acuan penjualan. Menu nonaktif tidak tampil di layar penjualan.</p>
            </div>

            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-4">
                <div class="xl:col-span-2">
                    <label for="menu-nama" class="label">Nama menu</label>
                    <input id="menu-nama" type="text" wire:model="nama" maxlength="120" class="input" required>
                    @error('nama') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="menu-jenis" class="label">Jenis menu</label>
                    <select id="menu-jenis" wire:model="jenis" class="input" required>
                        <option value="">Pilih jenis</option>
                        @foreach($jenisOptions as $opsi)
                            <option value="{{ $opsi->value }}">{{ $opsi->label() }}</option>
                        @endforeach
                    </select>
                    @error('jenis') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="menu-harga" class="label">Harga jual (Rp)</label>
                    <input id="menu-harga" type="text" inputmode="decimal" wire:model="harga_jual" class="input" placeholder="45000" required>
                    @error('harga_jual') <p class="error">{{ $message }}</p> @enderror
                </div>
            </div>

            <label class="inline-flex items-center gap-2 min-h-11 text-sm text-text">
                <input type="checkbox" wire:model="aktif" class="h-5 w-5 rounded border-muted text-accent">
                Menu aktif dan dapat dijual
            </label>

            <div class="flex flex-wrap gap-3 border-t border-border pt-4">
                <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="simpanMenu">
                    <span wire:loading.remove wire:target="simpanMenu">Simpan Menu</span>
                    <span wire:loading wire:target="simpanMenu">Menyimpan...</span>
                </button>
                <button type="button" wire:click="batalMenu" class="btn-secondary">Batal</button>
            </div>
        </form>
    @endif

    @if($detailMenu)
        <section class="card space-y-5" aria-labelledby="judul-resep">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <h2 id="judul-resep" class="h2">Resep {{ $detailMenu->nama }}</h2>
                    <p class="text-sm text-muted mt-1">{{ $detailMenu->jenis->label() }} | Harga jual {{ Format::rupiah($detailMenu->harga_jual) }}</p>
                </div>
                <div class="sm:text-right">
                    <p class="text-xs text-muted">HPP standar per porsi</p>
                    <p class="text-xl font-semibold text-ink tabular-nums">{{ Format::rupiah($totalPreview) }}</p>
                </div>
            </div>

            <p class="text-sm text-muted">
                Bahan kotor = qty bersih ÷ yield. Harga satuan pakai memakai rata-rata tertimbang batch aktif, atau harga beli terakhir bila belum ada batch aktif.
            </p>

            @error('resep')
                <div class="alert-error" role="alert">{{ $message }}</div>
            @enderror

            <form wire:submit="simpanResep" class="space-y-4">
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr>
                                <th scope="col">Bahan</th>
                                <th scope="col">Qty bersih</th>
                                <th scope="col">Yield %</th>
                                <th scope="col" class="text-right">Bahan kotor</th>
                                <th scope="col" class="text-right">Harga satuan pakai</th>
                                <th scope="col" class="text-right">Biaya</th>
                                <th scope="col" class="text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($lines as $index => $line)
                                @php
                                    $itemTerpilih = $itemMap->get((int) ($line['id_item'] ?? 0));
                                    $hasil = $preview[$index] ?? null;
                                @endphp
                                <tr wire:key="resep-baris-{{ $index }}">
                                    <td class="min-w-56">
                                        <label for="resep-item-{{ $index }}" class="sr-only">Bahan baris {{ $index + 1 }}</label>
                                        <select id="resep-item-{{ $index }}" wire:model.live="lines.{{ $index }}.id_item" class="input">
                                            <option value="">Pilih bahan</option>
                                            @foreach($itemsOptions as $item)
                                                <option value="{{ $item->id_item }}">
                                                    {{ $item->kode }} - {{ $item->nama }} ({{ $item->satuan_pakai }})
                                                </option>
                                            @endforeach
                                        </select>
                                        @error("lines.{$index}.id_item") <p class="error">{{ $message }}</p> @enderror
                                    </td>
                                    <td class="min-w-32">
                                        <label for="resep-qty-{{ $index }}" class="sr-only">Qty bersih baris {{ $index + 1 }}</label>
                                        <div class="flex items-center gap-2">
                                            <input id="resep-qty-{{ $index }}" type="text" inputmode="decimal"
                                                   wire:model.live.debounce.400ms="lines.{{ $index }}.qty_bersih" class="input">
                                            <span class="text-xs text-muted whitespace-nowrap">{{ $itemTerpilih?->satuan_pakai ?? '' }}</span>
                                        </div>
                                        @error("lines.{$index}.qty_bersih") <p class="error">{{ $message }}</p> @enderror
                                    </td>
                                    <td class="min-w-28">
                                        <label for="resep-yield-{{ $index }}" class="sr-only">Yield baris {{ $index + 1 }}</label>
                                        <input id="resep-yield-{{ $index }}" type="text" inputmode="decimal"
                                               wire:model.live.debounce.400ms="lines.{{ $index }}.yield_persen" class="input">
                                        @error("lines.{$index}.yield_persen") <p class="error">{{ $message }}</p> @enderror
                                    </td>
                                    <td class="num">
                                        {{ $hasil ? Format::qty($hasil['bahan_kotor_tampil'], $hasil['satuan_pakai']) : '-' }}
                                    </td>
                                    <td class="num">
                                        {{ $hasil ? Format::rupiah($hasil['harga_satuan_pakai']).' / '.$hasil['satuan_pakai'] : '-' }}
                                    </td>
                                    <td class="num font-medium text-ink">
                                        {{ $hasil ? Format::rupiah($hasil['biaya']) : '-' }}
                                    </td>
                                    <td class="text-right">
                                        <button type="button" wire:click="hapusBaris({{ $index }})" class="btn-danger px-3">Hapus</button>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="text-center text-muted py-6">Belum ada bahan pada resep ini. Tambahkan minimal satu bahan.</td>
                                </tr>
                            @endforelse
                        </tbody>
                        @if($lines !== [])
                            <tfoot>
                                <tr>
                                    <th colspan="5" scope="row" class="text-right">Total HPP standar per porsi</th>
                                    <th class="num text-ink">{{ Format::rupiah($totalPreview) }}</th>
                                    <th></th>
                                </tr>
                            </tfoot>
                        @endif
                    </table>
                </div>

                <div class="flex flex-wrap gap-3 border-t border-border pt-4">
                    <button type="button" wire:click="tambahBaris" class="btn-secondary">Tambah Bahan</button>
                    <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="simpanResep">
                        <span wire:loading.remove wire:target="simpanResep">Simpan Resep</span>
                        <span wire:loading wire:target="simpanResep">Menyimpan...</span>
                    </button>
                    <button type="button" wire:click="tutupResep" class="btn-secondary">Tutup</button>
                </div>
            </form>
        </section>
    @endif

    @if($menus->isEmpty())
        <div class="card text-center py-10">
            <p class="text-sm text-muted">Belum ada menu. Tambahkan menu paket, a la carte, atau minuman lalu isi resepnya.</p>
        </div>
    @else
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th scope="col">Menu</th>
                        <th scope="col">Jenis</th>
                        <th scope="col" class="text-right">Harga jual</th>
                        <th scope="col" class="text-right">HPP standar</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($menus as $menu)
                        <tr wire:key="menu-{{ $menu->id_menu }}">
                            <td>
                                <p class="font-medium text-ink">{{ $menu->nama }}</p>
                                <p class="text-xs text-muted">{{ $menu->recipes->count() }} bahan</p>
                            </td>
                            <td><span class="badge {{ $menu->jenis->badgeClass() }}">{{ $menu->jenis->label() }}</span></td>
                            <td class="num">{{ Format::rupiah($menu->harga_jual) }}</td>
                            <td class="num">{{ Format::rupiah($rincianPerMenu[$menu->id_menu]['total_hpp'] ?? '0.00') }}</td>
                            <td>
                                <span class="badge {{ $menu->aktif ? 'badge-success' : 'badge-muted' }}">
                                    {{ $menu->aktif ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </td>
                            <td class="text-right whitespace-nowrap">
                                <button type="button" wire:click="bukaResep({{ $menu->id_menu }})" class="btn-secondary px-3">Atur Resep</button>
                                @can('update', $menu)
                                    <button type="button" wire:click="editMenu({{ $menu->id_menu }})" class="btn-secondary px-3">Ubah</button>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div>{{ $menus->links() }}</div>
    @endif
</div>
