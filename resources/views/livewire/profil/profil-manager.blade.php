<div class="space-y-6">
    <div>
        <h1 class="h1">Profil Saya</h1>
        <p class="text-sm text-muted mt-1">Informasi akun dan perubahan kata sandi.</p>
    </div>

    <div class="card">
        <h2 class="h2">Informasi akun</h2>
        <dl class="mt-4 grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
            <div>
                <dt class="text-muted">Nama lengkap</dt>
                <dd class="font-medium text-ink mt-1">{{ auth()->user()->nama }}</dd>
            </div>
            <div>
                <dt class="text-muted">Nama pengguna</dt>
                <dd class="font-medium text-ink mt-1">{{ auth()->user()->username }}</dd>
            </div>
            <div>
                <dt class="text-muted">Peran</dt>
                <dd class="mt-1">
                    <span class="badge badge-info">{{ auth()->user()->role?->nama_role }}</span>
                </dd>
            </div>
            <div>
                <dt class="text-muted">Status</dt>
                <dd class="mt-1">
                    <span class="badge {{ auth()->user()->aktif ? 'badge-success' : 'badge-danger' }}">
                        {{ auth()->user()->aktif ? 'Aktif' : 'Nonaktif' }}
                    </span>
                </dd>
            </div>
        </dl>
    </div>

    <form wire:submit="simpanKataSandi" class="card space-y-4">
        <div>
            <h2 class="h2">Ubah kata sandi</h2>
            <p class="text-sm text-muted mt-1">Masukkan kata sandi saat ini untuk mengonfirmasi perubahan.</p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div class="md:col-span-2 md:max-w-md">
                <label for="password_saat_ini" class="label">Kata sandi saat ini</label>
                <input id="password_saat_ini" type="password" wire:model="password_saat_ini" class="input"
                       autocomplete="current-password" maxlength="255" required>
                @error('password_saat_ini') <p class="error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="password" class="label">Kata sandi baru</label>
                <input id="password" type="password" wire:model="password" class="input"
                       autocomplete="new-password" maxlength="255" required>
                <p class="help">Minimal 10 karakter, huruf besar dan kecil, serta angka.</p>
                @error('password') <p class="error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="password_confirmation" class="label">Ulangi kata sandi baru</label>
                <input id="password_confirmation" type="password" wire:model="password_confirmation" class="input"
                       autocomplete="new-password" maxlength="255" required>
                @error('password_confirmation') <p class="error">{{ $message }}</p> @enderror
            </div>
        </div>

        <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="simpanKataSandi">
            <span wire:loading.remove wire:target="simpanKataSandi">Simpan Kata Sandi</span>
            <span wire:loading wire:target="simpanKataSandi">Menyimpan...</span>
        </button>
    </form>
</div>
