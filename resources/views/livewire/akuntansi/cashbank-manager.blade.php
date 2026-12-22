@use('App\Support\Format')

<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="h1">Kas-bank dan Hutang</h1>
            <p class="text-sm text-muted mt-1">Pantau saldo kas-bank, daftar hutang supplier menurut jatuh tempo, dan catat pembayaran.</p>
        </div>
    </div>

    <section class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <div class="card">
            <p class="text-sm text-muted">Total hutang supplier</p>
            <p class="text-2xl font-semibold text-ink tabular-nums mt-1">{{ Format::rupiah($totalHutang) }}</p>
            <p class="text-xs text-muted mt-1">{{ count($hutang) }} penerimaan belum lunas, {{ $terlambat }} jatuh tempo terlewati.</p>
        </div>
        <div class="card">
            <p class="text-sm text-muted">Jumlah akun kas/bank</p>
            <p class="text-2xl font-semibold text-ink tabular-nums mt-1">{{ count($kasbank) }}</p>
            <p class="text-xs text-muted mt-1">Saldo dihitung dari seluruh baris jurnal akun kas/bank.</p>
        </div>
    </section>

    <section class="space-y-3">
        <h2 class="h2">Saldo Kas-bank</h2>
        @if($kasbank === [])
            <div class="card text-center py-8">
                <p class="text-sm text-muted">Belum ada akun kas/bank. Jalankan seeder akun kas/bank.</p>
            </div>
        @else
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach($kasbank as $rekening)
                    <div class="card" wire:key="kasbank-{{ $rekening['id_kasbank'] }}">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <p class="font-semibold text-ink">{{ $rekening['nama'] }}</p>
                                <p class="text-xs text-muted mt-1">{{ $rekening['tipe'] }} | {{ $rekening['akun_kode'] }} {{ $rekening['akun_nama'] }}</p>
                            </div>
                            <span class="badge badge-muted">{{ $rekening['tipe'] }}</span>
                        </div>
                        <p class="text-xl font-semibold text-ink tabular-nums mt-3">{{ Format::rupiah($rekening['saldo']) }}</p>
                    </div>
                @endforeach
            </div>
        @endif
    </section>

    @if($formBayarOpen)
        @php
            $pilihan = collect($hutang)->firstWhere('id_gr', (int) $idGr);
        @endphp
        <form wire:submit="simpanPembayaran" class="card space-y-4 border-ink">
            <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
                <div>
                    <h2 class="h2">Catat Pembayaran Hutang</h2>
                    <p class="text-sm text-muted mt-1">
                        {{ $pilihan['no_gr'] ?? '-' }} | {{ $pilihan['supplier'] ?? '-' }} | sisa {{ Format::rupiah($pilihan['sisa'] ?? '0') }}
                    </p>
                </div>
                <button type="button" wire:click="batalBayar" class="btn-secondary px-3">Batal</button>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label for="kasbank-bayar" class="label">Akun kas/bank</label>
                    <select id="kasbank-bayar" wire:model="idKasbank" class="input" required>
                        <option value="">Pilih akun kas/bank</option>
                        @foreach($pilihanKasbank as $akun)
                            <option value="{{ $akun->id_kasbank }}">{{ $akun->nama }} ({{ $akun->tipe->label() }})</option>
                        @endforeach
                    </select>
                    @error('idKasbank') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="tgl-bayar" class="label">Tanggal pembayaran</label>
                    <input id="tgl-bayar" type="date" wire:model="tgl" class="input" required>
                    @error('tgl') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="jumlah-bayar" class="label">Jumlah</label>
                    <input id="jumlah-bayar" type="text" inputmode="decimal" wire:model="jumlah" class="input" required>
                    @error('jumlah') <p class="error">{{ $message }}</p> @enderror
                </div>
            </div>

            @error('pembayaran') <div class="alert-error" role="alert">{{ $message }}</div> @enderror

            <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="simpanPembayaran">
                <span wire:loading.remove wire:target="simpanPembayaran">Simpan Pembayaran</span>
                <span wire:loading wire:target="simpanPembayaran">Menyimpan...</span>
            </button>
        </form>
    @endif

    @error('pembayaran') <div class="alert-error" role="alert">{{ $message }}</div> @enderror

    <section class="space-y-3">
        <h2 class="h2">Daftar Hutang Supplier</h2>
        @if($hutang === [])
            <div class="card text-center py-8">
                <p class="text-sm text-muted">Tidak ada hutang supplier yang belum lunas.</p>
            </div>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col">No. GR</th>
                            <th scope="col">Supplier</th>
                            <th scope="col">Tgl terima</th>
                            <th scope="col">Jatuh tempo</th>
                            <th scope="col" class="text-right">Total</th>
                            <th scope="col" class="text-right">Dibayar</th>
                            <th scope="col" class="text-right">Sisa</th>
                            <th scope="col">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($hutang as $row)
                            <tr wire:key="hutang-{{ $row['id_gr'] }}">
                                <td class="font-medium text-ink whitespace-nowrap">{{ $row['no_gr'] }}</td>
                                <td>{{ $row['supplier'] }}</td>
                                <td class="whitespace-nowrap">{{ Format::tanggal($row['tgl_terima']) }}</td>
                                <td class="whitespace-nowrap">
                                    {{ Format::tanggal($row['jatuh_tempo']) }}
                                    @if($row['terlambat'] > 0)
                                        <span class="badge badge-danger ml-1">Terlambat {{ $row['terlambat'] }} hari</span>
                                    @endif
                                </td>
                                <td class="num">{{ Format::rupiah($row['total']) }}</td>
                                <td class="num">{{ Format::rupiah($row['dibayar']) }}</td>
                                <td class="num font-semibold">{{ Format::rupiah($row['sisa']) }}</td>
                                <td>
                                    @can('create', \App\Models\Payment::class)
                                        <button type="button" wire:click="pilihPembayaran({{ $row['id_gr'] }})" class="btn-primary px-3">Bayar</button>
                                    @else
                                        <span class="text-sm text-muted">Hanya baca</span>
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="space-y-3">
        <h2 class="h2">Riwayat Pembayaran</h2>
        @if($payments->isEmpty())
            <div class="card text-center py-8">
                <p class="text-sm text-muted">Belum ada pembayaran hutang.</p>
            </div>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col">Tanggal</th>
                            <th scope="col">No. GR</th>
                            <th scope="col">Supplier</th>
                            <th scope="col">Akun kas/bank</th>
                            <th scope="col">Pencatat</th>
                            <th scope="col" class="text-right">Jumlah</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($payments as $payment)
                            <tr wire:key="bayar-{{ $payment->id_bayar }}">
                                <td class="whitespace-nowrap">{{ Format::tanggal($payment->tgl) }}</td>
                                <td class="font-medium text-ink whitespace-nowrap">{{ $payment->gr?->no_gr ?? '-' }}</td>
                                <td>{{ $payment->gr?->po?->supplier?->nama ?? '-' }}</td>
                                <td>{{ $payment->kasbank?->nama ?? '-' }}</td>
                                <td>{{ $payment->user?->nama ?? '-' }}</td>
                                <td class="num">{{ Format::rupiah($payment->jumlah) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</div>
