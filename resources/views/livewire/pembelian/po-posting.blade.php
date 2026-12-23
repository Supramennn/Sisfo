@use('App\Support\Format')

<div class="space-y-6">
    <div>
        <h1 class="h1">PO Posting</h1>
        <p class="text-sm text-muted mt-1">Posting Purchase Order berstatus draft agar terkirim dan terkunci.</p>
    </div>

    @error('po_posting')
        <div class="alert-error" role="alert">{{ $message }}</div>
    @enderror

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div>
            <label for="cari-po-posting" class="sr-only">Cari PO</label>
            <input id="cari-po-posting" type="search" wire:model.live.debounce.300ms="search" class="input"
                   placeholder="Cari nomor PO atau supplier">
        </div>
        <div>
            <label for="filter-status-po-posting" class="sr-only">Filter status PO</label>
            <select id="filter-status-po-posting" wire:model.live="filterStatus" class="input">
                <option value="">Semua status</option>
                @foreach($statusOptions as $opsi)
                    <option value="{{ $opsi->value }}">{{ $opsi->label() }}</option>
                @endforeach
            </select>
        </div>
    </div>

    @if($orders->isEmpty())
        <div class="card text-center py-10">
            <p class="text-sm text-muted">Belum ada PO yang cocok untuk diposting.</p>
        </div>
    @else
        <p wire:loading role="status" class="text-sm text-muted">Memuat data PO...</p>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>No. PO</th>
                        <th>Tanggal</th>
                        <th>Supplier</th>
                        <th class="text-right">Item</th>
                        <th class="text-right">Total</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($orders as $order)
                        <tr wire:key="po-posting-{{ $order->id_po }}">
                            <td class="font-medium text-ink whitespace-nowrap">{{ $order->no_po }}</td>
                            <td class="whitespace-nowrap">{{ Format::tanggal($order->tgl_po) }}</td>
                            <td>{{ $order->supplier?->nama ?? '-' }}</td>
                            <td class="num">{{ $order->items_count }}</td>
                            <td class="num">{{ Format::rupiah($order->total) }}</td>
                            <td><span class="badge {{ $order->status->badgeClass() }}">{{ $order->status->label() }}</span></td>
                            <td>
                                @can('kirim', $order)
                                    <button type="button" wire:click="posting({{ $order->id_po }})"
                                            wire:confirm="Posting {{ $order->no_po }}? PO akan dikirim dan tidak dapat diubah lagi."
                                            wire:loading.attr="disabled" class="btn-primary px-3">Posting</button>
                                @else
                                    <span class="text-sm text-muted">
                                        {{ $order->status->value === 'DRAFT' ? 'Hanya baca' : 'Sudah diposting' }}
                                    </span>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $orders->links() }}</div>
    @endif
</div>
