@use('App\Support\Format')

<div class="space-y-6">
    <div>
        <h1 class="h1">PO Analysis</h1>
        <p class="text-sm text-muted mt-1">Analisis qty pesanan, penerimaan, penolakan, dan sisa per item PO.</p>
    </div>

    <div class="card">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div>
                <label for="analisis-supplier" class="label">Supplier</label>
                <select id="analisis-supplier" wire:model.live="id_supplier" class="input">
                    <option value="">Semua supplier</option>
                    @foreach($supplierOptions as $supplier)
                        <option value="{{ $supplier->id_supplier }}">{{ $supplier->nama }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="analisis-status" class="label">Status</label>
                <select id="analisis-status" wire:model.live="status" class="input">
                    <option value="">Semua status</option>
                    @foreach($statusOptions as $opsi)
                        <option value="{{ $opsi->value }}">{{ $opsi->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="analisis-dari" class="label">Dari tanggal</label>
                <input id="analisis-dari" type="date" wire:model.live="dari" class="input">
            </div>
            <div>
                <label for="analisis-sampai" class="label">Sampai tanggal</label>
                <input id="analisis-sampai" type="date" wire:model.live="sampai" class="input">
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
            <p class="text-xs uppercase tracking-wide text-muted">Nilai PO</p>
            <p class="text-2xl font-semibold text-ink tabular-nums">{{ Format::rupiah($data['total_nilai_po']) }}</p>
        </div>
        <div class="card">
            <p class="text-xs uppercase tracking-wide text-muted">Qty diterima</p>
            <p class="text-2xl font-semibold text-ink tabular-nums">{{ Format::qty($data['total_diterima']) }}</p>
        </div>
        <div class="card">
            <p class="text-xs uppercase tracking-wide text-muted">Sisa pesanan</p>
            <p class="text-2xl font-semibold text-ink tabular-nums">{{ Format::qty($data['total_sisa']) }}</p>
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
                        <th>Tanggal</th>
                        <th>Supplier</th>
                        <th>Item</th>
                        <th class="text-right">Qty PO</th>
                        <th class="text-right">Diterima</th>
                        <th class="text-right">Ditolak</th>
                        <th class="text-right">Sisa</th>
                        <th class="text-right">Nilai sisa</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($data['rows'] as $row)
                        <tr wire:key="analisis-{{ $row['id_po'] }}-{{ $row['id_item'] }}">
                            <td class="font-medium text-ink whitespace-nowrap">{{ $row['no_po'] }}</td>
                            <td class="whitespace-nowrap">{{ Format::tanggal($row['tgl_po']) }}</td>
                            <td>{{ $row['supplier'] }}</td>
                            <td>
                                <p class="font-medium text-ink">{{ $row['nama'] }}</p>
                                <p class="text-xs text-muted">{{ $row['kode'] }} | {{ $row['satuan'] }}</p>
                            </td>
                            <td class="num">{{ Format::qty($row['qty_po'], $row['satuan']) }}</td>
                            <td class="num">{{ Format::qty($row['qty_diterima'], $row['satuan']) }}</td>
                            <td class="num">{{ Format::qty($row['qty_ditolak'], $row['satuan']) }}</td>
                            <td class="num font-medium text-ink">{{ Format::qty($row['sisa'], $row['satuan']) }}</td>
                            <td class="num">{{ Format::rupiah($row['nilai_sisa']) }}</td>
                            <td><span class="badge {{ $row['status_badge'] }}">{{ $row['status_label'] }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
