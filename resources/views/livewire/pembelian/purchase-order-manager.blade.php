@use('App\Support\Format')

<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="h1">Purchase Order</h1>
            <p class="text-sm text-muted mt-1">Buat dan kirim PO ke supplier. Harga acuan mengikuti harga beli terakhir.</p>
        </div>
        @can('create', \App\Models\PurchaseOrder::class)
            @if(! $formOpen)
                <button type="button" wire:click="bukaForm" class="btn-primary">Buat PO</button>
            @endif
        @endcan
    </div>

    @error('po')
        <div class="alert-error" role="alert">{{ $message }}</div>
    @enderror

    @if($formOpen)
        <form wire:submit="simpanDraft" class="card space-y-5">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 class="h2">{{ $editingId ? 'Ubah Draf PO' : 'Buat Purchase Order' }}</h2>
                @if($editingId)
                    <p class="text-sm text-muted">Nomor PO tetap saat draf diperbarui.</p>
                @endif
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label for="id_supplier" class="label">Supplier</label>
                    <select id="id_supplier" wire:model="id_supplier" class="input" required>
                        <option value="">Pilih supplier</option>
                        @foreach($supplierOptions as $supplier)
                            <option value="{{ $supplier->id_supplier }}">{{ $supplier->nama }}</option>
                        @endforeach
                    </select>
                    @error('id_supplier') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="tgl_po" class="label">Tanggal PO</label>
                    <input id="tgl_po" type="date" wire:model="tgl_po" class="input" required>
                    @error('tgl_po') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="tgl_dibutuhkan" class="label">Tanggal dibutuhkan</label>
                    <input id="tgl_dibutuhkan" type="date" wire:model="tgl_dibutuhkan" class="input" required>
                    @error('tgl_dibutuhkan') <p class="error">{{ $message }}</p> @enderror
                </div>
            </div>

            @if(isset($errors) && $errors->has('items'))
                <p class="error">{{ $errors->first('items') }}</p>
            @endif

            <div class="space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <h3 class="h2">Item Pesanan</h3>
                    <button type="button" wire:click="tambahBaris" class="btn-secondary">Tambah Item</button>
                </div>

                @foreach($items as $index => $row)
                    @php
                        $indikator = $this->indikatorHarga($index);
                        $subtotal = $this->subtotalBaris($index);
                        $itemTerpilih = ($row['id_item'] ?? '') !== ''
                            ? $itemOptions->firstWhere('id_item', (int) $row['id_item'])
                            : null;
                    @endphp

                    <div wire:key="po-baris-{{ $index }}" class="border border-border rounded-lg p-4 space-y-3">
                        <div class="flex items-center justify-between gap-3">
                            <p class="text-sm font-semibold text-ink">Item {{ $index + 1 }}</p>
                            @if(count($items) > 1)
                                <button type="button" wire:click="hapusBaris({{ $index }})" class="btn-secondary px-3">Hapus baris</button>
                            @endif
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-12 gap-3">
                            <div class="md:col-span-5">
                                <label for="item-{{ $index }}" class="label">Item</label>
                                <select id="item-{{ $index }}" wire:model="items.{{ $index }}.id_item"
                                        wire:change="pilihItem({{ $index }})" class="input" required>
                                    <option value="">Pilih item</option>
                                    @foreach($itemOptions as $item)
                                        <option value="{{ $item->id_item }}">
                                            {{ $item->kode }} - {{ $item->nama }} ({{ $item->satuan_beli }})
                                        </option>
                                    @endforeach
                                </select>
                                @error("items.{$index}.id_item") <p class="error">{{ $message }}</p> @enderror
                            </div>
                            <div class="md:col-span-3">
                                <label for="qty-{{ $index }}" class="label">
                                    Qty @if($itemTerpilih) ({{ $itemTerpilih->satuan_beli }}) @endif
                                </label>
                                <input id="qty-{{ $index }}" type="text" inputmode="decimal"
                                       wire:model="items.{{ $index }}.qty" class="input" required>
                                @error("items.{$index}.qty") <p class="error">{{ $message }}</p> @enderror
                            </div>
                            <div class="md:col-span-4">
                                <label for="harga-{{ $index }}" class="label">Harga satuan (Rp)</label>
                                <input id="harga-{{ $index }}" type="text" inputmode="decimal"
                                       wire:model="items.{{ $index }}.harga" class="input" required>
                                @if($indikator)
                                    <p class="help">
                                        Harga acuan {{ Format::rupiah($indikator['acuan']) }}
                                        <span class="badge {{ $indikator['arah'] === 'naik' ? 'badge-info' : ($indikator['arah'] === 'turun' ? 'badge-success' : 'badge-muted') }}">
                                            {{ ucfirst($indikator['arah']) }}
                                        </span>
                                    </p>
                                @else
                                    <p class="help">Pilih item untuk melihat harga acuan terakhir.</p>
                                @endif
                                @error("items.{$index}.harga") <p class="error">{{ $message }}</p> @enderror
                            </div>
                        </div>

                        <p class="text-sm text-muted">
                            Subtotal:
                            <span class="font-semibold text-ink tabular-nums">{{ $subtotal !== null ? Format::rupiah($subtotal) : '-' }}</span>
                        </p>
                    </div>
                @endforeach
            </div>

            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 border-t border-border pt-4">
                <p class="text-base font-semibold text-ink">
                    Total PO: <span class="tabular-nums">{{ Format::rupiah($this->totalSementara()) }}</span>
                </p>
                <div class="flex flex-wrap gap-3">
                    <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="simpanDraft">
                        <span wire:loading.remove wire:target="simpanDraft">Simpan Draf</span>
                        <span wire:loading wire:target="simpanDraft">Menyimpan...</span>
                    </button>
                    <button type="button" wire:click="batal" class="btn-secondary">Batal</button>
                </div>
            </div>
        </form>
    @endif

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div>
            <label for="cari-po" class="sr-only">Cari purchase order</label>
            <input id="cari-po" type="search" wire:model.live.debounce.300ms="search" class="input"
                   placeholder="Cari nomor PO atau supplier">
        </div>
        <div>
            <label for="filter-status-po" class="sr-only">Filter status PO</label>
            <select id="filter-status-po" wire:model.live="filterStatus" class="input">
                <option value="">Semua status</option>
                @foreach($statusOptions as $opsi)
                    <option value="{{ $opsi->value }}">{{ $opsi->value }}</option>
                @endforeach
            </select>
        </div>
    </div>

    @if($orders->isEmpty())
        <div class="card text-center space-y-3 py-10">
            <p class="text-sm text-muted">Belum ada PO yang cocok. Buat draf PO untuk mulai memesan bahan.</p>
            @can('create', \App\Models\PurchaseOrder::class)
                @if(! $formOpen)
                    <button type="button" wire:click="bukaForm" class="btn-primary">Buat PO</button>
                @endif
            @endcan
        </div>
    @else
        <p wire:loading role="status" class="text-sm text-muted">Memuat data purchase order...</p>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>No. PO</th>
                        <th>Tanggal</th>
                        <th>Supplier</th>
                        <th>Dibutuhkan</th>
                        <th class="text-right">Total</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($orders as $order)
                        @php
                            $bisaUbah = auth()->user()->can('update', $order);
                            $bisaKirim = auth()->user()->can('kirim', $order);
                            $bisaBatalkan = $order->receipts_count === 0 && auth()->user()->can('batalkan', $order);
                        @endphp
                        <tr wire:key="po-{{ $order->id_po }}">
                            <td class="font-medium text-ink whitespace-nowrap">{{ $order->no_po }}</td>
                            <td class="whitespace-nowrap">{{ Format::tanggal($order->tgl_po) }}</td>
                            <td>{{ $order->supplier?->nama ?? '-' }}</td>
                            <td class="whitespace-nowrap">{{ Format::tanggal($order->tgl_dibutuhkan) }}</td>
                            <td class="num">{{ Format::rupiah($order->total) }}</td>
                            <td>
                                <span class="badge {{ $order->status->badgeClass() }}">{{ $order->status->value }}</span>
                            </td>
                            <td>
                                @if($bisaUbah || $bisaKirim || $bisaBatalkan)
                                    <div class="flex flex-wrap gap-2">
                                        @if($bisaUbah)
                                            <button type="button" wire:click="edit({{ $order->id_po }})" class="btn-secondary px-3">Ubah</button>
                                        @endif
                                        @if($bisaKirim)
                                            <button type="button" wire:click="kirim({{ $order->id_po }})"
                                                    wire:confirm="Kirim {{ $order->no_po }}? Setelah dikirim, PO terkunci dan tidak dapat diubah."
                                                    wire:loading.attr="disabled" class="btn-primary px-3">Kirim</button>
                                        @endif
                                        @if($bisaBatalkan)
                                            <button type="button" wire:click="batalkan({{ $order->id_po }})"
                                                    wire:confirm="Batalkan {{ $order->no_po }}? PO berstatus BATAL tidak dapat dikirim lagi."
                                                    wire:loading.attr="disabled" class="btn-danger px-3">Batalkan</button>
                                        @endif
                                    </div>
                                @else
                                    <span class="text-sm text-muted">
                                        {{ auth()->user()->hasRole(\App\Enums\Peran::PURCHASING) ? 'Terkunci' : 'Hanya baca' }}
                                    </span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $orders->links() }}</div>
    @endif
</div>
