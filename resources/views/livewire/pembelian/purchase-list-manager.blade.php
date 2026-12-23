@use('App\Support\Format')
@use('App\Enums\StatusPurchaseList')

<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="h1">Purchase List</h1>
            <p class="text-sm text-muted mt-1">Kelola daftar pembelian per supplier lalu posting menjadi Purchase Order.</p>
        </div>
        @can('create', \App\Models\PurchaseList::class)
            @if(! $formOpen && ! $previewList && ! $previewForm)
                <button type="button" wire:click="bukaForm" class="btn-primary">New Purchase List</button>
            @endif
        @endcan
    </div>

    @error('purchase_list')
        <div class="alert-error" role="alert">{{ $message }}</div>
    @enderror

    @if($formOpen)
        <form wire:submit="simpanDraft" class="card space-y-5">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 class="h2">{{ $editingId ? 'Edit Purchase List' : 'New Purchase List' }}</h2>
                @if($editingId)
                    <p class="text-sm text-muted">Nomor purchase list tetap saat draft diperbarui.</p>
                @endif
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label for="pl-supplier" class="label">Supplier</label>
                    <select id="pl-supplier" wire:model="id_supplier" class="input" required>
                        <option value="">Pilih supplier</option>
                        @foreach($supplierOptions as $supplier)
                            <option value="{{ $supplier->id_supplier }}">{{ $supplier->nama }}</option>
                        @endforeach
                    </select>
                    @error('id_supplier') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="pl-tgl" class="label">Tanggal</label>
                    <input id="pl-tgl" type="date" wire:model="tgl" class="input" required>
                    @error('tgl') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="pl-catatan" class="label">Catatan</label>
                    <input id="pl-catatan" type="text" wire:model="catatan" class="input" maxlength="255">
                    @error('catatan') <p class="error">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <h3 class="h2">Item Pembelian</h3>
                    <button type="button" wire:click="tambahBaris" class="btn-secondary">Tambah Item</button>
                </div>

                @foreach($items as $index => $row)
                    @php
                        $subtotal = $this->subtotalBaris($index);
                        $itemTerpilih = ($row['id_item'] ?? '') !== ''
                            ? $itemOptions->firstWhere('id_item', (int) $row['id_item'])
                            : null;
                    @endphp

                    <div wire:key="pl-baris-{{ $index }}" class="border border-border rounded-lg p-4 space-y-3">
                        <div class="flex items-center justify-between gap-3">
                            <p class="text-sm font-semibold text-ink">Item {{ $index + 1 }}</p>
                            @if(count($items) > 1)
                                <button type="button" wire:click="hapusBaris({{ $index }})" class="btn-secondary px-3">Hapus baris</button>
                            @endif
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-12 gap-3">
                            <div class="md:col-span-4">
                                <label for="pl-item-{{ $index }}" class="label">Item</label>
                                <select id="pl-item-{{ $index }}" wire:model="items.{{ $index }}.id_item"
                                        wire:change="pilihItem({{ $index }})" class="input" required>
                                    <option value="">Pilih item</option>
                                    @foreach($itemOptions as $item)
                                        <option value="{{ $item->id_item }}">{{ $item->kode }} - {{ $item->nama }} ({{ $item->satuan_beli }})</option>
                                    @endforeach
                                </select>
                                @error("items.{$index}.id_item") <p class="error">{{ $message }}</p> @enderror
                            </div>
                            <div class="md:col-span-2">
                                <label for="pl-qty-{{ $index }}" class="label">
                                    Qty @if($itemTerpilih) ({{ $itemTerpilih->satuan_beli }}) @endif
                                </label>
                                <input id="pl-qty-{{ $index }}" type="text" inputmode="decimal"
                                       wire:model="items.{{ $index }}.qty" class="input" required>
                                @error("items.{$index}.qty") <p class="error">{{ $message }}</p> @enderror
                            </div>
                            <div class="md:col-span-3">
                                <label for="pl-harga-{{ $index }}" class="label">Harga satuan (Rp)</label>
                                <input id="pl-harga-{{ $index }}" type="text" inputmode="decimal"
                                       wire:model="items.{{ $index }}.harga" class="input" required>
                                @error("items.{$index}.harga") <p class="error">{{ $message }}</p> @enderror
                            </div>
                            <div class="md:col-span-3">
                                <label for="pl-catatan-{{ $index }}" class="label">Catatan item</label>
                                <input id="pl-catatan-{{ $index }}" type="text"
                                       wire:model="items.{{ $index }}.catatan" class="input" maxlength="255">
                                @error("items.{$index}.catatan") <p class="error">{{ $message }}</p> @enderror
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
                    Total: <span class="tabular-nums">{{ Format::rupiah($this->totalSementara()) }}</span>
                </p>
                <div class="flex flex-wrap gap-3">
                    <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="simpanDraft">Simpan Draft</button>
                    <button type="button" wire:click="pratinjauForm" class="btn-secondary">Preview</button>
                    <button type="button" wire:click="batal" class="btn-secondary">Batal</button>
                </div>
            </div>
        </form>
    @endif

    @if($previewForm)
        @php
            $totalPreview = $this->totalSementara();
            $supplierPreview = $supplierOptions->firstWhere('id_supplier', (int) $id_supplier);
        @endphp
        <section class="card space-y-4" aria-labelledby="judul-preview-pl">
            <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
                <div>
                    <h2 id="judul-preview-pl" class="h2">Preview Purchase List</h2>
                    <p class="text-sm text-muted mt-1">Draft belum tersimpan. Supplier: {{ $supplierPreview?->nama ?? '-' }} | Tanggal: {{ Format::tanggal($tgl) }}</p>
                </div>
                <span class="badge badge-muted self-start">Draft (belum tersimpan)</span>
            </div>

            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Item</th>
                            <th class="text-right">Qty</th>
                            <th class="text-right">Harga</th>
                            <th class="text-right">Subtotal</th>
                            <th>Catatan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($items as $index => $row)
                            @php $item = $itemOptions->firstWhere('id_item', (int) ($row['id_item'] ?? 0)); @endphp
                            <tr wire:key="preview-form-{{ $index }}">
                                <td>{{ $item?->kode }} - {{ $item?->nama }}</td>
                                <td class="num">{{ Format::qty($row['qty'] ?? '0', $item?->satuan_beli ?? '') }}</td>
                                <td class="num">{{ Format::rupiah($row['harga'] ?? '0') }}</td>
                                <td class="num">{{ Format::rupiah($this->subtotalBaris($index) ?? '0') }}</td>
                                <td>{{ ($row['catatan'] ?? '') !== '' ? $row['catatan'] : '-' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 border-t border-border pt-4">
                <p class="text-base font-semibold text-ink">Total: <span class="tabular-nums">{{ Format::rupiah($totalPreview) }}</span></p>
                <div class="flex flex-wrap gap-3">
                    <button type="button" wire:click="kembaliKeForm" class="btn-secondary">Kembali ke Form</button>
                    <button type="button" wire:click="tutupPratinjau" class="btn-secondary">Tutup</button>
                </div>
            </div>
        </section>
    @endif

    @if($previewList)
        <section class="card space-y-4" aria-labelledby="judul-preview-pl-tersimpan">
            <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
                <div>
                    <h2 id="judul-preview-pl-tersimpan" class="h2">Preview {{ $previewList->no_list }}</h2>
                    <p class="text-sm text-muted mt-1">
                        Supplier: {{ $previewList->supplier?->nama ?? '-' }} | Tanggal: {{ Format::tanggal($previewList->tgl) }}
                        @if($previewList->po) | PO: {{ $previewList->po->no_po }} @endif
                    </p>
                </div>
                <span class="badge {{ $previewList->status->badgeClass() }} self-start">{{ $previewList->status->label() }}</span>
            </div>

            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Item</th>
                            <th class="text-right">Qty</th>
                            <th class="text-right">Harga</th>
                            <th class="text-right">Subtotal</th>
                            <th>Catatan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($previewList->items as $line)
                            <tr wire:key="preview-line-{{ $line->id_purchase_list_item }}">
                                <td>{{ $line->item?->kode }} - {{ $line->item?->nama }}</td>
                                <td class="num">{{ Format::qty($line->qty, $line->item?->satuan_beli ?? '') }}</td>
                                <td class="num">{{ Format::rupiah($line->harga) }}</td>
                                <td class="num">{{ Format::rupiah($line->subtotal) }}</td>
                                <td>{{ $line->catatan ?? '-' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 border-t border-border pt-4">
                <p class="text-base font-semibold text-ink">Total: <span class="tabular-nums">{{ Format::rupiah($previewList->total) }}</span></p>
                <div class="flex flex-wrap gap-3">
                    @can('posting', $previewList)
                        <button type="button" wire:click="posting({{ $previewList->id_purchase_list }})"
                                wire:confirm="Posting {{ $previewList->no_list }}? Purchase list akan dikunci dan membuat Purchase Order."
                                wire:loading.attr="disabled" class="btn-primary">Posting</button>
                    @endcan
                    @can('update', $previewList)
                        <button type="button" wire:click="edit({{ $previewList->id_purchase_list }})" class="btn-secondary">Edit</button>
                    @endcan
                    <button type="button" wire:click="tutupPratinjau" class="btn-secondary">Tutup</button>
                </div>
            </div>
        </section>
    @endif

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div>
            <label for="cari-pl" class="sr-only">Cari purchase list</label>
            <input id="cari-pl" type="search" wire:model.live.debounce.300ms="search" class="input"
                   placeholder="Cari nomor purchase list atau supplier">
        </div>
        <div>
            <label for="filter-status-pl" class="sr-only">Filter status purchase list</label>
            <select id="filter-status-pl" wire:model.live="filterStatus" class="input">
                <option value="">Semua status</option>
                @foreach($statusOptions as $opsi)
                    <option value="{{ $opsi->value }}">{{ $opsi->label() }}</option>
                @endforeach
            </select>
        </div>
    </div>

    @if($lists->isEmpty())
        <div class="card text-center space-y-3 py-10">
            <p class="text-sm text-muted">Belum ada purchase list yang cocok.</p>
            @can('create', \App\Models\PurchaseList::class)
                @if(! $formOpen && ! $previewList && ! $previewForm)
                    <button type="button" wire:click="bukaForm" class="btn-primary">New Purchase List</button>
                @endif
            @endcan
        </div>
    @else
        <p wire:loading role="status" class="text-sm text-muted">Memuat data purchase list...</p>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>No. List</th>
                        <th>Tanggal</th>
                        <th>Supplier</th>
                        <th class="text-right">Item</th>
                        <th class="text-right">Total</th>
                        <th>Status</th>
                        <th>No. PO</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($lists as $list)
                        <tr wire:key="pl-{{ $list->id_purchase_list }}">
                            <td class="font-medium text-ink whitespace-nowrap">{{ $list->no_list }}</td>
                            <td class="whitespace-nowrap">{{ Format::tanggal($list->tgl) }}</td>
                            <td>{{ $list->supplier?->nama ?? '-' }}</td>
                            <td class="num">{{ $list->items_count }}</td>
                            <td class="num">{{ Format::rupiah($list->total) }}</td>
                            <td><span class="badge {{ $list->status->badgeClass() }}">{{ $list->status->label() }}</span></td>
                            <td>{{ $list->po?->no_po ?? '-' }}</td>
                            <td>
                                <div class="flex flex-wrap gap-2">
                                    <button type="button" wire:click="pratinjau({{ $list->id_purchase_list }})" class="btn-secondary px-3">Preview</button>
                                    @can('update', $list)
                                        <button type="button" wire:click="edit({{ $list->id_purchase_list }})" class="btn-secondary px-3">Edit</button>
                                    @endcan
                                    @can('posting', $list)
                                        <button type="button" wire:click="posting({{ $list->id_purchase_list }})"
                                                wire:confirm="Posting {{ $list->no_list }}? Purchase list akan dikunci dan membuat Purchase Order."
                                                wire:loading.attr="disabled" class="btn-primary px-3">Posting</button>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $lists->links() }}</div>
    @endif
</div>
