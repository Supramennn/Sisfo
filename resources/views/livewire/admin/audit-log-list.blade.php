<div class="space-y-6">
    <div>
        <h1 class="h1">Audit Log</h1>
        <p class="text-sm text-muted mt-1">Catatan perubahan data: pengguna, waktu, nilai lama, dan nilai baru. Hanya baca.</p>
    </div>

    <div class="card">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
            <div>
                <label for="filter-user" class="label">Pengguna</label>
                <select id="filter-user" wire:model.live="userId" class="input">
                    <option value="">Semua pengguna</option>
                    @foreach($users as $user)
                        <option value="{{ $user->id_user }}">{{ $user->nama }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="filter-tabel" class="label">Tabel</label>
                <select id="filter-tabel" wire:model.live="tabel" class="input">
                    <option value="">Semua tabel</option>
                    @foreach($tabelOptions as $opsi)
                        <option value="{{ $opsi }}">{{ $opsi }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="filter-aksi" class="label">Aksi</label>
                <select id="filter-aksi" wire:model.live="aksi" class="input">
                    <option value="">Semua aksi</option>
                    @foreach($aksiOptions as $opsi)
                        <option value="{{ $opsi->value }}">{{ $opsi->value }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="filter-dari" class="label">Dari tanggal</label>
                <input id="filter-dari" type="date" wire:model.live="dari" class="input">
                @error('dari') <p class="error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="filter-sampai" class="label">Sampai tanggal</label>
                <input id="filter-sampai" type="date" wire:model.live="sampai" class="input">
                @error('sampai') <p class="error">{{ $message }}</p> @enderror
            </div>
        </div>
        <div class="mt-4">
            <button type="button" wire:click="resetFilter" class="btn-secondary">Reset Filter</button>
        </div>
    </div>

    @if($logs->isEmpty())
        <div class="card text-center py-10">
            <p class="text-sm text-muted">Belum ada catatan audit yang cocok dengan filter.</p>
        </div>
    @else
        <p wire:loading role="status" class="text-sm text-muted">Memuat catatan audit...</p>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Waktu</th>
                        <th>Pengguna</th>
                        <th>Tabel</th>
                        <th>ID</th>
                        <th>Aksi</th>
                        <th>Perubahan</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($logs as $log)
                        <tr wire:key="log-{{ $log->id_log }}">
                            <td class="whitespace-nowrap">{{ $log->waktu->locale('id')->translatedFormat('d M Y H:i') }}</td>
                            <td>{{ $log->user?->nama ?? 'Sistem' }}</td>
                            <td>{{ $log->tabel }}</td>
                            <td class="num">{{ $log->id_record }}</td>
                            <td>
                                <span class="badge {{ $log->aksi->value === 'DELETE' ? 'badge-danger' : ($log->aksi->value === 'UPDATE' ? 'badge-warning' : 'badge-info') }}">
                                    {{ $log->aksi->value }}
                                </span>
                            </td>
                            <td>
                                <details>
                                    <summary class="cursor-pointer text-accent font-medium inline-flex items-center min-h-11">Lihat nilai</summary>
                                    <div class="mt-2 space-y-2 text-xs">
                                        <div>
                                            <p class="font-semibold text-muted">Nilai lama</p>
                                            <pre class="bg-surface-alt rounded-md p-2 overflow-x-auto">{{ $log->nilai_lama ? json_encode($log->nilai_lama, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : '-' }}</pre>
                                        </div>
                                        <div>
                                            <p class="font-semibold text-muted">Nilai baru</p>
                                            <pre class="bg-surface-alt rounded-md p-2 overflow-x-auto">{{ $log->nilai_baru ? json_encode($log->nilai_baru, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : '-' }}</pre>
                                        </div>
                                    </div>
                                </details>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $logs->links() }}</div>
    @endif
</div>
