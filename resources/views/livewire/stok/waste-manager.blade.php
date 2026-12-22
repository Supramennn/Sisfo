@use('App\Support\Format')

<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="h1">Waste dan Trimming</h1>
            <p class="text-sm text-muted mt-1">Catat bahan yang dibuang, rusak, atau kedaluwarsa beserta nilai kerugiannya.</p>
        </div>
        @can('create', \App\Models\Waste::class)
            @if(! $formOpen)
                <button type="button" wire:click="bukaForm" class="btn-primary">Catat Waste</button>
            @endif
        @endcan
    </div>

    @error('waste')
        <div class="alert-error" role="alert">{{ $message }}</div>
    @enderror

    @if($formOpen)
        <form wire:submit="simpan"
              wire:confirm="Catat waste? Stok batch berkurang dan nilai kerugian {{ Format::rupiah($estimasiNilai) }} tercatat. Waste tidak dapat diubah atau dihapus."
              class="card space-y-5">
            <div class="flex flex-col gap-1">
                <h2 class="h2">Catat Waste</h2>
                <p class="text-sm text-muted">Stok batch langsung berkurang saat disimpan. Pilih batch yang masih memiliki saldo di lokasi simpan.</p>
            </div>

            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                <div>
                    <label for="waste-warehouse" class="label">Lokasi simpan</label>
                    <select id="waste-warehouse" wire:model.live="id_warehouse" class="input" required>
                        <option value="">Pilih lokasi</option>
                        @foreach($warehouseOptions as $warehouse)
                            <option value="{{ $warehouse->id_warehouse }}">{{ $warehouse->nama }}</option>
                        @endforeach
                    </select>
                    @error('id_warehouse') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="waste-tgl" class="label">Tanggal waste</label>
                    <input id="waste-tgl" type="date" wire:model="tgl" class="input" required>
                    @error('tgl') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="waste-jenis" class="label">Jenis waste</label>
                    <select id="waste-jenis" wire:model.live="jenis" class="input" required>
                        <option value="">Pilih jenis</option>
                        @foreach($jenisOptions as $opsi)
                            <option value="{{ $opsi->value }}">{{ $opsi->label() }}</option>
                        @endforeach
                    </select>
                    @error('jenis') <p class="error">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <div>
                    <label for="waste-batch" class="label">Item dan batch</label>
                    <select id="waste-batch" wire:model.live="id_batch" class="input" required>
                        <option value="">
                            {{ $id_warehouse === '' ? 'Pilih lokasi terlebih dahulu' : ($batchOptions->isEmpty() ? 'Tidak ada batch bersaldo di lokasi ini' : 'Pilih batch') }}
                        </option>
                        @foreach($batchOptions as $batch)
                            <option value="{{ $batch->id_batch }}">
                                {{ $batch->kode }} - {{ $batch->nama }} | Batch {{ $batch->no_batch }} | Kedaluwarsa {{ Format::tanggal($batch->tgl_kedaluwarsa) }} | Sisa {{ Format::qty($batch->qty, $batch->satuan_beli) }}
                            </option>
                        @endforeach
                    </select>
                    @error('id_batch') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="waste-qty" class="label">Qty waste</label>
                    <input id="waste-qty" type="text" inputmode="decimal" wire:model.live.debounce.400ms="qty" class="input" required>
                    <p class="help">Gunakan satuan beli batch, titik untuk desimal.</p>
                    @error('qty') <p class="error">{{ $message }}</p> @enderror
                </div>
            </div>

            <div>
                <label for="waste-alasan" class="label">Alasan waste</label>
                <textarea id="waste-alasan" wire:model="catatan" rows="2" maxlength="255" class="input" required></textarea>
                @error('catatan') <p class="error">{{ $message }}</p> @enderror
            </div>

            <div class="rounded-lg border border-border bg-surface-alt p-4 flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between" role="status">
                <div>
                    <p class="text-sm text-muted">Nilai kerugian</p>
                    <p class="text-xs text-muted">Qty waste dikali harga satuan batch.</p>
                </div>
                <p class="text-xl font-semibold text-ink tabular-nums">{{ Format::rupiah($estimasiNilai) }}</p>
            </div>

            <div class="flex flex-wrap gap-3 border-t border-border pt-4">
                <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="simpan">
                    <span wire:loading.remove wire:target="simpan">Simpan Waste</span>
                    <span wire:loading wire:target="simpan">Menyimpan...</span>
                </button>
                <button type="button" wire:click="batal" class="btn-secondary">Batal</button>
            </div>
        </form>
    @endif

    @if($wastes->isEmpty())
        <div class="card text-center py-10">
            <p class="text-sm text-muted">Belum ada waste tercatat. Catat trimming, bahan rusak, atau batch kedaluwarsa agar stok dan biaya susut tercatat.</p>
        </div>
    @else
        <p wire:loading role="status" class="text-sm text-muted">Memuat data waste...</p>
        <div class="space-y-4">
            @foreach($wastes as $waste)
                <article class="card space-y-4" wire:key="waste-{{ $waste->id_waste }}">
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                        <div>
                            <h2 class="h2">Waste {{ Format::tanggal($waste->tgl) }} di {{ $waste->warehouse?->nama ?? '-' }}</h2>
                            <p class="text-sm text-muted mt-1">Dicatat oleh {{ $waste->user?->nama ?? '-' }}</p>
                        </div>
                        <div class="sm:text-right">
                            <p class="text-xs text-muted">Nilai kerugian</p>
                            <p class="text-lg font-semibold text-ink tabular-nums">{{ Format::rupiah($waste->totalNilai()) }}</p>
                        </div>
                    </div>

                    <p class="text-sm text-text"><span class="font-medium text-ink">Alasan:</span> {{ $waste->catatan ?: '-' }}</p>

                    <div class="table-wrap">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th scope="col">Item</th>
                                    <th scope="col">Batch</th>
                                    <th scope="col">Jenis</th>
                                    <th scope="col" class="text-right">Qty</th>
                                    <th scope="col" class="text-right">Nilai</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($waste->items as $itemWaste)
                                    <tr>
                                        <td>
                                            <p class="font-medium text-ink">{{ $itemWaste->batch?->item?->nama ?? '-' }}</p>
                                            <p class="text-xs text-muted">{{ $itemWaste->batch?->item?->kode ?? '-' }}</p>
                                        </td>
                                        <td class="whitespace-nowrap">{{ $itemWaste->batch?->no_batch ?? '-' }}</td>
                                        <td><span class="badge {{ $itemWaste->jenis->badgeClass() }}">{{ $itemWaste->jenis->label() }}</span></td>
                                        <td class="num">{{ Format::qty($itemWaste->qty, $itemWaste->batch?->item?->satuan_beli ?? '') }}</td>
                                        <td class="num">{{ Format::rupiah($itemWaste->nilai) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </article>
            @endforeach
        </div>
        <div>{{ $wastes->links() }}</div>
    @endif
</div>
