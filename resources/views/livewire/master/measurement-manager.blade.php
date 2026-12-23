<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="h1">Measurement</h1>
            <p class="text-sm text-muted mt-1">Master satuan dan unit pengukuran bahan.</p>
        </div>
        @can('create', \App\Models\Measurement::class)
            @if(! $formOpen)
                <button type="button" wire:click="bukaForm" class="btn-primary">Tambah Measurement</button>
            @endif
        @endcan
    </div>

    @error('measurement')
        <div class="alert-error" role="alert">{{ $message }}</div>
    @enderror

    @if($formOpen)
        <form wire:submit="simpan" class="card space-y-4">
            <h2 class="h2">{{ $editingId ? 'Ubah Measurement' : 'Tambah Measurement' }}</h2>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label for="measurement-kode" class="label">Kode</label>
                    <input id="measurement-kode" type="text" wire:model="kode" class="input" maxlength="20" required>
                    @error('kode') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="measurement-nama" class="label">Nama</label>
                    <input id="measurement-nama" type="text" wire:model="nama" class="input" maxlength="80" required>
                    @error('nama') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="measurement-simbol" class="label">Simbol</label>
                    <input id="measurement-simbol" type="text" wire:model="simbol" class="input" maxlength="20" required>
                    @error('simbol') <p class="error">{{ $message }}</p> @enderror
                </div>
            </div>

            <div>
                <label for="measurement-deskripsi" class="label">Deskripsi</label>
                <textarea id="measurement-deskripsi" wire:model="deskripsi" class="input" maxlength="255" rows="2"></textarea>
                @error('deskripsi') <p class="error">{{ $message }}</p> @enderror
            </div>

            <label class="inline-flex items-center gap-2 text-sm text-text">
                <input type="checkbox" wire:model="aktif">
                Aktif
            </label>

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
        <label for="cari-measurement" class="sr-only">Cari measurement</label>
        <input id="cari-measurement" type="search" wire:model.live.debounce.300ms="search" class="input md:max-w-sm"
               placeholder="Cari kode, nama, atau simbol">
    </div>

    @if($measurements->isEmpty())
        <div class="card text-center space-y-3 py-10">
            <p class="text-sm text-muted">Belum ada measurement yang cocok.</p>
            @can('create', \App\Models\Measurement::class)
                @if(! $formOpen)
                    <button type="button" wire:click="bukaForm" class="btn-primary">Tambah Measurement</button>
                @endif
            @endcan
        </div>
    @else
        <p wire:loading role="status" class="text-sm text-muted">Memuat data measurement...</p>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Kode</th>
                        <th>Nama</th>
                        <th>Simbol</th>
                        <th>Deskripsi</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($measurements as $measurement)
                        <tr wire:key="measurement-{{ $measurement->id_measurement }}">
                            <td class="font-medium text-ink">{{ $measurement->kode }}</td>
                            <td>{{ $measurement->nama }}</td>
                            <td>{{ $measurement->simbol }}</td>
                            <td>{{ $measurement->deskripsi ?? '-' }}</td>
                            <td>
                                <span class="badge {{ $measurement->aktif ? 'badge-success' : 'badge-muted' }}">
                                    {{ $measurement->aktif ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </td>
                            <td>
                                <div class="flex flex-wrap gap-2">
                                    @can('update', $measurement)
                                        <button type="button" wire:click="edit({{ $measurement->id_measurement }})" class="btn-secondary px-3">Ubah</button>
                                    @endcan
                                    @can('delete', $measurement)
                                        <button type="button" wire:click="hapus({{ $measurement->id_measurement }})"
                                                wire:confirm="Hapus measurement {{ $measurement->nama }}?" class="btn-danger px-3">Hapus</button>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $measurements->links() }}</div>
    @endif
</div>
