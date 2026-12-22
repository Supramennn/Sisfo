@extends('layouts.guest')

@section('title', 'Masuk - SENJU Omakase')

@section('konten')
    <div class="w-full max-w-sm">
        <div class="mb-6 text-center">
            <h1 class="text-2xl font-semibold text-ink">SENJU Omakase</h1>
            <p class="text-sm text-muted mt-1">Sistem Inventory dan Akuntansi</p>
        </div>

        <div class="card shadow-sm">
            <h2 class="h2 mb-4">Masuk</h2>

            <form method="POST" action="{{ route('login.store') }}" class="space-y-4" novalidate>
                @csrf
                <div>
                    <label for="username" class="label">Nama pengguna</label>
                    <input id="username" name="username" type="text" value="{{ old('username') }}"
                           class="input" autocomplete="username" autofocus required maxlength="50"
                           @error('username') aria-invalid="true" aria-describedby="username-error" @enderror>
                    @error('username')
                        <p id="username-error" class="error" role="alert">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="password" class="label">Kata sandi</label>
                    <input id="password" name="password" type="password" class="input"
                           autocomplete="current-password" required maxlength="255">
                </div>

                <button type="submit" class="btn-primary w-full">Masuk</button>
            </form>
        </div>

        <p class="text-xs text-muted text-center mt-4">Sesi berakhir otomatis setelah tidak aktif.</p>
    </div>
@endsection
