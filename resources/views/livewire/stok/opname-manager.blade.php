@use('App\Support\Format')
@use('App\Enums\StatusOpname')

<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="h1">Opname</h1>
            <p class="text-sm text-muted mt-1">Hitung qty fisik per lokasi simpan dan catat selisih persediaan.</p>
        </div>
        @can('create', \App\Models\Opname::class)
            @if(! $formOpen && ! $detail)
                <button type="button" wire:click="bukaForm" class="btn-primary">Mulai Opname</button>
            @endif
        @endcan
    </div>

    @error('opname')
        <div class="alert-error" role="alert">{{ $message }}</div>
    @enderror

    @if($formOpen)
        <form wire:submit="mulai"
              wire:confirm="Mulai sesi opname? Semua item aktif dicatat dengan stok sistem saat ini dan dokumen opname tidak dapat dihapus."
              class="card space-y-5">
            <div class="flex flex-col gap-1">
                <h2 class="h2">Mulai Sesi Opname</h2>
                <p class="text-sm text-muted">Sesi dibuat untuk satu lokasi simpan. Stok sistem dibekukan saat sesi dimulai sebagai pembanding hitung fisik.</p>
            </div>

            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <div>
                    <label for="opname-warehouse" class="label">Lokasi simpan</label>
                    <select id="opname-warehouse" wire:model="id_warehouse" class="input" required>
                        <option value="">Pilih lokasi</option>
                        @foreach($warehouseOptions as $warehouse)
                            <option value="{{ $warehouse->id_warehouse }}">{{ $warehouse->nama }}</option>
                        @endforeach
                    </select>
                    @error('id_warehouse') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="opname-tgl" class="label">Tanggal opname</label>
                    <input id="opname-tgl" type="date" wire:model="tgl" class="input" required>
                    @error('tgl') <p class="error">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="flex flex-wrap gap-3 border-t border-border pt-4">
                <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="mulai">
                    <span wire:loading.remove wire:target="mulai">Mulai Sesi</span>
                    <span wire:loading wire:target="mulai">Memulai...</span>
                </button>
                <button type="button" wire:click="batal" class="btn-secondary">Batal</button>
            </div>
        </form>
    @endif

    @if($detail)
        <section class="space-y-4" aria-labelledby="judul-detail-opname">
            <div class="card space-y-3">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <h2 id="judul-detail-opname" class="h2">Opname {{ Format::tanggal($detail->tgl) }} di {{ $detail->warehouse?->nama ?? '-' }}</h2>
                        <p class="text-sm text-muted mt-1">
                            Dibuat oleh {{ $detail->user?->nama ?? '-' }}
                            @if($detail->approver)
                                | Disetujui oleh {{ $detail->approver->nama }}
                            @endif
                        </p>
                    </div>
                    <span class="badge {{ $detail->status->badgeClass() }} self-start">{{ $detail->status->label() }}</span>
                </div>

                @if($detail->status === StatusOpname::MENUNGGU_APPROVAL)
                    <div class="alert-warning" role="status">
                        Ada selisih di atas toleransi {{ $toleransiTeks }}%. Opname menunggu persetujuan Manajer Accounting sebelum stok disesuaikan.
                    </div>
                @elseif($detail->status === StatusOpname::DRAFT)
                    <p class="text-sm text-muted">
                        Isi qty fisik dalam satuan beli. Selisih dan nilai selisih tampil langsung. Selisih di atas toleransi {{ $toleransiTeks }}% per item akan menunggu persetujuan Manajer Accounting.
                    </p>
                @endif
            </div>

            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col">Item</th>
                            <th scope="col" class="text-right">Stok sistem</th>
                            <th scope="col" class="text-right">Qty fisik</th>
                            <th scope="col" class="text-right">Selisih</th>
                            <th scope="col" class="text-right">Nilai selisih</th>
                            <th scope="col">Keterangan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($detail->items as $line)
                            @php
                                $kunci = (int) $line->id_opname_item;
                                $satuan = $line->item?->satuan_beli ?? '';
                                $baris = $detail->status === StatusOpname::DRAFT ? ($preview[$kunci] ?? null) : null;
                                $selisihTampil = $detail->status === StatusOpname::DRAFT
                                    ? ($baris['selisih'] ?? null)
                                    : (string) $line->selisih;
                                $nilaiTampil = $detail->status === StatusOpname::DRAFT
                                    ? ($baris['nilai'] ?? null)
                                    : (string) $line->nilai_selisih;
                            @endphp
                            <tr wire:key="opname-item-{{ $kunci }}">
                                <td>
                                    <p class="font-medium text-ink">{{ $line->item?->nama ?? '-' }}</p>
                                    <p class="text-xs text-muted">{{ $line->item?->kode ?? '-' }} | {{ $satuan }}</p>
                                </td>
                                <td class="num">{{ Format::qty($line->qty_sistem, $satuan) }}</td>
                                <td class="num">
                                    @if($detail->status === StatusOpname::DRAFT && auth()->user()->can('update', $detail))
                                        <label for="opname-fisik-{{ $kunci }}" class="sr-only">Qty fisik {{ $line->item?->nama }}</label>
                                        <input id="opname-fisik-{{ $kunci }}" type="text" inputmode="decimal"
                                               wire:model.live.debounce.500ms="qtyFisik.{{ $kunci }}"
                                               class="input w-32 text-right" required>
                                        @error("qtyFisik.{$kunci}") <p class="error text-left">{{ $message }}</p> @enderror
                                    @else
                                        {{ Format::qty($line->qty_fisik, $satuan) }}
                                    @endif
                                </td>
                                <td class="num">
                                    @if($selisihTampil === null)
                                        -
                                    @else
                                        <span class="font-medium text-ink">
                                            {{ bccomp($selisihTampil, '0', 3) === 1 ? '+' : '' }}{{ Format::qty($selisihTampil, $satuan) }}
                                        </span>
                                    @endif
                                </td>
                                <td class="num">
                                    @if($nilaiTampil === null)
                                        -
                                    @else
                                        {{ Format::rupiah($nilaiTampil) }}
                                    @endif
                                </td>
                                <td>
                                    @if($detail->status === StatusOpname::DRAFT)
                                        @if($baris === null)
                                            <span class="text-muted">Isi qty fisik</span>
                                        @elseif($selisihTampil !== null && bccomp($selisihTampil, '0', 3) === 0)
                                            <span class="badge badge-muted">Sesuai</span>
                                        @elseif($baris['melebihi'])
                                            <span class="badge badge-warning">Di atas toleransi</span>
                                        @else
                                            <span class="badge badge-muted">Dalam toleransi</span>
                                        @endif
                                    @elseif(($statusBaris[$kunci] ?? 'sesuai') === 'sesuai')
                                        <span class="badge badge-muted">Sesuai</span>
                                    @elseif(($statusBaris[$kunci] ?? '') === 'lebih')
                                        <span class="badge badge-warning">Di atas toleransi</span>
                                    @else
                                        <span class="badge badge-muted">Dalam toleransi</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="flex flex-wrap gap-3">
                @if($detail->status === StatusOpname::DRAFT && auth()->user()->can('update', $detail))
                    <button type="button" wire:click="simpanDraft" wire:loading.attr="disabled" wire:target="simpanDraft"
                            class="btn-secondary">Simpan Draf</button>
                    <button type="button" wire:click="ajukan" wire:loading.attr="disabled" wire:target="ajukan"
                            wire:confirm="Ajukan opname? Bila semua selisih dalam toleransi {{ $toleransiTeks }}%, stok langsung disesuaikan dan opname selesai. Bila ada item di atas toleransi, opname menunggu persetujuan Manajer Accounting."
                            class="btn-primary">
                        <span wire:loading.remove wire:target="ajukan">Ajukan Opname</span>
                        <span wire:loading wire:target="ajukan">Memproses...</span>
                    </button>
                @endif
                @if($detail->status === StatusOpname::MENUNGGU_APPROVAL && auth()->user()->can('setujui', $detail))
                    <button type="button" wire:click="setujui({{ $detail->id_opname }})" wire:loading.attr="disabled" wire:target="setujui"
                            wire:confirm="Setujui opname? Stok disesuaikan dengan qty fisik dan opname selesai."
                            class="btn-primary">Setujui</button>
                    <button type="button" wire:click="tolak({{ $detail->id_opname }})" wire:loading.attr="disabled" wire:target="tolak"
                            wire:confirm="Tolak opname? Status kembali draf untuk dihitung ulang dan stok belum berubah."
                            class="btn-danger">Tolak</button>
                @endif
                <button type="button" wire:click="tutupDetail" class="btn-secondary">Kembali ke daftar</button>
            </div>
        </section>
    @else
        @if($opnames->isEmpty())
            <div class="card text-center py-10">
                <p class="text-sm text-muted">Belum ada sesi opname. Mulai sesi untuk menghitung stok fisik di satu lokasi simpan.</p>
            </div>
        @else
            <p wire:loading role="status" class="text-sm text-muted">Memuat data opname...</p>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col">Tanggal</th>
                            <th scope="col">Lokasi</th>
                            <th scope="col">Status</th>
                            <th scope="col" class="text-right">Item</th>
                            <th scope="col">Dibuat oleh</th>
                            <th scope="col">Disetujui oleh</th>
                            <th scope="col">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($opnames as $opname)
                            <tr wire:key="opname-{{ $opname->id_opname }}">
                                <td class="whitespace-nowrap">{{ Format::tanggal($opname->tgl) }}</td>
                                <td>{{ $opname->warehouse?->nama ?? '-' }}</td>
                                <td><span class="badge {{ $opname->status->badgeClass() }}">{{ $opname->status->label() }}</span></td>
                                <td class="num">{{ $opname->items_count }}</td>
                                <td>{{ $opname->user?->nama ?? '-' }}</td>
                                <td>{{ $opname->approver?->nama ?? '-' }}</td>
                                <td>
                                    <button type="button" wire:click="buka({{ $opname->id_opname }})" class="btn-secondary px-3">
                                        @if($opname->status === StatusOpname::DRAFT && auth()->user()->can('update', $opname))
                                            Lanjutkan
                                        @elseif($opname->status === StatusOpname::MENUNGGU_APPROVAL && auth()->user()->can('setujui', $opname))
                                            Periksa
                                        @else
                                            Lihat
                                        @endif
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div>{{ $opnames->links() }}</div>
        @endif
    @endif
</div>
