<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="h1">Lokasi Simpan</h1>
            <p class="text-sm text-muted mt-1">Gudang dan area penyimpanan bahan.</p>
        </div>
        @can('create', \App\Models\Warehouse::class)
            <button type="button" wire:click="bukaForm" class="btn-primary">Tambah Lokasi</button>
        @endcan
    </div>

    @cannot('create', \App\Models\Warehouse::class)
        <p class="text-sm text-muted">Hanya Manajer Accounting yang dapat mengubah lokasi simpan.</p>
    @endcannot

    @if($formOpen)
        <form wire:submit="simpan" class="card space-y-4">
            <h2 class="h2">{{ $editingId ? 'Ubah Lokasi Simpan' : 'Tambah Lokasi Simpan' }}</h2>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label for="nama" class="label">Nama lokasi</label>
                    <input id="nama" type="text" wire:model="nama" class="input" maxlength="100" required>
                    @error('nama') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="tipe" class="label">Tipe</label>
                    <select id="tipe" wire:model="tipe" class="input" required>
                        <option value="">Pilih tipe</option>
                        @foreach($tipeOptions as $opsi)
                            <option value="{{ $opsi->value }}">{{ $opsi->value }}</option>
                        @endforeach
                    </select>
                    @error('tipe') <p class="error">{{ $message }}</p> @enderror
                </div>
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
        <label for="cari-warehouse" class="sr-only">Cari lokasi simpan</label>
        <input id="cari-warehouse" type="search" wire:model.live.debounce.300ms="search" class="input md:max-w-sm"
               placeholder="Cari nama lokasi">
    </div>

    @if($warehouses->isEmpty())
        <div class="card text-center space-y-3 py-10">
            <p class="text-sm text-muted">Belum ada lokasi simpan yang cocok.</p>
            @can('create', \App\Models\Warehouse::class)
                <button type="button" wire:click="bukaForm" class="btn-primary">Tambah Lokasi</button>
            @endcan
        </div>
    @else
        <p wire:loading role="status" class="text-sm text-muted">Memuat data lokasi simpan...</p>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Nama</th>
                        <th>Tipe</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($warehouses as $warehouse)
                        <tr wire:key="warehouse-{{ $warehouse->id_warehouse }}">
                            <td class="font-medium text-ink">{{ $warehouse->nama }}</td>
                            <td>{{ $warehouse->tipe->value }}</td>
                            <td>
                                <div class="flex flex-wrap gap-2">
                                    @can('update', $warehouse)
                                        <button type="button" wire:click="edit({{ $warehouse->id_warehouse }})" class="btn-secondary px-3">Ubah</button>
                                    @endcan
                                    @can('delete', $warehouse)
                                        <button type="button" wire:click="hapus({{ $warehouse->id_warehouse }})"
                                                wire:confirm="Hapus lokasi {{ $warehouse->nama }}?" class="btn-danger px-3">Hapus</button>
                                    @endcan
                                    @cannot('update', $warehouse)
                                        <span class="text-sm text-muted">Hanya baca</span>
                                    @endcannot
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $warehouses->links() }}</div>
    @endif
</div>
