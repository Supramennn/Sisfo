@extends('layouts.app')

@section('title', $judul.' - SENJU Omakase')

@section('konten')
    <div>
        <h1 class="h1">{{ $judul }}</h1>
        <div class="card mt-4">
            <p class="text-sm text-text">Halaman ini akan tersedia pada modul Akuntansi (M6). Belum ada data yang ditampilkan.</p>
        </div>
    </div>
@endsection
