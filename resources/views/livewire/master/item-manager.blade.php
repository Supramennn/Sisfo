@use('App\Support\Format')

<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="h1">Master Item</h1>
            <p class="text-sm text-muted mt-1">Kode, satuan, konversi, umur simpan, dan stok minimum bahan.</p>
        </div>
        @can('create', \App\Models\Item::class)
            <button type="button" wire:click="bukaForm" class="btn-primary">Tambah Item</button>
        @endcan
    </div>

    @if($formOpen)
        <form wire:submit="simpan" class="card space-y-4">
            <h2 class="h2">{{ $editingId ? 'Ubah Item' : 'Tambah Item' }}</h2>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label for="kode" class="label">Kode</label>
                    <input id="kode" type="text" wire:model="kode" class="input" maxlength="30" required>
                    @error('kode') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="nama" class="label">Nama</label>
                    <input id="nama" type="text" wire:model="nama" class="input" maxlength="120" required>
                    @error('nama') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="kategori" class="label">Kategori</label>
                    <select id="kategori" wire:model="kategori" class="input" required>
                        <option value="">Pilih kategori</option>
                        @foreach($kategoriOptions as $opsi)
                            <option value="{{ $opsi->value }}">{{ $opsi->label() }}</option>
                        @endforeach
                    </select>
                    @error('kategori') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="shelf_life_hari" class="label">Umur simpan (hari)</label>
                    <input id="shelf_life_hari" type="number" inputmode="numeric" min="1" max="365" wire:model="shelf_life_hari" class="input" required>
                    @error('shelf_life_hari') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="satuan_beli" class="label">Satuan beli</label>
                    <input id="satuan_beli" type="text" wire:model="satuan_beli" class="input" maxlength="20" required>
                    @error('satuan_beli') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="satuan_pakai" class="label">Satuan pakai</label>
                    <input id="satuan_pakai" type="text" wire:model="satuan_pakai" class="input" maxlength="20" required>
                    @error('satuan_pakai') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="konversi" class="label">Konversi</label>
                    <input id="konversi" type="text" inputmode="decimal" wire:model="konversi" class="input" required>
                    <p class="help">Jumlah satuan pakai per satuan beli. Contoh: 1 kg = 1000 g, isi 1000. Harus lebih dari 0.</p>
                    @error('konversi') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="stok_min" class="label">Stok minimum (satuan pakai)</label>
                    <input id="stok_min" type="text" inputmode="decimal" wire:model="stok_min" class="input" required>
                    @error('stok_min') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="harga_beli_terakhir" class="label">Harga beli terakhir (Rp per satuan beli)</label>
                    <input id="harga_beli_terakhir" type="text" inputmode="decimal" wire:model="harga_beli_terakhir" class="input" required>
                    @error('harga_beli_terakhir') <p class="error">{{ $message }}</p> @enderror
                </div>
                <label for="aktif" class="inline-flex items-center gap-2 min-h-11 text-sm text-text">
                    <input id="aktif" type="checkbox" wire:model="aktif" class="h-5 w-5 accent-[#C8372D]">
                    Item aktif
                </label>
            </div>

            <div class="flex flex-wrap gap-3">
                <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="simpan">
                    <span wire:loading.remove wire:target="simpan">Simpan</span>
                    <span wire:loading wire:target="simpan">Menyimpan...</span>
                </button>
                <button type="button" wire:click="batal" class="btn-secondary">Batal</button>
            </div>
        </form>
    @endif

    <div>
        <label for="cari-item" class="sr-only">Cari item</label>
        <input id="cari-item" type="search" wire:model.live.debounce.300ms="search" class="input md:max-w-sm"
               placeholder="Cari kode atau nama item">
    </div>

    @if($items->isEmpty())
        <div class="card text-center space-y-3 py-10">
            <p class="text-sm text-muted">Belum ada item yang cocok. Tambahkan item bahan untuk mulai mencatat master data.</p>
            @can('create', \App\Models\Item::class)
                <button type="button" wire:click="bukaForm" class="btn-primary">Tambah Item</button>
            @endcan
        </div>
    @else
        <p wire:loading role="status" class="text-sm text-muted">Memuat data item...</p>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Kode</th>
                        <th>Nama</th>
                        <th>Kategori</th>
                        <th class="text-right">Konversi</th>
                        <th class="text-right">Umur simpan</th>
                        <th class="text-right">Stok minimum</th>
                        <th class="text-right">Harga beli terakhir</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($items as $item)
                        <tr wire:key="item-{{ $item->id_item }}">
                            <td class="font-medium text-ink whitespace-nowrap">{{ $item->kode }}</td>
                            <td>{{ $item->nama }}</td>
                            <td>{{ $item->kategori->label() }}</td>
                            <td class="num">1 {{ $item->satuan_beli }} = {{ Format::qty($item->konversi) }} {{ $item->satuan_pakai }}</td>
                            <td class="num">{{ $item->shelf_life_hari }} hari</td>
                            <td class="num">{{ Format::qty($item->stok_min, $item->satuan_pakai) }}</td>
                            <td class="num">{{ Format::rupiah($item->harga_beli_terakhir) }}</td>
                            <td>
                                <span class="badge {{ $item->aktif ? 'badge-success' : 'badge-muted' }}">{{ $item->aktif ? 'Aktif' : 'Nonaktif' }}</span>
                            </td>
                            <td>
                                <div class="flex flex-wrap gap-2">
                                    @can('update', $item)
                                        <button type="button" wire:click="edit({{ $item->id_item }})" class="btn-secondary px-3">Ubah</button>
                                    @endcan
                                    @can('delete', $item)
                                        <button type="button" wire:click="hapus({{ $item->id_item }})"
                                                wire:confirm="Hapus item {{ $item->nama }}?" class="btn-danger px-3">Hapus</button>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $items->links() }}</div>
    @endif
</div>
