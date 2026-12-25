@use('App\Support\Format')

<div class="space-y-8">
    <div>
        <h1 class="h1">COA dan Periode</h1>
        <p class="text-sm text-muted mt-1">Bagan akun dan periode pembukuan.</p>
    </div>

    <section class="space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <h2 class="h2">Bagan Akun (COA)</h2>
            @can('create', \App\Models\Account::class)
                <button type="button" wire:click="bukaFormAkun" class="btn-primary">Tambah Akun</button>
            @endcan
        </div>

        @if($formAkunOpen)
            <form wire:submit="simpanAkun" class="card space-y-4">
                <h3 class="h2">{{ $editingAkunId ? 'Ubah Akun' : 'Tambah Akun' }}</h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label for="kode-akun" class="label">Kode akun</label>
                        <input id="kode-akun" type="text" wire:model="kode" class="input" maxlength="20" required>
                        @error('kode') <p class="error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="nama-akun" class="label">Nama akun</label>
                        <input id="nama-akun" type="text" wire:model="nama" class="input" maxlength="120" required>
                        @error('nama') <p class="error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="tipe-akun" class="label">Tipe</label>
                        <select id="tipe-akun" wire:model="tipe" class="input" required>
                            <option value="">Pilih tipe</option>
                            @foreach($tipeOptions as $opsi)
                                <option value="{{ $opsi->value }}">{{ $opsi->label() }}</option>
                            @endforeach
                        </select>
                        @error('tipe') <p class="error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="saldo-normal" class="label">Saldo normal</label>
                        <select id="saldo-normal" wire:model="saldo_normal" class="input" required>
                            <option value="">Pilih saldo normal</option>
                            @foreach($saldoOptions as $opsi)
                                <option value="{{ $opsi->value }}">{{ $opsi->value }}</option>
                            @endforeach
                        </select>
                        @error('saldo_normal') <p class="error">{{ $message }}</p> @enderror
                    </div>
                </div>
                <div class="flex flex-wrap gap-3">
                    <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="simpanAkun">
                        <span wire:loading.remove wire:target="simpanAkun">Simpan</span>
                        <span wire:loading wire:target="simpanAkun">Menyimpan...</span>
                    </button>
                    <button type="button" wire:click="batalAkun" class="btn-secondary">Batal</button>
                </div>
            </form>
        @endif

        @error('akun')
            <div class="alert-error" role="alert">{{ $message }}</div>
        @enderror

        <div>
            <label for="cari-akun" class="sr-only">Cari akun</label>
            <input id="cari-akun" type="search" wire:model.live.debounce.300ms="searchAkun" class="input md:max-w-sm"
                   placeholder="Cari kode atau nama akun">
        </div>

        @if($accounts->isEmpty())
            <div class="card text-center py-8">
                <p class="text-sm text-muted">Belum ada akun yang cocok.</p>
            </div>
        @else
            <p wire:loading role="status" class="text-sm text-muted">Memuat data akun...</p>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Kode</th>
                            <th>Nama akun</th>
                            <th>Tipe</th>
                            <th>Saldo normal</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($accounts as $account)
                            <tr wire:key="akun-{{ $account->id_akun }}">
                                <td class="font-medium text-ink whitespace-nowrap">{{ $account->kode }}</td>
                                <td>{{ $account->nama }}</td>
                                <td>{{ $account->tipe->label() }}</td>
                                <td>{{ $account->saldo_normal->value }}</td>
                                <td>
                                    <div class="flex flex-wrap gap-2">
                                        @can('update', $account)
                                            <button type="button" wire:click="editAkun({{ $account->id_akun }})" class="btn-secondary px-3">Ubah</button>
                                        @endcan
                                        @can('delete', $account)
                                            <button type="button" wire:click="hapusAkun({{ $account->id_akun }})"
                                                    wire:confirm="Hapus akun {{ $account->kode }} {{ $account->nama }}?" class="btn-danger px-3">Hapus</button>
                                        @endcan
                                        @cannot('update', $account)
                                            <span class="text-sm text-muted">Hanya baca</span>
                                        @endcannot
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $accounts->links() }}</div>
        @endif
    </section>

    <section class="space-y-4">
        <h2 class="h2">Periode Pembukuan</h2>

        @can('create', \App\Models\Period::class)
            <form wire:submit="buatPeriode" class="card">
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 items-end">
                    <div>
                        <label for="bulan" class="label">Bulan</label>
                        <select id="bulan" wire:model="bulan" class="input" required>
                            <option value="">Pilih bulan</option>
                            @for($b = 1; $b <= 12; $b++)
                                <option value="{{ $b }}">{{ Format::bulan($b) }}</option>
                            @endfor
                        </select>
                        @error('bulan') <p class="error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="tahun" class="label">Tahun</label>
                        <input id="tahun" type="number" inputmode="numeric" min="2000" max="2100" wire:model="tahun" class="input" required>
                        @error('tahun') <p class="error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <button type="submit" class="btn-primary w-full" wire:loading.attr="disabled" wire:target="buatPeriode">
                            <span wire:loading.remove wire:target="buatPeriode">Tambah Periode</span>
                            <span wire:loading wire:target="buatPeriode">Menyimpan...</span>
                        </button>
                    </div>
                </div>
            </form>
        @endcan

        @if($periods->isEmpty())
            <div class="card text-center py-8">
                <p class="text-sm text-muted">Belum ada periode pembukuan.</p>
            </div>
        @else
            <p wire:loading role="status" class="text-sm text-muted">Memuat data periode...</p>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Periode</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($periods as $period)
                            <tr wire:key="periode-{{ $period->id_periode }}">
                                <td class="font-medium text-ink">{{ Format::bulan($period->bulan) }} {{ $period->tahun }}</td>
                                <td>
                                    <span class="badge {{ $period->status->value === 'BUKA' ? 'badge-success' : 'badge-muted' }}">{{ $period->status->value }}</span>
                                </td>
                                <td>
                                    @can('update', $period)
                                        @if($period->status->value === 'BUKA')
                                            <button type="button" wire:click="bukaDialogTutup({{ $period->id_periode }})"
                                                    class="btn-danger px-3">Tutup Periode</button>
                                        @else
                                            <button type="button" wire:click="bukaDialogBuka({{ $period->id_periode }})"
                                                    class="btn-secondary px-3">Buka Kembali</button>
                                        @endif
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

        @if($dialogTutupId && $dampakTutup)
            <div class="card space-y-4 border-danger" role="dialog" aria-modal="true" aria-labelledby="judul-dialog-tutup">
                <div>
                    <h2 id="judul-dialog-tutup" class="h2">Dampak Tutup Periode</h2>
                    <p class="text-sm text-muted mt-1">Periksa dampak berikut sebelum menutup periode. Setelah ditutup, seluruh transaksi dan jurnal bertanggal periode ini ditolak.</p>
                    <p class="text-sm text-muted mt-1">Saat ditutup, sistem membuat jurnal penutup otomatis untuk memindahkan saldo pendapatan dan beban ke Laba Ditahan.</p>
                </div>
                <dl class="grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div class="rounded-md border border-border p-3">
                        <dt class="text-muted">Jumlah jurnal</dt>
                        <dd class="font-semibold text-ink tabular-nums">{{ $dampakTutup['jumlah_jurnal'] }}</dd>
                    </div>
                    <div class="rounded-md border border-border p-3">
                        <dt class="text-muted">Total debit jurnal</dt>
                        <dd class="font-semibold text-ink tabular-nums">{{ Format::rupiah($dampakTutup['total_debit']) }}</dd>
                    </div>
                    <div class="rounded-md border border-border p-3">
                        <dt class="text-muted">Penjualan menunggu stok</dt>
                        <dd class="font-semibold text-ink tabular-nums">{{ $dampakTutup['penjualan_menunggu_stok'] }}</dd>
                    </div>
                    <div class="rounded-md border border-border p-3">
                        <dt class="text-muted">Transfer belum selesai</dt>
                        <dd class="font-semibold text-ink tabular-nums">{{ $dampakTutup['transfer_belum_selesai'] }}</dd>
                    </div>
                </dl>
                @error('periode') <p class="error" role="alert">{{ $message }}</p> @enderror
                <div class="flex flex-wrap gap-3">
                    <button type="button" wire:click="tutupPeriode({{ $dialogTutupId }})" class="btn-danger" wire:loading.attr="disabled" wire:target="tutupPeriode">
                        <span wire:loading.remove wire:target="tutupPeriode">Tutup Periode Sekarang</span>
                        <span wire:loading wire:target="tutupPeriode">Memproses...</span>
                    </button>
                    <button type="button" wire:click="batalTutup" class="btn-secondary">Batal</button>
                </div>
            </div>
        @endif

        @if($dialogBukaId && $dampakBuka)
            <div class="card space-y-4 border-warning" role="dialog" aria-modal="true" aria-labelledby="judul-dialog-buka">
                <div>
                    <h2 id="judul-dialog-buka" class="h2">Buka Kembali Periode</h2>
                    <p class="text-sm text-muted mt-1">Setelah dibuka, transaksi dan jurnal bertanggal periode ini dapat dicatat lagi. Sistem membuat jurnal balik penutup otomatis. Tuliskan alasan pembukaan kembali untuk jejak audit.</p>
                </div>
                <dl class="grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div class="rounded-md border border-border p-3">
                        <dt class="text-muted">Jumlah jurnal</dt>
                        <dd class="font-semibold text-ink tabular-nums">{{ $dampakBuka['jumlah_jurnal'] }}</dd>
                    </div>
                    <div class="rounded-md border border-border p-3">
                        <dt class="text-muted">Total debit jurnal</dt>
                        <dd class="font-semibold text-ink tabular-nums">{{ Format::rupiah($dampakBuka['total_debit']) }}</dd>
                    </div>
                    <div class="rounded-md border border-border p-3">
                        <dt class="text-muted">Penjualan menunggu stok</dt>
                        <dd class="font-semibold text-ink tabular-nums">{{ $dampakBuka['penjualan_menunggu_stok'] }}</dd>
                    </div>
                    <div class="rounded-md border border-border p-3">
                        <dt class="text-muted">Transfer belum selesai</dt>
                        <dd class="font-semibold text-ink tabular-nums">{{ $dampakBuka['transfer_belum_selesai'] }}</dd>
                    </div>
                </dl>
                <div>
                    <label for="alasan-buka" class="label">Alasan pembukaan kembali</label>
                    <textarea id="alasan-buka" wire:model="alasanBuka" class="input" rows="3" maxlength="255" required></textarea>
                    <p class="help">Minimal 10 karakter. Alasan disimpan di audit log.</p>
                    @error('alasanBuka') <p class="error" role="alert">{{ $message }}</p> @enderror
                </div>
                @error('periode') <p class="error" role="alert">{{ $message }}</p> @enderror
                <div class="flex flex-wrap gap-3">
                    <button type="button" wire:click="bukaKembaliPeriode({{ $dialogBukaId }})" class="btn-primary" wire:loading.attr="disabled" wire:target="bukaKembaliPeriode">
                        <span wire:loading.remove wire:target="bukaKembaliPeriode">Buka Kembali Sekarang</span>
                        <span wire:loading wire:target="bukaKembaliPeriode">Memproses...</span>
                    </button>
                    <button type="button" wire:click="batalBuka" class="btn-secondary">Batal</button>
                </div>
            </div>
        @endif
    </section>
</div>
