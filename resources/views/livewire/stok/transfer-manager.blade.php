@use('App\Support\Format')
@use('App\Enums\StatusTransfer')

<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="h1">Transfer Stok</h1>
            <p class="text-sm text-muted mt-1">Pindahkan stok antar lokasi dengan alokasi FEFO dan konfirmasi qty terima.</p>
        </div>
        @can('create', \App\Models\Transfer::class)
            @if(! $formOpen)
                <button type="button" wire:click="bukaForm" class="btn-primary">Buat Transfer</button>
            @endif
        @endcan
    </div>

    @error('transfer')
        <div class="alert-error" role="alert">{{ $message }}</div>
    @enderror
    @error('konfirmasi')
        <div class="alert-error" role="alert">{{ $message }}</div>
    @enderror

    @if($formOpen)
        <form wire:submit="simpan" class="card space-y-5">
            <div class="flex flex-col gap-1">
                <h2 class="h2">Buat Transfer Baru</h2>
                <p class="text-sm text-muted">Draf belum mengurangi stok. Stok asal berkurang saat transfer dikirim, stok tujuan bertambah setelah dikonfirmasi penerima.</p>
            </div>

            <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                <div>
                    <label for="trf-asal" class="label">Lokasi asal</label>
                    <select id="trf-asal" wire:model.live="wh_asal" class="input" required>
                        <option value="">Pilih lokasi asal</option>
                        @foreach($warehouseOptions as $warehouse)
                            <option value="{{ $warehouse->id_warehouse }}">{{ $warehouse->nama }}</option>
                        @endforeach
                    </select>
                    @error('wh_asal') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="trf-tujuan" class="label">Lokasi tujuan</label>
                    <select id="trf-tujuan" wire:model="wh_tujuan" class="input" required>
                        <option value="">Pilih lokasi tujuan</option>
                        @foreach($warehouseOptions as $warehouse)
                            <option value="{{ $warehouse->id_warehouse }}">{{ $warehouse->nama }}</option>
                        @endforeach
                    </select>
                    @error('wh_tujuan') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="trf-tgl" class="label">Tanggal transfer</label>
                    <input id="trf-tgl" type="date" wire:model="tgl" class="input" required>
                    @error('tgl') <p class="error">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="space-y-3">
                <div class="flex flex-col gap-1 sm:flex-row sm:items-baseline sm:justify-between">
                    <h3 class="h2">Item yang ditransfer</h3>
                    <p class="text-sm text-muted">Qty dalam satuan beli. Batch dipilih otomatis sesuai FEFO.</p>
                </div>

                @foreach($lines as $index => $line)
                    <div wire:key="trf-baris-{{ $index }}" class="border border-border rounded-lg p-4">
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            <div>
                                <label for="trf-item-{{ $index }}" class="label">Item</label>
                                <select id="trf-item-{{ $index }}" wire:model.live="lines.{{ $index }}.id_item" class="input" required>
                                    <option value="">Pilih item</option>
                                    @foreach($itemOptions as $item)
                                        <option value="{{ $item->id_item }}">{{ $item->kode }} - {{ $item->nama }}</option>
                                    @endforeach
                                </select>
                                @error("lines.{$index}.id_item") <p class="error">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label for="trf-qty-{{ $index }}" class="label">Qty kirim</label>
                                <input id="trf-qty-{{ $index }}" type="text" inputmode="decimal"
                                       wire:model.blur="lines.{{ $index }}.qty" class="input" required>
                                @error("lines.{$index}.qty") <p class="error">{{ $message }}</p> @enderror
                            </div>
                            <div class="flex flex-col justify-end gap-1">
                                @if(($barisForm[$index] ?? null) !== null)
                                    @if($barisForm[$index]['stok_asal'] !== null)
                                        <p class="text-sm text-text">
                                            Stok asal tersedia:
                                            <span class="font-semibold text-ink tabular-nums">{{ Format::qty($barisForm[$index]['stok_asal'], $barisForm[$index]['satuan']) }}</span>
                                        </p>
                                    @else
                                        <p class="text-sm text-muted">Pilih lokasi asal untuk melihat stok tersedia.</p>
                                    @endif
                                @else
                                    <p class="text-sm text-muted">Stok asal tampil setelah item dipilih.</p>
                                @endif
                                @if(count($lines) > 1)
                                    <button type="button" wire:click="hapusBaris({{ $index }})" class="btn-secondary px-3 self-start">
                                        Hapus baris
                                    </button>
                                @endif
                            </div>
                        </div>
                    </div>
                @endforeach

                @error('lines') <p class="error">{{ $message }}</p> @enderror

                <button type="button" wire:click="tambahBaris" class="btn-secondary">Tambah item</button>
            </div>

            <div class="flex flex-wrap gap-3 border-t border-border pt-4">
                <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="simpan">
                    <span wire:loading.remove wire:target="simpan">Simpan Draf</span>
                    <span wire:loading wire:target="simpan">Menyimpan...</span>
                </button>
                <button type="button" wire:click="batal" class="btn-secondary">Batal</button>
            </div>
        </form>
    @endif

    @if($detail)
        <section class="card space-y-5" aria-labelledby="judul-detail-transfer">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <h2 id="judul-detail-transfer" class="h2">Transfer {{ $detail->no_transfer }}</h2>
                    <p class="text-sm text-muted mt-1">
                        {{ $detail->warehouseAsal?->nama ?? '-' }} ke {{ $detail->warehouseTujuan?->nama ?? '-' }} | {{ Format::tanggal($detail->tgl) }} | Dicatat oleh {{ $detail->user?->nama ?? '-' }}
                    </p>
                </div>
                <span class="badge {{ $detail->status->badgeClass() }} self-start">{{ $detail->status->label() }}</span>
            </div>

            @if($detail->status === StatusTransfer::DIKIRIM)
                <div class="alert-warning" role="status">
                    Stok asal sudah berkurang. Verifikasi qty yang diterima, isi alasan bila ada selisih, lalu konfirmasi.
                </div>
            @elseif($detail->status === StatusTransfer::DRAFT)
                <div class="alert-warning" role="status">
                    Draf belum memengaruhi stok. Kirim transfer agar stok asal berkurang dan penerima dapat mengonfirmasi.
                </div>
            @endif

            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col">Item</th>
                            <th scope="col">Batch</th>
                            <th scope="col" class="text-right">Qty kirim</th>
                            @if($detail->status === StatusTransfer::DIKIRIM)
                                <th scope="col">Qty terima</th>
                                <th scope="col">Alasan selisih</th>
                            @else
                                <th scope="col" class="text-right">Qty terima</th>
                                <th scope="col">Alasan selisih</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($detail->items as $line)
                            @php
                                $idBaris = (int) $line->id_trf_item;
                                $item = $line->batch?->item;
                            @endphp
                            <tr wire:key="trf-detail-{{ $idBaris }}">
                                <td>
                                    <p class="font-medium text-ink">{{ $item?->nama ?? '-' }}</p>
                                    <p class="text-xs text-muted">{{ $item?->kode ?? '-' }}</p>
                                </td>
                                <td class="whitespace-nowrap">
                                    <p>{{ $line->batch?->no_batch ?? '-' }}</p>
                                    <p class="text-xs text-muted">Kedaluwarsa {{ Format::tanggal($line->batch?->tgl_kedaluwarsa) }}</p>
                                </td>
                                <td class="num">{{ Format::qty($line->qty_kirim, $item?->satuan_beli ?? '') }}</td>
                                @if($detail->status === StatusTransfer::DIKIRIM)
                                    <td>
                                        <label for="trf-terima-{{ $idBaris }}" class="sr-only">Qty terima {{ $item?->nama }}</label>
                                        <input id="trf-terima-{{ $idBaris }}" type="text" inputmode="decimal"
                                               wire:model.blur="konfirmasiQty.{{ $idBaris }}" class="input w-32" required>
                                        <p class="help">Qty kirim {{ Format::qty($line->qty_kirim) }}</p>
                                        @error("konfirmasiQty.{$idBaris}") <p class="error">{{ $message }}</p> @enderror
                                    </td>
                                    <td>
                                        <label for="trf-alasan-{{ $idBaris }}" class="sr-only">Alasan selisih {{ $item?->nama }}</label>
                                        <input id="trf-alasan-{{ $idBaris }}" type="text" maxlength="255"
                                               wire:model.blur="konfirmasiAlasan.{{ $idBaris }}" class="input" placeholder="Wajib bila qty terima kurang">
                                        <p class="help">
                                            @if($this->perluAlasan($idBaris, (string) $line->qty_kirim))
                                                Qty terima lebih kecil, alasan wajib diisi.
                                            @else
                                                Kosongkan bila qty terima sama dengan qty kirim.
                                            @endif
                                        </p>
                                        @error("konfirmasiAlasan.{$idBaris}") <p class="error">{{ $message }}</p> @enderror
                                    </td>
                                @else
                                    <td class="num">
                                        @if($detail->status === StatusTransfer::SELESAI)
                                            {{ Format::qty($line->qty_terima, $item?->satuan_beli ?? '') }}
                                        @else
                                            -
                                        @endif
                                    </td>
                                    <td>{{ $line->alasan_selisih ?: '-' }}</td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="flex flex-wrap gap-3">
                @if($detail->status === StatusTransfer::DIKIRIM && auth()->user()->can('konfirmasi', $detail))
                    <button type="button" wire:click="konfirmasi" wire:loading.attr="disabled" wire:target="konfirmasi"
                            wire:confirm="Konfirmasi transfer {{ $detail->no_transfer }}? Stok tujuan bertambah sesuai qty terima, selisih tidak dikembalikan ke stok asal, dan status menjadi SELESAI."
                            class="btn-primary">
                        <span wire:loading.remove wire:target="konfirmasi">Konfirmasi Penerimaan</span>
                        <span wire:loading wire:target="konfirmasi">Memproses...</span>
                    </button>
                @endif
                @if($detail->status === StatusTransfer::DRAFT && auth()->user()->can('kirim', $detail))
                    <button type="button" wire:click="kirim({{ $detail->id_transfer }})"
                            wire:confirm="Kirim transfer {{ $detail->no_transfer }}? Stok asal langsung berkurang dan transfer menunggu konfirmasi penerima."
                            class="btn-primary">Kirim Transfer</button>
                    <button type="button" wire:click="batalkan({{ $detail->id_transfer }})"
                            wire:confirm="Batalkan transfer {{ $detail->no_transfer }}? Status menjadi BATAL dan tidak dapat dikirim."
                            class="btn-danger">Batalkan</button>
                @endif
                <button type="button" wire:click="tutupDetail" class="btn-secondary">Kembali ke daftar</button>
            </div>
        </section>
    @endif

    <div class="flex flex-col gap-3 md:flex-row md:items-end">
        <div class="flex-1">
            <label for="trf-cari" class="label">Cari transfer</label>
            <input id="trf-cari" type="search" wire:model.live.debounce.300ms="search" class="input"
                   placeholder="Cari no. transfer atau lokasi">
        </div>
        <div class="md:w-56">
            <label for="trf-status" class="label">Status</label>
            <select id="trf-status" wire:model.live="filterStatus" class="input">
                <option value="">Semua status</option>
                @foreach($statusOptions as $opsi)
                    <option value="{{ $opsi->value }}">{{ $opsi->label() }}</option>
                @endforeach
            </select>
        </div>
    </div>

    @if($transfers->isEmpty())
        <div class="card text-center py-10">
            <p class="text-sm text-muted">
                @if($search !== '' || $filterStatus !== '')
                    Tidak ada transfer yang cocok dengan pencarian atau filter.
                @else
                    Belum ada dokumen transfer. Buat draf untuk memindahkan stok antar lokasi.
                @endif
            </p>
        </div>
    @else
        <p wire:loading role="status" class="text-sm text-muted">Memuat data transfer...</p>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th scope="col">No. Transfer</th>
                        <th scope="col">Tanggal</th>
                        <th scope="col">Asal</th>
                        <th scope="col">Tujuan</th>
                        <th scope="col" class="text-right">Item</th>
                        <th scope="col">Status</th>
                        <th scope="col">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($transfers as $transfer)
                        <tr wire:key="trf-{{ $transfer->id_transfer }}">
                            <td class="font-medium text-ink whitespace-nowrap">{{ $transfer->no_transfer }}</td>
                            <td class="whitespace-nowrap">{{ Format::tanggal($transfer->tgl) }}</td>
                            <td>{{ $transfer->warehouseAsal?->nama ?? '-' }}</td>
                            <td>{{ $transfer->warehouseTujuan?->nama ?? '-' }}</td>
                            <td class="num">{{ $transfer->items_count }}</td>
                            <td><span class="badge {{ $transfer->status->badgeClass() }}">{{ $transfer->status->label() }}</span></td>
                            <td>
                                <div class="flex flex-wrap gap-2">
                                    <button type="button" wire:click="bukaDetail({{ $transfer->id_transfer }})" class="btn-secondary px-3">
                                        {{ $transfer->status === StatusTransfer::DIKIRIM ? 'Konfirmasi' : 'Lihat' }}
                                    </button>
                                    @if($transfer->status === StatusTransfer::DRAFT && auth()->user()->can('kirim', $transfer))
                                        <button type="button" wire:click="kirim({{ $transfer->id_transfer }})"
                                                wire:confirm="Kirim transfer {{ $transfer->no_transfer }}? Stok asal langsung berkurang dan transfer menunggu konfirmasi penerima."
                                                class="btn-primary px-3">Kirim</button>
                                        <button type="button" wire:click="batalkan({{ $transfer->id_transfer }})"
                                                wire:confirm="Batalkan transfer {{ $transfer->no_transfer }}? Status menjadi BATAL dan tidak dapat dikirim."
                                                class="btn-danger px-3">Batalkan</button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div>{{ $transfers->links() }}</div>
    @endif
</div>
