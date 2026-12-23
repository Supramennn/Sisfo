@use('App\Support\Format')
@use('App\Enums\StatusOpname')

<div class="space-y-6">
    <div>
        <h1 class="h1">Stock Opname Posting</h1>
        <p class="text-sm text-muted mt-1">Tinjau dan posting hasil stock opname yang menunggu persetujuan.</p>
    </div>

    @error('opname_posting')
        <div class="alert-error" role="alert">{{ $message }}</div>
    @enderror

    @if($detail)
        <section class="card space-y-4" aria-labelledby="judul-detail-posting">
            <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
                <div>
                    <h2 id="judul-detail-posting" class="h2">{{ $detail->no_opname ?? 'Opname' }} - {{ Format::tanggal($detail->tgl) }}</h2>
                    <p class="text-sm text-muted mt-1">
                        Lokasi: {{ $detail->warehouse?->nama ?? '-' }} | Dibuat: {{ $detail->user?->nama ?? '-' }}
                        @if($detail->tgl_posting) | Diposting: {{ Format::tanggal($detail->tgl_posting) }} @endif
                    </p>
                </div>
                <span class="badge {{ $detail->status->badgeClass() }} self-start">{{ $detail->status->label() }}</span>
            </div>

            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Item</th>
                            <th class="text-right">Stok sistem</th>
                            <th class="text-right">Qty fisik</th>
                            <th class="text-right">Selisih</th>
                            <th class="text-right">Nilai selisih</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($detail->items as $line)
                            <tr wire:key="posting-item-{{ $line->id_opname_item }}">
                                <td>
                                    <p class="font-medium text-ink">{{ $line->item?->nama ?? '-' }}</p>
                                    <p class="text-xs text-muted">{{ $line->item?->kode ?? '-' }} | {{ $line->item?->satuan_beli ?? '' }}</p>
                                </td>
                                <td class="num">{{ Format::qty($line->qty_sistem, $line->item?->satuan_beli ?? '') }}</td>
                                <td class="num">{{ Format::qty($line->qty_fisik, $line->item?->satuan_beli ?? '') }}</td>
                                <td class="num">{{ Format::qty($line->selisih, $line->item?->satuan_beli ?? '') }}</td>
                                <td class="num">{{ Format::rupiah($line->nilai_selisih) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="flex flex-wrap gap-3 border-t border-border pt-4">
                @can('setujui', $detail)
                    <button type="button" wire:click="setujui({{ $detail->id_opname }})"
                            wire:confirm="Setujui dan posting opname {{ $detail->no_opname ?? $detail->id_opname }}? Stok akan disesuaikan."
                            class="btn-primary">Setujui dan Posting</button>
                @endcan
                @can('tolak', $detail)
                    <button type="button" wire:click="tolak({{ $detail->id_opname }})"
                            wire:confirm="Tolak opname {{ $detail->no_opname ?? $detail->id_opname }}? Status kembali draft."
                            class="btn-danger">Tolak</button>
                @endcan
                <button type="button" wire:click="tutupDetail" class="btn-secondary">Tutup</button>
            </div>
        </section>
    @endif

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div>
            <label for="cari-opname-posting" class="sr-only">Cari opname</label>
            <input id="cari-opname-posting" type="search" wire:model.live.debounce.300ms="search" class="input"
                   placeholder="Cari nomor opname atau lokasi">
        </div>
        <div>
            <label for="filter-opname-posting" class="sr-only">Filter status opname</label>
            <select id="filter-opname-posting" wire:model.live="filterStatus" class="input">
                <option value="">Semua status</option>
                @foreach($statusOptions as $opsi)
                    <option value="{{ $opsi->value }}">{{ $opsi->label() }}</option>
                @endforeach
            </select>
        </div>
    </div>

    @if($opnames->isEmpty())
        <div class="card text-center py-10">
            <p class="text-sm text-muted">Belum ada dokumen stock opname yang cocok.</p>
        </div>
    @else
        <p wire:loading role="status" class="text-sm text-muted">Memuat data stock opname...</p>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>No. Opname</th>
                        <th>Tanggal</th>
                        <th>Lokasi</th>
                        <th class="text-right">Item</th>
                        <th>Status</th>
                        <th>Diposting</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($opnames as $opname)
                        <tr wire:key="opname-posting-{{ $opname->id_opname }}">
                            <td class="font-medium text-ink whitespace-nowrap">{{ $opname->no_opname ?? '-'.$opname->id_opname }}</td>
                            <td class="whitespace-nowrap">{{ Format::tanggal($opname->tgl) }}</td>
                            <td>{{ $opname->warehouse?->nama ?? '-' }}</td>
                            <td class="num">{{ $opname->items_count }}</td>
                            <td><span class="badge {{ $opname->status->badgeClass() }}">{{ $opname->status->label() }}</span></td>
                            <td class="whitespace-nowrap">{{ $opname->tgl_posting ? Format::tanggal($opname->tgl_posting) : '-' }}</td>
                            <td>
                                <div class="flex flex-wrap gap-2">
                                    <button type="button" wire:click="buka({{ $opname->id_opname }})" class="btn-secondary px-3">Detail</button>
                                    @can('setujui', $opname)
                                        <button type="button" wire:click="setujui({{ $opname->id_opname }})" class="btn-primary px-3">Setujui</button>
                                    @endcan
                                    @can('tolak', $opname)
                                        <button type="button" wire:click="tolak({{ $opname->id_opname }})" class="btn-danger px-3">Tolak</button>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $opnames->links() }}</div>
    @endif
</div>
