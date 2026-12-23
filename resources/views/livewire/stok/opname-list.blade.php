@use('App\Support\Format')

<div class="space-y-6">
    <div>
        <h1 class="h1">Stock Opname List</h1>
        <p class="text-sm text-muted mt-1">Laporan opening qty, qty masuk, qty stok, dan qty keluar per item dan lokasi.</p>
    </div>

    <div class="card">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div>
                <label for="opname-list-warehouse" class="label">Lokasi simpan</label>
                <select id="opname-list-warehouse" wire:model.live="id_warehouse" class="input">
                    <option value="">Semua lokasi</option>
                    @foreach($warehouseOptions as $warehouse)
                        <option value="{{ $warehouse->id_warehouse }}">{{ $warehouse->nama }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="opname-list-dari" class="label">Dari tanggal</label>
                <input id="opname-list-dari" type="date" wire:model.live="dari" class="input">
            </div>
            <div>
                <label for="opname-list-sampai" class="label">Sampai tanggal</label>
                <input id="opname-list-sampai" type="date" wire:model.live="sampai" class="input">
            </div>
            <div class="flex items-end">
                <button type="button" wire:click="resetFilter" class="btn-secondary">Reset</button>
            </div>
        </div>
    </div>

    @if($galat)
        <div class="alert-error" role="alert">{{ $galat }}</div>
    @endif

    @if($detailJudul)
        <section class="card space-y-4" aria-labelledby="judul-detail-opname-list">
            <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
                <div>
                    <h2 id="judul-detail-opname-list" class="h2">Report {{ $detailJudul }}</h2>
                    <p class="text-sm text-muted mt-1">Periode {{ Format::tanggal($data['dari']) }} - {{ Format::tanggal($data['sampai']) }}</p>
                </div>
                <button type="button" wire:click="tutupDetail" class="btn-secondary">Tutup</button>
            </div>

            @if($detailRows === [])
                <p class="text-sm text-muted">Tidak ada mutasi pada periode ini.</p>
            @else
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Tanggal</th>
                                <th>Tipe</th>
                                <th>Batch</th>
                                <th class="text-right">Qty</th>
                                <th class="text-right">Nilai</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($detailRows as $mutasi)
                                <tr wire:key="mutasi-{{ $mutasi['id_mutasi'] }}">
                                    <td class="whitespace-nowrap">{{ Format::tanggal($mutasi['tgl']) }}</td>
                                    <td>{{ $mutasi['tipe'] }}</td>
                                    <td>{{ $mutasi['no_batch'] }}</td>
                                    <td class="num">{{ Format::qty($mutasi['qty']) }}</td>
                                    <td class="num">{{ Format::rupiah($mutasi['nilai']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @endif

    @if($data['rows'] === [])
        <div class="card text-center py-10">
            <p class="text-sm text-muted">Belum ada data stok pada periode ini.</p>
        </div>
    @else
        <p wire:loading role="status" class="text-sm text-muted">Memuat data stock opname list...</p>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Item</th>
                        <th>Lokasi</th>
                        <th class="text-right">Opening Qty</th>
                        <th class="text-right">Qty In</th>
                        <th class="text-right">Qty Stock</th>
                        <th class="text-right">Qty Out</th>
                        <th>Report</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($data['rows'] as $row)
                        <tr wire:key="opname-list-{{ $row['id_item'] }}-{{ $row['id_warehouse'] }}">
                            <td>
                                <p class="font-medium text-ink">{{ $row['nama'] }}</p>
                                <p class="text-xs text-muted">{{ $row['kode'] }} | {{ $row['satuan'] }}</p>
                            </td>
                            <td>{{ $row['warehouse'] }}</td>
                            <td class="num">{{ Format::qty($row['opening'], $row['satuan']) }}</td>
                            <td class="num">{{ Format::qty($row['in'], $row['satuan']) }}</td>
                            <td class="num font-medium text-ink">{{ Format::qty($row['stock'], $row['satuan']) }}</td>
                            <td class="num">{{ Format::qty($row['out'], $row['satuan']) }}</td>
                            <td>
                                <button type="button" wire:click="pilihDetail({{ $row['id_item'] }}, {{ $row['id_warehouse'] }})"
                                        class="btn-secondary px-3">Report</button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
