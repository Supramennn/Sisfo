<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="h1">Pengguna</h1>
            <p class="text-sm text-muted mt-1">Akun, peran, dan status aktif pengguna sistem.</p>
        </div>
        @can('create', \App\Models\User::class)
            <button type="button" wire:click="bukaForm" class="btn-primary">Tambah Pengguna</button>
        @endcan
    </div>

    @if($formOpen)
        <form wire:submit="simpan" class="card space-y-4">
            <h2 class="h2">{{ $editingId ? 'Ubah Pengguna' : 'Tambah Pengguna' }}</h2>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label for="nama" class="label">Nama lengkap</label>
                    <input id="nama" type="text" wire:model="nama" class="input" maxlength="100" required autocomplete="off">
                    @error('nama') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="username" class="label">Nama pengguna</label>
                    <input id="username" type="text" wire:model="username" class="input" maxlength="50" required autocomplete="off">
                    <p class="help">Huruf, angka, garis bawah, atau tanda hubung.</p>
                    @error('username') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="id_role" class="label">Peran</label>
                    <select id="id_role" wire:model="id_role" class="input" required>
                        <option value="">Pilih peran</option>
                        @foreach($roles as $role)
                            <option value="{{ $role->id_role }}">{{ $role->nama_role }}</option>
                        @endforeach
                    </select>
                    @error('id_role') <p class="error">{{ $message }}</p> @enderror
                </div>
                <label for="aktif" class="inline-flex items-center gap-2 min-h-11 text-sm text-text">
                    <input id="aktif" type="checkbox" wire:model="aktif" class="h-5 w-5 accent-[#C8372D]">
                    Akun aktif
                </label>
                @error('aktif') <p class="error">{{ $message }}</p> @enderror
                <div>
                    <label for="password" class="label">Kata sandi{{ $editingId ? ' (opsional)' : '' }}</label>
                    <input id="password" type="password" wire:model="password" class="input" autocomplete="new-password"
                           @if(! $editingId) required @endif maxlength="255">
                    <p class="help">
                        Minimal 10 karakter, huruf besar dan kecil, serta angka.
                        @if($editingId) Kosongkan bila tidak diubah. @endif
                    </p>
                    @error('password') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="password_confirmation" class="label">Ulangi kata sandi</label>
                    <input id="password_confirmation" type="password" wire:model="password_confirmation" class="input"
                           autocomplete="new-password" @if(! $editingId) required @endif maxlength="255">
                </div>
            </div>

            <div class="flex flex-wrap gap-3">
                <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="simpan">
                    <span wire:loading.remove wire:target="simpan">Simpan</span>
                    <span wire:loading wire:target="simpan">Menyimpan...</span>
                </button>
                <button type="button" wire:click="batal" class="btn-secondary">Batal</button>
            </div>
        </form>
    @endif

    @error('akun')
        <div class="alert-error" role="alert">{{ $message }}</div>
    @enderror

    <div>
        <label for="cari-pengguna" class="sr-only">Cari pengguna</label>
        <input id="cari-pengguna" type="search" wire:model.live.debounce.300ms="search" class="input md:max-w-sm"
               placeholder="Cari nama atau nama pengguna">
    </div>

    @if($users->isEmpty())
        <div class="card text-center space-y-3 py-10">
            <p class="text-sm text-muted">Belum ada pengguna yang cocok.</p>
            @can('create', \App\Models\User::class)
                <button type="button" wire:click="bukaForm" class="btn-primary">Tambah Pengguna</button>
            @endcan
        </div>
    @else
        <p wire:loading role="status" class="text-sm text-muted">Memuat data pengguna...</p>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Nama</th>
                        <th>Nama pengguna</th>
                        <th>Peran</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($users as $user)
                        <tr wire:key="user-{{ $user->id_user }}">
                            <td class="font-medium text-ink">{{ $user->nama }}</td>
                            <td>{{ $user->username }}</td>
                            <td>{{ $user->role?->nama_role }}</td>
                            <td>
                                <span class="badge {{ $user->aktif ? 'badge-success' : 'badge-danger' }}">{{ $user->aktif ? 'Aktif' : 'Nonaktif' }}</span>
                            </td>
                            <td>
                                <div class="flex flex-wrap gap-2">
                                    @can('update', $user)
                                        <button type="button" wire:click="edit({{ $user->id_user }})" class="btn-secondary px-3">Ubah</button>
                                        @if($user->aktif)
                                            @if($user->is(auth()->user()))
                                                <span class="inline-flex items-center min-h-11 text-xs text-muted">Akun sendiri</span>
                                            @else
                                                <button type="button" wire:click="toggleAktif({{ $user->id_user }})"
                                                        wire:confirm="Nonaktifkan pengguna {{ $user->nama }}?" class="btn-danger px-3">Nonaktifkan</button>
                                            @endif
                                        @else
                                            <button type="button" wire:click="toggleAktif({{ $user->id_user }})" class="btn-secondary px-3">Aktifkan</button>
                                        @endif
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $users->links() }}</div>
    @endif
</div>
