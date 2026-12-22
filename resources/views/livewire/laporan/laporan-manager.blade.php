@use('App\Support\Format')

<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="h1">Laporan</h1>
            <p class="text-sm text-muted mt-1">Laba rugi, neraca, kartu stok, dan HPP per menu. Pilih periode lalu tinjau atau ekspor laporan.</p>
        </div>
    </div>

    @if($notifikasi !== [])
        <section class="card space-y-3" aria-labelledby="judul-notifikasi-laporan">
            <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                <h2 id="judul-notifikasi-laporan" class="h2">Notifikasi Laporan</h2>
                @if(collect($notifikasi)->contains('status', 'proses'))
                    <p wire:poll.2s class="text-xs text-muted">Memperbarui status ekspor...</p>
                @endif
            </div>
            <ul class="divide-y divide-border border-t border-border">
                @foreach($notifikasi as $notif)
                    <li class="py-3 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between" wire:key="notif-{{ $notif['token'] }}">
                        <div>
                            <p class="text-sm font-semibold text-ink">{{ $notif['label'] }}</p>
                            <p class="text-xs text-muted">{{ $notif['dibuat'] }} | {{ $notif['pesan'] }}</p>
                        </div>
                        <div class="flex items-center gap-2">
                            @if($notif['status'] === 'siap')
                                <a href="{{ route('laporan.unduh', $notif['token']) }}" class="btn-primary px-3">Unduh {{ strtoupper($notif['format']) }}</a>
                            @elseif($notif['status'] === 'proses')
                                <span class="badge badge-warning">Diproses</span>
                            @else
                                <span class="badge badge-danger">Gagal</span>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <div class="card space-y-4">
        <div class="flex flex-wrap gap-2" role="tablist" aria-label="Jenis laporan">
            <button type="button" wire:click="setTab('laba_rugi')" aria-pressed="{{ $tab === 'laba_rugi' ? 'true' : 'false' }}"
                    class="{{ $tab === 'laba_rugi' ? 'btn-primary' : 'btn-secondary' }}">Laba Rugi</button>
            <button type="button" wire:click="setTab('neraca')" aria-pressed="{{ $tab === 'neraca' ? 'true' : 'false' }}"
                    class="{{ $tab === 'neraca' ? 'btn-primary' : 'btn-secondary' }}">Neraca</button>
            <button type="button" wire:click="setTab('kartu_stok')" aria-pressed="{{ $tab === 'kartu_stok' ? 'true' : 'false' }}"
                    class="{{ $tab === 'kartu_stok' ? 'btn-primary' : 'btn-secondary' }}">Kartu Stok</button>
            <button type="button" wire:click="setTab('hpp_menu')" aria-pressed="{{ $tab === 'hpp_menu' ? 'true' : 'false' }}"
                    class="{{ $tab === 'hpp_menu' ? 'btn-primary' : 'btn-secondary' }}">HPP per Menu</button>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div>
                <label for="laporan-periode" class="label">Periode</label>
                <select id="laporan-periode" wire:model.live="idPeriode" class="input">
                    <option value="">Pilih periode</option>
                    @foreach($periods as $opsi)
                        <option value="{{ $opsi->id_periode }}">{{ Format::bulan($opsi->bulan) }} {{ $opsi->tahun }} ({{ $opsi->status->value }})</option>
                    @endforeach
                </select>
            </div>

            @if($tab === 'kartu_stok')
                <div>
                    <label for="laporan-item" class="label">Item</label>
                    <select id="laporan-item" wire:model.live="idItem" class="input">
                        <option value="">Pilih item</option>
                        @foreach($items as $item)
                            <option value="{{ $item->id_item }}">{{ $item->kode }} - {{ $item->nama }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="laporan-warehouse" class="label">Lokasi simpan (opsional)</label>
                    <select id="laporan-warehouse" wire:model.live="idWarehouse" class="input">
                        <option value="">Semua lokasi</option>
                        @foreach($warehouses as $warehouse)
                            <option value="{{ $warehouse->id_warehouse }}">{{ $warehouse->nama }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
        </div>

        <div class="flex flex-wrap gap-3">
            <button type="button" wire:click="eksporExcel" class="btn-secondary" wire:loading.attr="disabled" wire:target="eksporExcel" @if(! $period) disabled @endif>
                <span wire:loading.remove wire:target="eksporExcel">Ekspor Excel</span>
                <span wire:loading wire:target="eksporExcel">Menyiapkan...</span>
            </button>
            <button type="button" wire:click="eksporPdf" class="btn-secondary" wire:loading.attr="disabled" wire:target="eksporPdf" @if(! $period) disabled @endif>
                <span wire:loading.remove wire:target="eksporPdf">Ekspor PDF</span>
                <span wire:loading wire:target="eksporPdf">Menyiapkan...</span>
            </button>
        </div>

        @error('laporan')
            <div class="alert-error" role="alert">{{ $message }}</div>
        @enderror
    </div>

    @if(! $period)
        <div class="card text-center py-10">
            <p class="text-sm text-muted">Belum ada periode akuntansi. Buat periode terlebih dahulu di menu COA dan Periode.</p>
        </div>
    @elseif($tab === 'laba_rugi' && $laporan)
        <section class="space-y-4" aria-labelledby="judul-laba-rugi">
            <div class="flex flex-col gap-1 sm:flex-row sm:items-baseline sm:justify-between">
                <h2 id="judul-laba-rugi" class="h2">Laba Rugi {{ $laporan['label'] }}</h2>
                <p class="text-sm text-muted">{{ Format::tanggal($laporan['awal']) }} - {{ Format::tanggal($laporan['akhir']) }}</p>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <div class="card">
                    <p class="text-sm text-muted">Total pendapatan</p>
                    <p class="text-2xl font-semibold text-ink tabular-nums mt-1">{{ Format::rupiah($laporan['total_pendapatan']) }}</p>
                </div>
                <div class="card">
                    <p class="text-sm text-muted">Total beban</p>
                    <p class="text-2xl font-semibold text-ink tabular-nums mt-1">{{ Format::rupiah($laporan['total_beban']) }}</p>
                </div>
                <div class="card">
                    <p class="text-sm text-muted">Laba (rugi) bersih</p>
                    <p class="text-2xl font-semibold tabular-nums mt-1 {{ str_starts_with($laporan['laba'], '-') ? 'text-danger' : 'text-ink' }}">{{ Format::rupiah($laporan['laba']) }}</p>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                <div class="card space-y-3">
                    <h3 class="font-semibold text-ink">Pendapatan</h3>
                    @if($laporan['pendapatan'] === [])
                        <p class="text-sm text-muted">Belum ada pendapatan pada periode ini.</p>
                    @else
                        <div class="table-wrap">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th scope="col">Kode</th>
                                        <th scope="col">Akun</th>
                                        <th scope="col" class="text-right">Jumlah</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($laporan['pendapatan'] as $baris)
                                        <tr>
                                            <td class="font-medium text-ink whitespace-nowrap">{{ $baris['kode'] }}</td>
                                            <td>{{ $baris['nama'] }}</td>
                                            <td class="num">{{ Format::rupiah($baris['saldo']) }}</td>
                                        </tr>
                                    @endforeach
                                    <tr class="bg-surface-alt font-semibold">
                                        <td colspan="2">Total Pendapatan</td>
                                        <td class="num">{{ Format::rupiah($laporan['total_pendapatan']) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>

                <div class="card space-y-3">
                    <h3 class="font-semibold text-ink">Beban</h3>
                    @if($laporan['beban'] === [])
                        <p class="text-sm text-muted">Belum ada beban pada periode ini.</p>
                    @else
                        <div class="table-wrap">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th scope="col">Kode</th>
                                        <th scope="col">Akun</th>
                                        <th scope="col" class="text-right">Jumlah</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($laporan['beban'] as $baris)
                                        <tr>
                                            <td class="font-medium text-ink whitespace-nowrap">{{ $baris['kode'] }}</td>
                                            <td>{{ $baris['nama'] }}</td>
                                            <td class="num">{{ Format::rupiah($baris['saldo']) }}</td>
                                        </tr>
                                    @endforeach
                                    <tr class="bg-surface-alt font-semibold">
                                        <td colspan="2">Total Beban</td>
                                        <td class="num">{{ Format::rupiah($laporan['total_beban']) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        </section>
    @elseif($tab === 'neraca' && $laporan)
        <section class="space-y-4" aria-labelledby="judul-neraca">
            <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 id="judul-neraca" class="h2">Neraca per {{ Format::tanggal($laporan['akhir']) }}</h2>
                    <p class="text-sm text-muted mt-1">Saldo kumulatif seluruh jurnal sampai akhir periode.</p>
                </div>
                <span class="badge {{ $laporan['seimbang'] ? 'badge-success' : 'badge-danger' }} self-start">
                    {{ $laporan['seimbang'] ? 'Seimbang' : 'Tidak seimbang' }}
                </span>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <div class="card">
                    <p class="text-sm text-muted">Total aset</p>
                    <p class="text-xl font-semibold text-ink tabular-nums mt-1">{{ Format::rupiah($laporan['total_aset']) }}</p>
                </div>
                <div class="card">
                    <p class="text-sm text-muted">Total kewajiban</p>
                    <p class="text-xl font-semibold text-ink tabular-nums mt-1">{{ Format::rupiah($laporan['total_kewajiban']) }}</p>
                </div>
                <div class="card">
                    <p class="text-sm text-muted">Total ekuitas</p>
                    <p class="text-xl font-semibold text-ink tabular-nums mt-1">{{ Format::rupiah($laporan['total_ekuitas']) }}</p>
                </div>
                <div class="card">
                    <p class="text-sm text-muted">Kewajiban + ekuitas</p>
                    <p class="text-xl font-semibold text-ink tabular-nums mt-1">{{ Format::rupiah($laporan['total_kewajiban_ekuitas']) }}</p>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                <div class="card space-y-3">
                    <h3 class="font-semibold text-ink">Aset</h3>
                    @if($laporan['aset'] === [])
                        <p class="text-sm text-muted">Belum ada saldo aset.</p>
                    @else
                        <div class="table-wrap">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th scope="col">Kode</th>
                                        <th scope="col">Akun</th>
                                        <th scope="col" class="text-right">Saldo</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($laporan['aset'] as $baris)
                                        <tr>
                                            <td class="font-medium text-ink whitespace-nowrap">{{ $baris['kode'] }}</td>
                                            <td>{{ $baris['nama'] }}</td>
                                            <td class="num">{{ Format::rupiah($baris['saldo']) }}</td>
                                        </tr>
                                    @endforeach
                                    <tr class="bg-surface-alt font-semibold">
                                        <td colspan="2">Total Aset</td>
                                        <td class="num">{{ Format::rupiah($laporan['total_aset']) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>

                <div class="space-y-4">
                    <div class="card space-y-3">
                        <h3 class="font-semibold text-ink">Kewajiban</h3>
                        @if($laporan['kewajiban'] === [])
                            <p class="text-sm text-muted">Belum ada saldo kewajiban.</p>
                        @else
                            <div class="table-wrap">
                                <table class="table">
                                    <thead>
                                        <tr>
                                            <th scope="col">Kode</th>
                                            <th scope="col">Akun</th>
                                            <th scope="col" class="text-right">Saldo</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($laporan['kewajiban'] as $baris)
                                            <tr>
                                                <td class="font-medium text-ink whitespace-nowrap">{{ $baris['kode'] }}</td>
                                                <td>{{ $baris['nama'] }}</td>
                                                <td class="num">{{ Format::rupiah($baris['saldo']) }}</td>
                                            </tr>
                                        @endforeach
                                        <tr class="bg-surface-alt font-semibold">
                                            <td colspan="2">Total Kewajiban</td>
                                            <td class="num">{{ Format::rupiah($laporan['total_kewajiban']) }}</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>

                    <div class="card space-y-3">
                        <h3 class="font-semibold text-ink">Ekuitas</h3>
                        <div class="table-wrap">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th scope="col">Kode</th>
                                        <th scope="col">Akun</th>
                                        <th scope="col" class="text-right">Saldo</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($laporan['ekuitas'] as $baris)
                                        <tr>
                                            <td class="font-medium text-ink whitespace-nowrap">{{ $baris['kode'] !== '' ? $baris['kode'] : '-' }}</td>
                                            <td>{{ $baris['nama'] }}</td>
                                            <td class="num">{{ Format::rupiah($baris['saldo']) }}</td>
                                        </tr>
                                    @endforeach
                                    <tr class="bg-surface-alt font-semibold">
                                        <td colspan="2">Total Ekuitas</td>
                                        <td class="num">{{ Format::rupiah($laporan['total_ekuitas']) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    @elseif($tab === 'kartu_stok')
        @if($laporan === null)
            <div class="card text-center py-10">
                <p class="text-sm text-muted">Pilih item terlebih dahulu untuk melihat kartu stok pada periode ini.</p>
            </div>
        @else
            <section class="space-y-4" aria-labelledby="judul-kartu-stok">
                <div class="flex flex-col gap-1 sm:flex-row sm:items-baseline sm:justify-between">
                    <h2 id="judul-kartu-stok" class="h2">Kartu Stok {{ $laporan['item']->nama }}</h2>
                    <p class="text-sm text-muted">{{ $laporan['item']->kode }} | {{ $laporan['label'] }} | {{ count($laporan['rows']) }} mutasi</p>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div class="card">
                        <p class="text-sm text-muted">Saldo awal periode</p>
                        <p class="text-xl font-semibold text-ink tabular-nums mt-1">{{ Format::qty($laporan['saldo_awal_qty'], $laporan['item']->satuan_beli) }}</p>
                        <p class="text-sm text-muted tabular-nums mt-1">{{ Format::rupiah($laporan['saldo_awal_nilai']) }}</p>
                    </div>
                    <div class="card">
                        <p class="text-sm text-muted">Saldo akhir periode</p>
                        <p class="text-xl font-semibold text-ink tabular-nums mt-1">{{ Format::qty($laporan['saldo_akhir_qty'], $laporan['item']->satuan_beli) }}</p>
                        <p class="text-sm text-muted tabular-nums mt-1">{{ Format::rupiah($laporan['saldo_akhir_nilai']) }}</p>
                    </div>
                </div>

                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr>
                                <th scope="col">Tanggal</th>
                                <th scope="col">Tipe</th>
                                <th scope="col">Batch</th>
                                <th scope="col">Lokasi</th>
                                <th scope="col" class="text-right">Qty</th>
                                <th scope="col" class="text-right">Nilai</th>
                                <th scope="col" class="text-right">Saldo Qty</th>
                                <th scope="col" class="text-right">Saldo Nilai</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr class="bg-surface-alt font-semibold">
                                <td colspan="4">Saldo awal {{ Format::tanggal($laporan['awal']) }}</td>
                                <td class="num">-</td>
                                <td class="num">-</td>
                                <td class="num">{{ Format::qty($laporan['saldo_awal_qty'], $laporan['item']->satuan_beli) }}</td>
                                <td class="num">{{ Format::rupiah($laporan['saldo_awal_nilai']) }}</td>
                            </tr>
                            @foreach($laporan['rows'] as $baris)
                                <tr wire:key="kartu-{{ $baris['id_mutasi'] }}">
                                    <td class="whitespace-nowrap">{{ Format::tanggal($baris['tgl']) }}</td>
                                    <td><span class="badge badge-muted">{{ $baris['tipe_label'] }}</span></td>
                                    <td class="whitespace-nowrap">{{ $baris['no_batch'] }}</td>
                                    <td>{{ $baris['warehouse'] }}</td>
                                    <td class="num {{ bccomp($baris['qty'], '0', 3) === 1 ? 'text-ink' : 'text-danger' }}">
                                        {{ bccomp($baris['qty'], '0', 3) === 1 ? '+' : '' }}{{ Format::qty($baris['qty'], $laporan['item']->satuan_beli) }}
                                    </td>
                                    <td class="num">{{ Format::rupiah($baris['nilai']) }}</td>
                                    <td class="num font-medium">{{ Format::qty($baris['saldo_qty'], $laporan['item']->satuan_beli) }}</td>
                                    <td class="num">{{ Format::rupiah($baris['saldo_nilai']) }}</td>
                                </tr>
                            @endforeach
                            <tr class="bg-surface-alt font-semibold">
                                <td colspan="4">Saldo akhir {{ Format::tanggal($laporan['akhir']) }}</td>
                                <td class="num">-</td>
                                <td class="num">-</td>
                                <td class="num">{{ Format::qty($laporan['saldo_akhir_qty'], $laporan['item']->satuan_beli) }}</td>
                                <td class="num">{{ Format::rupiah($laporan['saldo_akhir_nilai']) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
    @elseif($tab === 'hpp_menu' && $laporan)
        <section class="space-y-4" aria-labelledby="judul-hpp-menu">
            <div class="flex flex-col gap-1 sm:flex-row sm:items-baseline sm:justify-between">
                <h2 id="judul-hpp-menu" class="h2">HPP per Menu {{ $laporan['label'] }}</h2>
                <p class="text-sm text-muted">Hanya penjualan berstatus selesai.</p>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <div class="card">
                    <p class="text-sm text-muted">Total qty terjual</p>
                    <p class="text-xl font-semibold text-ink tabular-nums mt-1">{{ Format::qty($laporan['total_qty']) }}</p>
                </div>
                <div class="card">
                    <p class="text-sm text-muted">Total omzet</p>
                    <p class="text-xl font-semibold text-ink tabular-nums mt-1">{{ Format::rupiah($laporan['total_omzet']) }}</p>
                </div>
                <div class="card">
                    <p class="text-sm text-muted">Total HPP</p>
                    <p class="text-xl font-semibold text-ink tabular-nums mt-1">{{ Format::rupiah($laporan['total_hpp']) }}</p>
                </div>
                <div class="card">
                    <p class="text-sm text-muted">Total margin</p>
                    <p class="text-xl font-semibold text-ink tabular-nums mt-1">{{ Format::rupiah($laporan['total_margin']) }}</p>
                </div>
            </div>

            @if($laporan['rows'] === [])
                <div class="card text-center py-8">
                    <p class="text-sm text-muted">Belum ada penjualan selesai pada periode ini.</p>
                </div>
            @else
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr>
                                <th scope="col">Menu</th>
                                <th scope="col" class="text-right">Qty terjual</th>
                                <th scope="col" class="text-right">Omzet</th>
                                <th scope="col" class="text-right">HPP</th>
                                <th scope="col" class="text-right">Margin</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($laporan['rows'] as $baris)
                                <tr wire:key="hpp-{{ $baris['id_menu'] }}">
                                    <td class="font-medium text-ink">{{ $baris['nama'] }}</td>
                                    <td class="num">{{ Format::qty($baris['qty']) }}</td>
                                    <td class="num">{{ Format::rupiah($baris['omzet']) }}</td>
                                    <td class="num">{{ Format::rupiah($baris['hpp']) }}</td>
                                    <td class="num">{{ Format::rupiah($baris['margin']) }}</td>
                                </tr>
                            @endforeach
                            <tr class="bg-surface-alt font-semibold">
                                <td>Total</td>
                                <td class="num">{{ Format::qty($laporan['total_qty']) }}</td>
                                <td class="num">{{ Format::rupiah($laporan['total_omzet']) }}</td>
                                <td class="num">{{ Format::rupiah($laporan['total_hpp']) }}</td>
                                <td class="num">{{ Format::rupiah($laporan['total_margin']) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @endif
</div>
