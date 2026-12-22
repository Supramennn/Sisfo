@use('App\Support\Format')

<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="h1">Jurnal</h1>
            <p class="text-sm text-muted mt-1">Daftar jurnal otomatis dan manual. Jurnal terposting tidak dapat diubah atau dihapus.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @can('viewAny', \App\Models\Account::class)
                <a href="{{ route('akuntansi.coa') }}" class="btn-secondary">COA dan Periode</a>
            @endcan
            @can('create', \App\Models\Journal::class)
                <button type="button" wire:click="bukaFormManual" class="btn-primary">Jurnal Penyesuaian Manual</button>
            @endcan
        </div>
    </div>

    @if($formManualOpen)
        <form wire:submit="simpanManual" class="card space-y-4">
            <h2 class="h2">Jurnal Penyesuaian Manual</h2>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label for="tgl-jurnal" class="label">Tanggal</label>
                    <input id="tgl-jurnal" type="date" wire:model="tgl" class="input" required>
                    @error('tgl') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="keterangan-jurnal" class="label">Keterangan</label>
                    <input id="keterangan-jurnal" type="text" wire:model="keterangan" class="input" maxlength="255" required>
                    @error('keterangan') <p class="error">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="space-y-3">
                <div class="flex items-center justify-between gap-3">
                    <h3 class="text-sm font-semibold text-ink">Baris Jurnal</h3>
                    <button type="button" wire:click="tambahBaris" class="btn-secondary px-3">Tambah Baris</button>
                </div>
                @error('lines') <p class="error">{{ $message }}</p> @enderror
                @foreach($lines as $index => $line)
                    <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end border-b border-border pb-3" wire:key="baris-{{ $index }}">
                        <div class="md:col-span-6">
                            <label for="akun-{{ $index }}" class="label">Akun</label>
                            <select id="akun-{{ $index }}" wire:model="lines.{{ $index }}.id_akun" class="input" required>
                                <option value="">Pilih akun</option>
                                @foreach($accounts as $account)
                                    <option value="{{ $account->id_akun }}">{{ $account->kode }} - {{ $account->nama }}</option>
                                @endforeach
                            </select>
                            @error("lines.{$index}.id_akun") <p class="error">{{ $message }}</p> @enderror
                        </div>
                        <div class="md:col-span-3">
                            <label for="debit-{{ $index }}" class="label">Debit</label>
                            <input id="debit-{{ $index }}" type="text" inputmode="decimal" wire:model="lines.{{ $index }}.debit" class="input" placeholder="0">
                            @error("lines.{$index}.debit") <p class="error">{{ $message }}</p> @enderror
                        </div>
                        <div class="md:col-span-2">
                            <label for="kredit-{{ $index }}" class="label">Kredit</label>
                            <input id="kredit-{{ $index }}" type="text" inputmode="decimal" wire:model="lines.{{ $index }}.kredit" class="input" placeholder="0">
                            @error("lines.{$index}.kredit") <p class="error">{{ $message }}</p> @enderror
                        </div>
                        <div class="md:col-span-1">
                            @if(count($lines) > 2)
                                <button type="button" wire:click="hapusBaris({{ $index }})" class="btn-danger px-2 w-full">Hapus</button>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>

            @error('jurnal') <div class="alert-error" role="alert">{{ $message }}</div> @enderror

            <div class="flex flex-wrap gap-3">
                <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="simpanManual">
                    <span wire:loading.remove wire:target="simpanManual">Simpan Jurnal</span>
                    <span wire:loading wire:target="simpanManual">Menyimpan...</span>
                </button>
                <button type="button" wire:click="batalManual" class="btn-secondary">Batal</button>
            </div>
        </form>
    @endif

    @if($detail)
        <section class="card space-y-4 border-ink" aria-labelledby="judul-detail-jurnal">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <h2 id="judul-detail-jurnal" class="h2">Detail Jurnal {{ $detail->no_jurnal }}</h2>
                    <p class="text-sm text-muted mt-1">{{ Format::tanggal($detail->tgl) }} | {{ $detail->keterangan }}</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <span class="badge {{ $detail->sumber->badgeClass() }}">{{ $detail->sumber->label() }}</span>
                    @can('reverse', $detail)
                        @if(! in_array((int) $detail->id_jurnal, $reversedIds, true))
                            <button type="button" wire:click="balikJurnal({{ $detail->id_jurnal }})"
                                    wire:confirm="Buat jurnal balik untuk {{ $detail->no_jurnal }}?"
                                    class="btn-secondary px-3">Jurnal Balik</button>
                        @endif
                    @endcan
                    <button type="button" wire:click="tutupDetail" class="btn-secondary px-3">Tutup</button>
                </div>
            </div>

            @error('jurnal') <div class="alert-error" role="alert">{{ $message }}</div> @enderror

            <dl class="grid grid-cols-1 gap-2 text-sm sm:grid-cols-3">
                <div>
                    <dt class="text-muted">Periode</dt>
                    <dd class="font-medium text-ink">{{ $detail->period ? Format::bulan($detail->period->bulan).' '.$detail->period->tahun : '-' }}</dd>
                </div>
                <div>
                    <dt class="text-muted">Referensi</dt>
                    <dd class="font-medium text-ink">{{ $detail->ref_tipe }} #{{ $detail->ref_id }}</dd>
                </div>
                <div>
                    <dt class="text-muted">Pencatat</dt>
                    <dd class="font-medium text-ink">{{ $detail->user?->nama ?? '-' }}</dd>
                </div>
            </dl>

            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col">Kode</th>
                            <th scope="col">Akun</th>
                            <th scope="col" class="text-right">Debit</th>
                            <th scope="col" class="text-right">Kredit</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($detail->lines as $line)
                            <tr>
                                <td class="font-medium text-ink whitespace-nowrap">{{ $line->akun?->kode ?? '-' }}</td>
                                <td>{{ $line->akun?->nama ?? '-' }}</td>
                                <td class="num">{{ Format::rupiah($line->debit) }}</td>
                                <td class="num">{{ Format::rupiah($line->kredit) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    <section class="space-y-4">
        <div class="card">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="filter-periode" class="label">Periode</label>
                    <select id="filter-periode" wire:model.live="filterPeriode" class="input">
                        <option value="">Semua periode</option>
                        @foreach($periods as $period)
                            <option value="{{ $period->id_periode }}">{{ Format::bulan($period->bulan) }} {{ $period->tahun }} ({{ $period->status->value }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="filter-sumber" class="label">Sumber</label>
                    <select id="filter-sumber" wire:model.live="filterSumber" class="input">
                        <option value="">Semua sumber</option>
                        @foreach($sumberOptions as $opsi)
                            <option value="{{ $opsi }}">{{ $opsi === 'OTOMATIS' ? 'Otomatis' : 'Manual' }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>

        @if($journals->isEmpty())
            <div class="card text-center py-8">
                <p class="text-sm text-muted">Belum ada jurnal yang cocok dengan filter.</p>
            </div>
        @else
            <p wire:loading role="status" class="text-sm text-muted">Memuat data jurnal...</p>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col">No. jurnal</th>
                            <th scope="col">Tanggal</th>
                            <th scope="col">Keterangan</th>
                            <th scope="col">Sumber</th>
                            <th scope="col">Periode</th>
                            <th scope="col" class="text-right">Total debit</th>
                            <th scope="col">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($journals as $journal)
                            <tr wire:key="jurnal-{{ $journal->id_jurnal }}">
                                <td class="font-medium text-ink whitespace-nowrap">{{ $journal->no_jurnal }}</td>
                                <td class="whitespace-nowrap">{{ Format::tanggal($journal->tgl) }}</td>
                                <td>
                                    {{ $journal->keterangan }}
                                    <p class="text-xs text-muted mt-1">{{ $journal->ref_tipe }} #{{ $journal->ref_id }} | {{ $journal->user?->nama ?? '-' }}</p>
                                </td>
                                <td><span class="badge {{ $journal->sumber->badgeClass() }}">{{ $journal->sumber->label() }}</span></td>
                                <td class="whitespace-nowrap">{{ $journal->period ? Format::bulan($journal->period->bulan).' '.$journal->period->tahun : '-' }}</td>
                                <td class="num">{{ Format::rupiah($journal->totalDebit()) }}</td>
                                <td>
                                    <div class="flex flex-wrap gap-2">
                                        <button type="button" wire:click="bukaDetail({{ $journal->id_jurnal }})" class="btn-secondary px-3">Detail</button>
                                        @can('reverse', $journal)
                                            @if(! in_array((int) $journal->id_jurnal, $reversedIds, true))
                                                <button type="button" wire:click="balikJurnal({{ $journal->id_jurnal }})"
                                                        wire:confirm="Buat jurnal balik untuk {{ $journal->no_jurnal }}?"
                                                        class="btn-secondary px-3">Balik</button>
                                            @endif
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $journals->links() }}</div>
        @endif
    </section>
</div>
