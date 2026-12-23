@use('App\Support\Format')

<div class="space-y-6">
    <div>
        <h1 class="h1">Report PO</h1>
        <p class="text-sm text-muted mt-1">Rekap Purchase Order beserta realisasi penerimaan barang.</p>
    </div>

    <div class="card">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div>
                <label for="report-po-supplier" class="label">Supplier</label>
                <select id="report-po-supplier" wire:model.live="id_supplier" class="input">
                    <option value="">Semua supplier</option>
                    @foreach($supplierOptions as $supplier)
                        <option value="{{ $supplier->id_supplier }}">{{ $supplier->nama }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="report-po-status" class="label">Status</label>
                <select id="report-po-status" wire:model.live="status" class="input">
                    <option value="">Semua status</option>
                    @foreach($statusOptions as $opsi)
                        <option value="{{ $opsi->value }}">{{ $opsi->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="report-po-dari" class="label">Dari tanggal</label>
                <input id="report-po-dari" type="date" wire:model.live="dari" class="input">
            </div>
            <div>
                <label for="report-po-sampai" class="label">Sampai tanggal</label>
                <input id="report-po-sampai" type="date" wire:model.live="sampai" class="input">
            </div>
        </div>
        <div class="mt-3">
            <button type="button" wire:click="resetFilter" class="btn-secondary">Hapus filter</button>
        </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
        <div class="card">
            <p class="text-xs uppercase tracking-wide text-muted">Jumlah PO</p>
            <p class="text-2xl font-semibold text-ink tabular-nums">{{ $data['total_po'] }}</p>
        </div>
        <div class="card">
            <p class="text-xs uppercase tracking-wide text-muted">Total nilai PO</p>
            <p class="text-2xl font-semibold text-ink tabular-nums">{{ Format::rupiah($data['total_nilai']) }}</p>
        </div>
        <div class="card">
            <p class="text-xs uppercase tracking-wide text-muted">Qty diterima</p>
            <p class="text-2xl font-semibold text-ink tabular-nums">{{ Format::qty($data['total_qty_diterima']) }}</p>
        </div>
        <div class="card">
            <p class="text-xs uppercase tracking-wide text-muted">Nilai diterima</p>
            <p class="text-2xl font-semibold text-ink tabular-nums">{{ Format::rupiah($data['total_nilai_diterima']) }}</p>
        </div>
    </div>

    @if($data['rows'] === [])
        <div class="card text-center py-10">
            <p class="text-sm text-muted">Belum ada data PO yang cocok dengan filter.</p>
        </div>
    @else
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>No. PO</th>
                        <th>Tanggal PO</th>
                        <th>Dibutuhkan</th>
                        <th>Supplier</th>
                        <th class="text-right">Item</th>
                        <th class="text-right">Penerimaan</th>
                        <th class="text-right">Qty diterima</th>
                        <th class="text-right">Nilai diterima</th>
                        <th class="text-right">Total PO</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($data['rows'] as $row)
                        <tr wire:key="report-po-{{ $row['id_po'] }}">
                            <td class="font-medium text-ink whitespace-nowrap">{{ $row['no_po'] }}</td>
                            <td class="whitespace-nowrap">{{ Format::tanggal($row['tgl_po']) }}</td>
                            <td class="whitespace-nowrap">{{ Format::tanggal($row['tgl_dibutuhkan']) }}</td>
                            <td>{{ $row['supplier'] }}</td>
                            <td class="num">{{ $row['jumlah_item'] }}</td>
                            <td class="num">{{ $row['jumlah_penerimaan'] }}</td>
                            <td class="num">{{ Format::qty($row['qty_diterima']) }}</td>
                            <td class="num">{{ Format::rupiah($row['nilai_diterima']) }}</td>
                            <td class="num">{{ Format::rupiah($row['total']) }}</td>
                            <td><span class="badge {{ $row['status_badge'] }}">{{ $row['status_label'] }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
