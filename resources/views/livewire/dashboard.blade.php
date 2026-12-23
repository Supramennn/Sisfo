@use('App\Support\Format')

<div class="space-y-6">
    <div>
        <h1 class="h1">Dashboard</h1>
        <p class="text-sm text-muted mt-1">
            Masuk sebagai {{ auth()->user()->nama }} ({{ auth()->user()->role?->nama_role }}).
        </p>
    </div>

    @if($cards !== [])
        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-4">
            @foreach($cards as $card)
                <a href="{{ route($card['route']) }}" class="card block hover:border-accent">
                    <p class="text-sm text-muted">{{ $card['label'] }}</p>
                    <p class="text-2xl font-semibold text-ink mt-1 tabular-nums">{{ Format::qty((string) $card['nilai']) }}</p>
                    <p class="text-xs text-accent font-medium mt-2">Buka</p>
                </a>
            @endforeach
        </div>
    @else
        <div class="card">
            <p class="text-sm text-text">Belum ada menu data master untuk peran Anda. Modul transaksi akan tersedia pada tahap berikutnya.</p>
        </div>
    @endif

    @if($ringkasanAkuntansi)
        <section class="space-y-3" aria-labelledby="judul-ringkasan-akuntansi">
            <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                <h2 id="judul-ringkasan-akuntansi" class="h2">Ringkasan Akuntansi {{ $ringkasanAkuntansi['label'] }}</h2>
                <a href="{{ route('laporan.index') }}" class="btn-secondary px-3">Buka Laporan</a>
            </div>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <div class="card">
                    <p class="text-sm text-muted">Penjualan periode</p>
                    <p class="text-xl font-semibold text-ink tabular-nums mt-1">{{ Format::rupiah($ringkasanAkuntansi['penjualan']) }}</p>
                </div>
                <div class="card">
                    <p class="text-sm text-muted">HPP periode</p>
                    <p class="text-xl font-semibold text-ink tabular-nums mt-1">{{ Format::rupiah($ringkasanAkuntansi['hpp']) }}</p>
                </div>
                <div class="card">
                    <p class="text-sm text-muted">Nilai persediaan</p>
                    <p class="text-xl font-semibold text-ink tabular-nums mt-1">{{ Format::rupiah($ringkasanAkuntansi['nilai_persediaan']) }}</p>
                </div>
                <div class="card">
                    <p class="text-sm text-muted">Hutang jatuh tempo 7 hari</p>
                    <p class="text-xl font-semibold text-ink tabular-nums mt-1">{{ Format::rupiah($ringkasanAkuntansi['hutang_jatuh_tempo']) }}</p>
                </div>
            </div>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <div class="card">
                    <p class="text-sm text-muted">Pendapatan</p>
                    <p class="text-xl font-semibold text-ink tabular-nums mt-1">{{ Format::rupiah($ringkasanAkuntansi['total_pendapatan']) }}</p>
                </div>
                <div class="card">
                    <p class="text-sm text-muted">Beban</p>
                    <p class="text-xl font-semibold text-ink tabular-nums mt-1">{{ Format::rupiah($ringkasanAkuntansi['total_beban']) }}</p>
                </div>
                <div class="card">
                    <p class="text-sm text-muted">Laba (rugi) bersih</p>
                    <p class="text-xl font-semibold tabular-nums mt-1 {{ str_starts_with($ringkasanAkuntansi['laba'], '-') ? 'text-danger' : 'text-ink' }}">{{ Format::rupiah($ringkasanAkuntansi['laba']) }}</p>
                </div>
            </div>
        </section>
    @endif

    @if($notifikasiLaporan !== [])
        <section class="card space-y-3" aria-labelledby="judul-laporan-siap">
            <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                <h2 id="judul-laporan-siap" class="h2">Laporan siap diunduh</h2>
                <a href="{{ route('laporan.index') }}" class="btn-secondary px-3">Buka Laporan</a>
            </div>
            <ul class="divide-y divide-border border-t border-border">
                @foreach($notifikasiLaporan as $notif)
                    <li class="py-2 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between" wire:key="notif-dasbor-{{ $notif['token'] }}">
                        <span class="text-sm text-text">{{ $notif['label'] }}</span>
                        <a href="{{ route('laporan.unduh', $notif['token']) }}" class="btn-primary px-3">Unduh {{ strtoupper($notif['format']) }}</a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if($peringatan && ($peringatan['kedaluwarsa']->isNotEmpty() || $peringatan['stok_min']->isNotEmpty()))
        <section class="space-y-4" aria-labelledby="judul-peringatan-stok">
            <div class="flex flex-col gap-2 sm:flex-row sm:items-baseline sm:justify-between">
                <h2 id="judul-peringatan-stok" class="h2">Peringatan stok</h2>
                <a href="{{ route('stok.index') }}" class="btn-secondary">Buka Stok</a>
            </div>

            <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                <div class="card space-y-3">
                    <div>
                        <h3 class="font-semibold text-ink">Segera kedaluwarsa dan kedaluwarsa</h3>
                        <p class="text-sm text-muted mt-1">{{ $peringatan['kedaluwarsa']->count() }} batch dalam {{ $batasJam }} jam atau sudah lewat tanggal kedaluwarsa.</p>
                    </div>
                    @if($peringatan['kedaluwarsa']->isEmpty())
                        <p class="text-sm text-muted">Tidak ada batch yang mendekati kedaluwarsa.</p>
                    @else
                        <ul class="divide-y divide-border border-t border-border">
                            @foreach($peringatan['kedaluwarsa']->take(5) as $baris)
                                <li class="py-2 flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                                    <span class="text-sm text-text">{{ $baris['nama'] }} batch {{ $baris['no_batch'] }} di {{ $baris['warehouse'] }}</span>
                                    <span class="badge {{ $baris['badge_class'] }} self-start sm:self-center">{{ $baris['label'] }}</span>
                                </li>
                            @endforeach
                        </ul>
                        @if($peringatan['kedaluwarsa']->count() > 5)
                            <p class="text-sm text-muted">Dan {{ $peringatan['kedaluwarsa']->count() - 5 }} batch lainnya.</p>
                        @endif
                    @endif
                </div>

                <div class="card space-y-3">
                    <div>
                        <h3 class="font-semibold text-ink">Stok di bawah minimum</h3>
                        <p class="text-sm text-muted mt-1">{{ $peringatan['stok_min']->count() }} item berada di bawah stok minimum.</p>
                    </div>
                    @if($peringatan['stok_min']->isEmpty())
                        <p class="text-sm text-muted">Semua item berada pada atau di atas stok minimum.</p>
                    @else
                        <ul class="divide-y divide-border border-t border-border">
                            @foreach($peringatan['stok_min']->take(5) as $baris)
                                <li class="py-2 flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                                    <span class="text-sm text-text">{{ $baris['nama'] }}: {{ Format::qty($baris['stok_pakai'], $baris['satuan_pakai']) }} dari minimum {{ Format::qty($baris['stok_min'], $baris['satuan_pakai']) }}</span>
                                    <span class="badge badge-danger self-start sm:self-center">Di bawah minimum</span>
                                </li>
                            @endforeach
                        </ul>
                        @if($peringatan['stok_min']->count() > 5)
                            <p class="text-sm text-muted">Dan {{ $peringatan['stok_min']->count() - 5 }} item lainnya.</p>
                        @endif
                    @endif
                </div>
            </div>
        </section>
    @endif
</div>
