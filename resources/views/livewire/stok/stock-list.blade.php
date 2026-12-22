@use('App\Support\Format')

<div class="space-y-6">
    <div class="flex flex-col gap-3 md:flex-row md:items-start md:justify-between">
        <div>
            <h1 class="h1">Stok</h1>
            <p class="text-sm text-muted mt-1">Stok per lokasi dan batch, kartu stok, serta peringatan kedaluwarsa dan stok minimum.</p>
        </div>

        <div class="flex flex-wrap gap-2">
            @can('viewAny', \App\Models\Transfer::class)
                <a href="{{ route('stok.transfer') }}" class="btn-secondary">Transfer Stok</a>
            @endcan
            @can('viewAny', \App\Models\Waste::class)
                <a href="{{ route('stok.waste') }}" class="btn-secondary">Waste</a>
            @endcan
            @can('viewAny', \App\Models\Opname::class)
                <a href="{{ route('stok.opname') }}" class="btn-secondary">Opname</a>
            @endcan
        </div>
    </div>

    <div class="card">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <label for="stok-warehouse" class="label">Lokasi simpan</label>
                <select id="stok-warehouse" wire:model.live="id_warehouse" class="input">
                    <option value="">Semua lokasi</option>
                    @foreach($warehouseOptions as $warehouse)
                        <option value="{{ $warehouse->id_warehouse }}">{{ $warehouse->nama }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="stok-kategori" class="label">Kategori</label>
                <select id="stok-kategori" wire:model.live="kategori" class="input">
                    <option value="">Semua kategori</option>
                    @foreach($kategoriOptions as $opsi)
                        <option value="{{ $opsi->value }}">{{ $opsi->label() }}</option>
                    @endforeach
                </select>
            </div>
        </div>
    </div>

    <div role="group" aria-label="Pilih tampilan stok" class="flex flex-wrap gap-2">
        <button type="button" wire:click="setTab('stok')" aria-pressed="{{ $tab === 'stok' ? 'true' : 'false' }}"
                class="{{ $tab === 'stok' ? 'btn-primary' : 'btn-secondary' }}">Stok per batch</button>
        <button type="button" wire:click="setTab('kartu')" aria-pressed="{{ $tab === 'kartu' ? 'true' : 'false' }}"
                class="{{ $tab === 'kartu' ? 'btn-primary' : 'btn-secondary' }}">Kartu stok</button>
    </div>

    @if($tab === 'stok')
        <div class="space-y-4">
            @if($kedaluwarsa->isNotEmpty())
                <section class="card border-warning space-y-3" aria-labelledby="judul-kedaluwarsa">
                    <div class="flex items-start gap-2">
                        <svg class="h-5 w-5 shrink-0 mt-0.5 text-warning" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path fill-rule="evenodd" d="M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495zM10 5a.75.75 0 01.75.75v3.5a.75.75 0 01-1.5 0v-3.5A.75.75 0 0110 5zm0 9a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd" />
                        </svg>
                        <div class="min-w-0">
                            <h2 id="judul-kedaluwarsa" class="h2">Segera kedaluwarsa dan kedaluwarsa</h2>
                            <p class="text-sm text-muted mt-1">{{ $kedaluwarsa->count() }} batch perlu ditindaklanjuti sebelum dipakai atau dicatat sebagai waste.</p>
                        </div>
                    </div>
                    <ul class="divide-y divide-border border-t border-border">
                        @foreach($kedaluwarsa as $baris)
                            <li class="py-3 flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between" wire:key="peringatan-exp-{{ $baris['id_warehouse'] }}-{{ $baris['id_batch'] }}">
                                <div class="min-w-0">
                                    <p class="font-medium text-ink">{{ $baris['nama'] }} <span class="text-muted font-normal">({{ $baris['kode'] }})</span></p>
                                    <p class="text-sm text-muted break-words">
                                        Batch {{ $baris['no_batch'] }} di {{ $baris['warehouse'] }}, sisa {{ Format::qty($baris['qty'], $baris['satuan_beli']) }}, kedaluwarsa {{ Format::tanggal($baris['tgl_kedaluwarsa']) }}
                                    </p>
                                </div>
                                <span class="badge {{ $baris['badge_class'] }} self-start sm:self-center">{{ $baris['label'] }}</span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @if($stokMinimum->isNotEmpty())
                <section class="card border-danger space-y-3" aria-labelledby="judul-stok-minimum">
                    <div class="flex items-start gap-2">
                        <svg class="h-5 w-5 shrink-0 mt-0.5 text-danger" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path fill-rule="evenodd" d="M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495zM10 5a.75.75 0 01.75.75v3.5a.75.75 0 01-1.5 0v-3.5A.75.75 0 0110 5zm0 9a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd" />
                        </svg>
                        <div class="min-w-0">
                            <h2 id="judul-stok-minimum" class="h2">Stok di bawah minimum</h2>
                            <p class="text-sm text-muted mt-1">{{ $stokMinimum->count() }} item berada di bawah stok minimum.</p>
                        </div>
                    </div>
                    <ul class="divide-y divide-border border-t border-border">
                        @foreach($stokMinimum as $baris)
                            <li class="py-3 flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between" wire:key="peringatan-min-{{ $baris['id_item'] }}">
                                <div class="min-w-0">
                                    <p class="font-medium text-ink">{{ $baris['nama'] }} <span class="text-muted font-normal">({{ $baris['kode'] }})</span></p>
                                    <p class="text-sm text-muted">
                                        Stok saat ini {{ Format::qty($baris['stok_pakai'], $baris['satuan_pakai']) }}, minimum {{ Format::qty($baris['stok_min'], $baris['satuan_pakai']) }}
                                    </p>
                                </div>
                                <span class="badge badge-danger self-start sm:self-center">Di bawah minimum</span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @if($stok->isEmpty())
                <div class="card text-center py-10 space-y-3">
                    <svg class="h-8 w-8 mx-auto text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 7.5 12 3l9 4.5v9L12 21l-9-4.5v-9Zm0 0 9 4.5m0 0L21 7.5M12 12v9" />
                    </svg>
                    <p class="text-sm text-muted">
                        @if($id_warehouse !== '' || $kategori !== '')
                            Tidak ada stok yang cocok dengan filter ini.
                        @else
                            Belum ada stok tercatat. Stok bertambah setelah penerimaan barang disimpan.
                        @endif
                    </p>
                    @if($id_warehouse !== '' || $kategori !== '')
                        <button type="button" wire:click="resetFilter" class="btn-secondary">Hapus filter</button>
                    @elseif(auth()->user()->can('viewAny', \App\Models\GoodsReceipt::class))
                        <a href="{{ route('pembelian.penerimaan') }}" class="btn-secondary">Buka Penerimaan Barang</a>
                    @endif
                </div>
            @else
                <p wire:loading role="status" class="text-sm text-muted">Memuat data stok...</p>
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr>
                                <th scope="col">Item</th>
                                <th scope="col">Lokasi</th>
                                <th scope="col">Batch</th>
                                <th scope="col">Kedaluwarsa</th>
                                <th scope="col" class="text-right">Qty</th>
                                <th scope="col" class="text-right">Stok minimum</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($stok as $baris)
                                <tr wire:key="stok-{{ $baris->id_warehouse }}-{{ $baris->id_batch }}">
                                    <td>
                                        <p class="font-medium text-ink">{{ $baris->nama }}</p>
                                        <p class="text-xs text-muted">{{ $baris->kode }} | {{ \App\Enums\ItemKategori::from($baris->kategori)->label() }}</p>
                                    </td>
                                    <td>{{ $baris->warehouse }}</td>
                                    <td class="whitespace-nowrap">{{ $baris->no_batch }}</td>
                                    <td class="whitespace-nowrap">
                                        {{ Format::tanggal($baris->tgl_kedaluwarsa) }}
                                        @if($baris->kedaluwarsa_level !== \App\Support\Kedaluwarsa::AMAN)
                                            <span class="badge {{ $baris->kedaluwarsa_badge }} ml-1">{{ $baris->kedaluwarsa_label }}</span>
                                        @endif
                                    </td>
                                    <td class="num font-medium text-ink">{{ Format::qty($baris->qty, $baris->satuan_beli) }}</td>
                                    <td class="num">
                                        @if(bccomp((string) $baris->stok_min, '0', 3) === 1)
                                            {{ Format::qty($baris->stok_min, $baris->satuan_pakai) }}
                                        @else
                                            -
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div>{{ $stok->links() }}</div>
            @endif
        </div>
    @else
        <div class="space-y-4">
            <div class="card">
                <label for="stok-item-kartu" class="label">Item untuk kartu stok</label>
                <select id="stok-item-kartu" wire:model.live="id_item_kartu" class="input md:max-w-md">
                    <option value="">Pilih item</option>
                    @foreach($itemOptions as $item)
                        <option value="{{ $item->id_item }}">{{ $item->kode }} - {{ $item->nama }}</option>
                    @endforeach
                </select>
                <p class="help">Kartu stok menampilkan mutasi masuk dan keluar beserta batch dan dokumen sumber.</p>
            </div>

            @if($itemKartu === null)
                <div class="card text-center py-10">
                    <p class="text-sm text-muted">Pilih item terlebih dahulu untuk melihat kartu stok.</p>
                </div>
            @elseif($movements->isEmpty())
                <div class="card text-center py-10">
                    <p class="text-sm text-muted">Belum ada mutasi stok untuk {{ $itemKartu->nama }} pada filter yang dipilih.</p>
                </div>
            @else
                <div class="flex flex-col gap-1 sm:flex-row sm:items-baseline sm:justify-between">
                    <h2 class="h2">Kartu stok {{ $itemKartu->nama }}</h2>
                    <p class="text-sm text-muted">{{ $itemKartu->kode }} | {{ $movements->total() }} mutasi</p>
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
                                <th scope="col">Referensi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($movements as $mutasi)
                                <tr wire:key="mutasi-{{ $mutasi->id_mutasi }}">
                                    <td class="whitespace-nowrap">{{ Format::tanggal($mutasi->tgl) }}</td>
                                    <td><span class="badge badge-muted">{{ $mutasi->tipe_mutasi->label() }}</span></td>
                                    <td class="whitespace-nowrap">{{ $mutasi->batch?->no_batch ?? '-' }}</td>
                                    <td>{{ $mutasi->warehouse?->nama ?? '-' }}</td>
                                    <td class="num font-medium {{ str_starts_with((string) $mutasi->qty, '-') ? 'text-danger' : 'text-ink' }}">
                                        {{ bccomp((string) $mutasi->qty, '0', 3) === 1 ? '+' : '' }}{{ Format::qty($mutasi->qty, $itemKartu->satuan_beli) }}
                                    </td>
                                    <td class="whitespace-nowrap">{{ $mutasi->ref_tipe }} #{{ $mutasi->ref_id }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div>{{ $movements->links() }}</div>
            @endif
        </div>
    @endif
</div>
