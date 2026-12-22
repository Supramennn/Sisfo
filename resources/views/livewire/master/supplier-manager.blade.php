<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="h1">Supplier</h1>
            <p class="text-sm text-muted mt-1">Data pemasok bahan baku dan termin pembayaran.</p>
        </div>
        @can('create', \App\Models\Supplier::class)
            <button type="button" wire:click="bukaForm" class="btn-primary">Tambah Supplier</button>
        @endcan
    </div>

    @if($formOpen)
        <form wire:submit="simpan" class="card space-y-4">
            <h2 class="h2">{{ $editingId ? 'Ubah Supplier' : 'Tambah Supplier' }}</h2>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label for="nama" class="label">Nama supplier</label>
                    <input id="nama" type="text" wire:model="nama" class="input" maxlength="120" required>
                    @error('nama') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="kontak" class="label">Kontak</label>
                    <input id="kontak" type="text" wire:model="kontak" class="input" maxlength="120">
                    @error('kontak') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="termin_hari" class="label">Termin pembayaran (hari)</label>
                    <input id="termin_hari" type="number" inputmode="numeric" min="0" max="365" wire:model="termin_hari" class="input" required>
                    @error('termin_hari') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div class="md:col-span-2">
                    <label for="alamat" class="label">Alamat</label>
                    <textarea id="alamat" wire:model="alamat" class="input" rows="2" maxlength="1000"></textarea>
                    @error('alamat') <p class="error">{{ $message }}</p> @enderror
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
        <label for="cari-supplier" class="sr-only">Cari supplier</label>
        <input id="cari-supplier" type="search" wire:model.live.debounce.300ms="search" class="input md:max-w-sm"
               placeholder="Cari nama supplier">
    </div>

    @if($suppliers->isEmpty())
        <div class="card text-center space-y-3 py-10">
            <p class="text-sm text-muted">Belum ada supplier yang cocok.</p>
            @can('create', \App\Models\Supplier::class)
                <button type="button" wire:click="bukaForm" class="btn-primary">Tambah Supplier</button>
            @endcan
        </div>
    @else
        <p wire:loading role="status" class="text-sm text-muted">Memuat data supplier...</p>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Nama</th>
                        <th>Kontak</th>
                        <th>Alamat</th>
                        <th class="text-right">Termin</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($suppliers as $supplier)
                        <tr wire:key="supplier-{{ $supplier->id_supplier }}">
                            <td class="font-medium text-ink">{{ $supplier->nama }}</td>
                            <td>{{ $supplier->kontak ?: '-' }}</td>
                            <td>{{ $supplier->alamat ?: '-' }}</td>
                            <td class="num">{{ $supplier->termin_hari }} hari</td>
                            <td>
                                <div class="flex flex-wrap gap-2">
                                    @can('update', $supplier)
                                        <button type="button" wire:click="edit({{ $supplier->id_supplier }})" class="btn-secondary px-3">Ubah</button>
                                    @endcan
                                    @can('delete', $supplier)
                                        <button type="button" wire:click="hapus({{ $supplier->id_supplier }})"
                                                wire:confirm="Hapus supplier {{ $supplier->nama }}?" class="btn-danger px-3">Hapus</button>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $suppliers->links() }}</div>
    @endif
</div>
