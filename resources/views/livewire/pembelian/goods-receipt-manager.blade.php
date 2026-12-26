@use('App\Support\Format')

<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="h1">Penerimaan Barang</h1>
            <p class="text-sm text-muted mt-1">Catat barang masuk per batch, kedaluwarsa, dan suhu terima.</p>
        </div>
        @can('create', \App\Models\GoodsReceipt::class)
            @if(! $formOpen)
                <button type="button" wire:click="bukaForm" class="btn-primary">Catat Penerimaan</button>
            @endif
        @endcan
    </div>

    @error('penerimaan')
        <div class="alert-error" role="alert">{{ $message }}</div>
    @enderror

    @if($formOpen)
        @if($poOptions->isEmpty())
            <div class="card space-y-3">
                <p class="text-sm text-text">Belum ada PO berstatus DIKIRIM atau SEBAGIAN yang bisa diterima. Minta Purchasing membuat dan mengirim PO terlebih dahulu.</p>
                <button type="button" wire:click="batal" class="btn-secondary">Tutup</button>
            </div>
        @else
            <form wire:submit="simpan"
                  wire:confirm="{{ $perluApproval ? 'Simpan penerimaan? Qty diterima melebihi sisa PO sehingga penerimaan menunggu persetujuan Manajer Accounting. Stok dan jurnal belum berubah.' : 'Simpan penerimaan? Stok, batch, dan harga beli terakhir langsung diperbarui. Item ditolak tidak menambah stok, dan penerimaan tidak dapat dihapus.' }}"
                  class="card space-y-5">
                <h2 class="h2">Catat Penerimaan</h2>

                @if($suhuMelebihi || $qtyMelebihi || $perluApproval)
                    <div class="space-y-2">
                        @if($suhuMelebihi)
                            <div class="alert-warning flex items-start gap-2" role="alert">
                                <svg class="h-5 w-5 shrink-0 mt-0.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                    <path fill-rule="evenodd" d="M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495zM10 5a.75.75 0 01.75.75v3.5a.75.75 0 01-1.5 0v-3.5A.75.75 0 0110 5zm0 9a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd" />
                                </svg>
                                <p>Suhu terima {{ Format::qty($suhu_terima) }} °C melebihi batas {{ Format::qty((string) config('senju.suhu_terima_maks_c')) }} °C. Penerimaan tidak dapat disimpan.</p>
                            </div>
                        @endif
                        @if($perluApproval)
                            <div class="alert-warning flex items-start gap-2" role="alert">
                                <svg class="h-5 w-5 shrink-0 mt-0.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                    <path fill-rule="evenodd" d="M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495zM10 5a.75.75 0 01.75.75v3.5a.75.75 0 01-1.5 0v-3.5A.75.75 0 0110 5zm0 9a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd" />
                                </svg>
                                <p>Qty diterima melebihi sisa PO. Penerimaan akan disimpan berstatus Menunggu Persetujuan Manajer Accounting; stok, batch, jurnal, dan harga beli terakhir belum berubah sampai disetujui.</p>
                            </div>
                        @endif
                        @if($qtyMelebihi)
                            <div class="alert-error flex items-start gap-2" role="alert">
                                <svg class="h-5 w-5 shrink-0 mt-0.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                    <path fill-rule="evenodd" d="M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495zM10 5a.75.75 0 01.75.75v3.5a.75.75 0 01-1.5 0v-3.5A.75.75 0 0110 5zm0 9a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd" />
                                </svg>
                                <p>Qty ditolak melebihi sisa PO. Kurangi qty ditolak atau ubah qty diterima.</p>
                            </div>
                        @endif
                    </div>
                @endif

                <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                    <div>
                        <label for="gr-po" class="label">PO yang dikirim</label>
                        <select id="gr-po" wire:model.live="id_po" class="input" required>
                            <option value="">Pilih PO</option>
                            @foreach($poOptions as $po)
                                <option value="{{ $po->id_po }}">
                                    {{ $po->no_po }} - {{ $po->supplier?->nama ?? '-' }} ({{ $po->status->value }})
                                </option>
                            @endforeach
                        </select>
                        @error('id_po') <p class="error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="gr-warehouse" class="label">Lokasi simpan</label>
                        <select id="gr-warehouse" wire:model="id_warehouse" class="input" required>
                            <option value="">Pilih lokasi</option>
                            @foreach($warehouseOptions as $warehouse)
                                <option value="{{ $warehouse->id_warehouse }}">{{ $warehouse->nama }}</option>
                            @endforeach
                        </select>
                        @error('id_warehouse') <p class="error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="gr-tgl" class="label">Tanggal terima</label>
                        <input id="gr-tgl" type="date" wire:model="tgl_terima" class="input" required>
                        @error('tgl_terima') <p class="error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="gr-faktur" class="label">No. faktur supplier</label>
                        <input id="gr-faktur" type="text" wire:model="no_faktur_supplier" class="input" maxlength="80" required>
                        @error('no_faktur_supplier') <p class="error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="gr-suhu" class="label">Suhu terima (°C)</label>
                        <input id="gr-suhu" type="text" inputmode="decimal" wire:model.blur="suhu_terima" class="input" required>
                        <p class="help">Batas {{ Format::qty((string) config('senju.suhu_terima_maks_c')) }} °C. Suhu di atas batas ditolak.</p>
                        @error('suhu_terima') <p class="error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="gr-bukti" class="label">Bukti penerimaan (opsional)</label>
                        <input id="gr-bukti" type="file" wire:model="bukti" class="input" accept=".pdf,.jpg,.jpeg,.png">
                        <p class="help">PDF, JPG, atau PNG, maksimal {{ (int) config('senju.bukti_penerimaan_maks_kb', 5120) }} KB. Disimpan privat.</p>
                        @error('bukti') <p class="error">{{ $message }}</p> @enderror
                    </div>
                </div>

                @if($lines === [])
                    <p class="text-sm text-muted">Pilih PO terlebih dahulu untuk mengisi qty diterima, nomor batch, dan tanggal kedaluwarsa per item.</p>
                @else
                    <div class="space-y-4">
                        <div class="flex flex-col sm:flex-row sm:items-baseline sm:justify-between gap-2">
                            <h3 class="h2">Item PO</h3>
                            <p class="text-sm text-muted">Baris yang qty diterima dan qty ditolaknya 0 akan dilewati.</p>
                        </div>

                        @foreach($lines as $index => $line)
                            <div wire:key="gr-baris-{{ $line['id_item'] }}" class="border border-border rounded-lg p-4 space-y-3">
                                <div>
                                    <p class="font-semibold text-ink">{{ $line['kode'] }} - {{ $line['nama'] }}</p>
                                    <p class="text-sm text-muted mt-1">
                                        Qty PO: <span class="tabular-nums">{{ Format::qty($line['qty_po'], $line['satuan']) }}</span>
                                        | Sisa: <span class="tabular-nums font-medium text-ink">{{ Format::qty($line['sisa'], $line['satuan']) }}</span>
                                        | Harga: <span class="tabular-nums">{{ Format::rupiah($line['harga_satuan']) }}</span>
                                    </p>
                                </div>

                                <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-5 gap-3">
                                    <div>
                                        <label for="terima-{{ $index }}" class="label">Qty diterima ({{ $line['satuan'] }})</label>
                                        <input id="terima-{{ $index }}" type="text" inputmode="decimal"
                                               wire:model.blur="lines.{{ $index }}.qty_diterima" class="input" required>
                                        @error("lines.{$index}.qty_diterima") <p class="error">{{ $message }}</p> @enderror
                                    </div>
                                    <div>
                                        <label for="tolak-{{ $index }}" class="label">Qty ditolak ({{ $line['satuan'] }})</label>
                                        <input id="tolak-{{ $index }}" type="text" inputmode="decimal"
                                               wire:model="lines.{{ $index }}.qty_ditolak" class="input" required>
                                        @error("lines.{$index}.qty_ditolak") <p class="error">{{ $message }}</p> @enderror
                                    </div>
                                    <div>
                                        <label for="batch-{{ $index }}" class="label">No. batch</label>
                                        <input id="batch-{{ $index }}" type="text" wire:model="lines.{{ $index }}.no_batch"
                                               class="input" maxlength="80">
                                        @error("lines.{$index}.no_batch") <p class="error">{{ $message }}</p> @enderror
                                    </div>
                                    <div>
                                        <label for="kedaluwarsa-{{ $index }}" class="label">Tgl kedaluwarsa</label>
                                        <input id="kedaluwarsa-{{ $index }}" type="date"
                                               wire:model="lines.{{ $index }}.tgl_kedaluwarsa" class="input">
                                        @error("lines.{$index}.tgl_kedaluwarsa") <p class="error">{{ $message }}</p> @enderror
                                    </div>
                                    <div>
                                        <label for="alasan-{{ $index }}" class="label">Alasan tolak</label>
                                        <input id="alasan-{{ $index }}" type="text" wire:model="lines.{{ $index }}.alasan_tolak"
                                               class="input" maxlength="255">
                                        @error("lines.{$index}.alasan_tolak") <p class="error">{{ $message }}</p> @enderror
                                    </div>
                                </div>

                                @if($line['bisa_ditolak'] ?? false)
                                    <button type="button" wire:click="tolakItem({{ $index }})" class="btn-danger px-3">
                                        Tolak item
                                    </button>
                                @endif
                            </div>
                        @endforeach
                    </div>

                    <div class="flex flex-wrap gap-3 border-t border-border pt-4">
                        <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="simpan">
                            <span wire:loading.remove wire:target="simpan">Simpan Penerimaan</span>
                            <span wire:loading wire:target="simpan">Menyimpan...</span>
                        </button>
                        <button type="button" wire:click="batal" class="btn-secondary">Batal</button>
                    </div>
                @endif

                @if($lines === [])
                    <div class="flex flex-wrap gap-3 border-t border-border pt-4">
                        <button type="button" wire:click="batal" class="btn-secondary">Batal</button>
                    </div>
                @endif
            </form>
        @endif
    @endif

    @if($detail)
        @php
            $bolehSetujui = auth()->user()->can('setujui', $detail);
            $bolehTolak = auth()->user()->can('tolak', $detail);
            $bolehUnggahBukti = auth()->user()->can('unggahBukti', $detail);
            $bolehHapusBukti = auth()->user()->can('hapusBukti', $detail);
        @endphp
        <section class="card space-y-4" aria-labelledby="judul-detail-penerimaan">
            <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
                <div>
                    <h2 id="judul-detail-penerimaan" class="h2">{{ $detail->no_gr }} - {{ $detail->po?->no_po ?? '-' }}</h2>
                    <p class="text-sm text-muted mt-1">
                        Tanggal terima {{ Format::tanggal($detail->tgl_terima) }} | Supplier {{ $detail->po?->supplier?->nama ?? '-' }}
                        | Lokasi {{ $detail->warehouse?->nama ?? '-' }} | Faktur {{ $detail->no_faktur_supplier }}
                        | Suhu {{ Format::qty($detail->suhu_terima) }} °C
                    </p>
                    <p class="text-sm text-muted mt-1">
                        Dicatat oleh {{ $detail->user?->nama ?? '-' }}
                        @if($detail->approver) | Diproses oleh {{ $detail->approver->nama }} pada {{ Format::tanggal($detail->tgl_approval) }} @endif
                    </p>
                </div>
                <div class="flex items-center gap-2 self-start">
                    <span class="badge {{ $detail->status->badgeClass() }}">{{ $detail->status->label() }}</span>
                    <button type="button" wire:click="tutupDetail" class="btn-secondary px-3">Tutup</button>
                </div>
            </div>

            @if($detail->status === \App\Enums\StatusPenerimaan::DITOLAK && $detail->alasan_tolak)
                <div class="alert-error" role="alert">Alasan penolakan: {{ $detail->alasan_tolak }}</div>
            @endif

            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Item</th>
                            <th class="text-right">Qty diterima</th>
                            <th class="text-right">Qty ditolak</th>
                            <th>No. batch</th>
                            <th>Tgl kedaluwarsa</th>
                            <th>Alasan tolak item</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($detail->items as $item)
                            <tr>
                                <td>{{ $item->item?->kode ?? '-' }} - {{ $item->item?->nama ?? '-' }}</td>
                                <td class="num">{{ Format::qty($item->qty_diterima, $item->item?->satuan_beli) }}</td>
                                <td class="num">{{ Format::qty($item->qty_ditolak, $item->item?->satuan_beli) }}</td>
                                <td>{{ $item->no_batch ?? '-' }}</td>
                                <td>{{ $item->tgl_kedaluwarsa ? Format::tanggal($item->tgl_kedaluwarsa) : '-' }}</td>
                                <td>{{ $item->alasan_tolak ?? '-' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="border-t border-border pt-4 space-y-3">
                <h3 class="h2">Bukti Penerimaan</h3>

                @if($detail->bukti_path)
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 border border-border rounded-lg p-4">
                        <div class="min-w-0">
                            <p class="text-sm font-medium text-ink break-all">{{ $detail->bukti_nama_asli ?? 'Bukti penerimaan' }}</p>
                            <p class="text-xs text-muted mt-1">
                                {{ strtoupper((string) ($detail->bukti_mime ?? '-')) }}
                                @if($detail->bukti_ukuran)
                                    | {{ number_format(((int) $detail->bukti_ukuran) / 1024, 1, ',', '.') }} KB
                                @endif
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 shrink-0">
                            <a href="{{ route('pembelian.penerimaan.bukti', $detail) }}" class="btn-secondary" target="_blank" rel="noopener">Unduh Bukti</a>
                            @if($bolehHapusBukti)
                                <button type="button" wire:click="hapusBuktiDetail"
                                        wire:confirm="Hapus bukti penerimaan {{ $detail->no_gr }}? Berkas akan dihapus permanen."
                                        wire:loading.attr="disabled" wire:target="hapusBuktiDetail"
                                        class="btn-danger px-3">Hapus Bukti</button>
                            @endif
                        </div>
                    </div>
                @else
                    <p class="text-sm text-muted">Belum ada bukti penerimaan yang diunggah.</p>
                @endif

                @if($bolehUnggahBukti)
                    <div class="grid grid-cols-1 lg:grid-cols-3 gap-3">
                        <div class="lg:col-span-2">
                            <label for="gr-bukti-detail" class="label">{{ $detail->bukti_path ? 'Ganti bukti penerimaan' : 'Unggah bukti penerimaan' }}</label>
                            <input id="gr-bukti-detail" type="file" wire:model="buktiDetail" class="input" accept=".pdf,.jpg,.jpeg,.png">
                            <p class="help">PDF, JPG, atau PNG, maksimal {{ (int) config('senju.bukti_penerimaan_maks_kb', 5120) }} KB. Disimpan privat.</p>
                            @error('buktiDetail') <p class="error">{{ $message }}</p> @enderror
                        </div>
                        <div class="flex items-start lg:items-end">
                            <button type="button" wire:click="simpanBuktiDetail"
                                    wire:loading.attr="disabled" wire:target="simpanBuktiDetail,buktiDetail"
                                    class="btn-primary w-full">{{ $detail->bukti_path ? 'Ganti Bukti' : 'Unggah Bukti' }}</button>
                        </div>
                    </div>
                @endif
            </div>

            @if($bolehSetujui)
                @error('approval')
                    <div class="alert-error" role="alert">{{ $message }}</div>
                @enderror

                <div class="border-t border-border pt-4 space-y-4">
                    <div class="flex flex-wrap items-center gap-3">
                        <button type="button" wire:click="setujui({{ $detail->id_gr }})"
                                wire:confirm="Setujui penerimaan {{ $detail->no_gr }}? Stok, batch, jurnal, dan harga beli terakhir akan diposting sekarang."
                                wire:loading.attr="disabled" wire:target="setujui"
                                class="btn-primary">Setujui &amp; Posting</button>
                        <p class="text-sm text-muted">Stok dan jurnal belum berubah sampai disetujui.</p>
                    </div>

                    @if($bolehTolak)
                        <div class="grid grid-cols-1 lg:grid-cols-3 gap-3">
                            <div class="lg:col-span-2">
                                <label for="alasan-penolakan" class="label">Alasan penolakan</label>
                                <input id="alasan-penolakan" type="text" wire:model="alasanPenolakan" class="input" maxlength="255"
                                       placeholder="Contoh: qty melebihi kesepakatan dengan supplier">
                                @error('alasanPenolakan') <p class="error">{{ $message }}</p> @enderror
                            </div>
                            <div class="flex items-start lg:items-end">
                                <button type="button" wire:click="tolak({{ $detail->id_gr }})"
                                        wire:confirm="Tolak penerimaan {{ $detail->no_gr }}? Penerimaan ditolak dan tidak dapat diposting."
                                        wire:loading.attr="disabled" wire:target="tolak"
                                        class="btn-danger w-full">Tolak Penerimaan</button>
                            </div>
                        </div>
                    @endif
                </div>
            @endif
        </section>
    @endif

    <div>
        <label for="cari-gr" class="sr-only">Cari penerimaan</label>
        <input id="cari-gr" type="search" wire:model.live.debounce.300ms="search" class="input md:max-w-sm"
               placeholder="Cari no. GR, PO, supplier, atau faktur">
    </div>

    @if($receipts->isEmpty())
        <div class="card text-center py-10">
            <p class="text-sm text-muted">Belum ada penerimaan barang yang cocok.</p>
        </div>
    @else
        <p wire:loading role="status" class="text-sm text-muted">Memuat data penerimaan...</p>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>No. GR</th>
                        <th>Tanggal</th>
                        <th>PO</th>
                        <th>Supplier</th>
                        <th>Lokasi</th>
                        <th>Faktur</th>
                        <th class="text-right">Suhu</th>
                        <th class="text-right">Item</th>
                        <th>Status bayar</th>
                        <th>Status penerimaan</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($receipts as $receipt)
                        <tr wire:key="gr-{{ $receipt->id_gr }}">
                            <td class="font-medium text-ink whitespace-nowrap">{{ $receipt->no_gr }}</td>
                            <td class="whitespace-nowrap">{{ Format::tanggal($receipt->tgl_terima) }}</td>
                            <td class="whitespace-nowrap">{{ $receipt->po?->no_po ?? '-' }}</td>
                            <td>{{ $receipt->po?->supplier?->nama ?? '-' }}</td>
                            <td>{{ $receipt->warehouse?->nama ?? '-' }}</td>
                            <td>{{ $receipt->no_faktur_supplier }}</td>
                            <td class="num">{{ Format::qty($receipt->suhu_terima) }} °C</td>
                            <td class="num">{{ $receipt->items_count }}</td>
                            <td>
                                <span class="badge {{ $receipt->status_bayar->badgeClass() }}">{{ $receipt->status_bayar->label() }}</span>
                            </td>
                            <td>
                                <span class="badge {{ $receipt->status->badgeClass() }}">{{ $receipt->status->label() }}</span>
                            </td>
                            <td>
                                <button type="button" wire:click="bukaDetail({{ $receipt->id_gr }})" class="btn-secondary px-3">
                                    {{ $receipt->status === \App\Enums\StatusPenerimaan::MENUNGGU_APPROVAL ? 'Tinjau' : 'Detail' }}
                                </button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $receipts->links() }}</div>
    @endif
</div>
