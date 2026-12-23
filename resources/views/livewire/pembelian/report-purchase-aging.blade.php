@use('App\Support\Format')

<div class="space-y-6">
    <div>
        <h1 class="h1">Report Purchase Aging</h1>
        <p class="text-sm text-muted mt-1">Umur hutang pembelian per penerimaan barang hingga {{ Format::tanggal($data['tanggal']) }}.</p>
    </div>

    <div class="card flex flex-col sm:flex-row sm:items-end gap-3">
        <div class="sm:max-w-sm w-full">
            <label for="aging-supplier" class="label">Supplier</label>
            <select id="aging-supplier" wire:model.live="id_supplier" class="input">
                <option value="">Semua supplier</option>
                @foreach($supplierOptions as $supplier)
                    <option value="{{ $supplier->id_supplier }}">{{ $supplier->nama }}</option>
                @endforeach
            </select>
        </div>
        <button type="button" wire:click="resetFilter" class="btn-secondary">Hapus filter</button>
    </div>

    <section class="space-y-3" aria-labelledby="judul-ringkasan-aging">
        <h2 id="judul-ringkasan-aging" class="h2">Ringkasan per supplier</h2>
        @if($data['ringkasan'] === [])
            <div class="card text-center py-8">
                <p class="text-sm text-muted">Tidak ada hutang pembelian yang belum lunas.</p>
            </div>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Supplier</th>
                            @foreach($data['buckets'] as $label)
                                <th class="text-right">{{ $label }}</th>
                            @endforeach
                            <th class="text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($data['ringkasan'] as $baris)
                            <tr wire:key="aging-ringkasan-{{ $baris['id_supplier'] }}">
                                <td class="font-medium text-ink">{{ $baris['supplier'] }}</td>
                                @foreach(array_keys($data['buckets']) as $bucket)
                                    <td class="num">{{ Format::rupiah($baris[$bucket]) }}</td>
                                @endforeach
                                <td class="num font-medium text-ink">{{ Format::rupiah($baris['total']) }}</td>
                            </tr>
                        @endforeach
                        <tr class="font-semibold">
                            <td>Total</td>
                            @foreach(array_keys($data['buckets']) as $bucket)
                                <td class="num">{{ Format::rupiah($data['total'][$bucket]) }}</td>
                            @endforeach
                            <td class="num">{{ Format::rupiah($data['total']['total']) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="space-y-3" aria-labelledby="judul-detail-aging">
        <h2 id="judul-detail-aging" class="h2">Detail per penerimaan</h2>
        @if($data['rows'] === [])
            <div class="card text-center py-8">
                <p class="text-sm text-muted">Tidak ada detail hutang yang belum lunas.</p>
            </div>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>No. GR</th>
                            <th>No. PO</th>
                            <th>Supplier</th>
                            <th>Tanggal terima</th>
                            <th>Jatuh tempo</th>
                            <th class="text-right">Total</th>
                            <th class="text-right">Dibayar</th>
                            <th class="text-right">Sisa</th>
                            <th class="text-right">Terlambat</th>
                            <th>Bucket</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($data['rows'] as $row)
                            <tr wire:key="aging-row-{{ $row['id_gr'] }}">
                                <td class="font-medium text-ink whitespace-nowrap">{{ $row['no_gr'] }}</td>
                                <td class="whitespace-nowrap">{{ $row['no_po'] }}</td>
                                <td>{{ $row['supplier'] }}</td>
                                <td class="whitespace-nowrap">{{ Format::tanggal($row['tgl_terima']) }}</td>
                                <td class="whitespace-nowrap">{{ Format::tanggal($row['jatuh_tempo']) }}</td>
                                <td class="num">{{ Format::rupiah($row['total']) }}</td>
                                <td class="num">{{ Format::rupiah($row['dibayar']) }}</td>
                                <td class="num font-medium text-ink">{{ Format::rupiah($row['sisa']) }}</td>
                                <td class="num">{{ $row['terlambat'] }} hari</td>
                                <td><span class="badge {{ $row['bucket'] === 'belum' ? 'badge-muted' : ($row['bucket'] === 'lebih_90' ? 'badge-danger' : 'badge-warning') }}">{{ $row['bucket_label'] }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</div>
