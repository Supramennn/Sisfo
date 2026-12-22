<?php

namespace App\Http\Controllers;

use App\Services\LaporanEksporService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LaporanUnduhController extends Controller
{
    public function __invoke(Request $request, string $token, LaporanEksporService $layanan): StreamedResponse
    {
        Gate::authorize('lihat-laporan');

        $item = $layanan->cariSiap((int) Auth::id(), $token);
        if (! $item || empty($item['berkas'])) {
            abort(404);
        }

        $disk = (string) config('senju.laporan_disk', 'local');
        if (! Storage::disk($disk)->exists((string) $item['berkas'])) {
            abort(404);
        }

        return Storage::disk($disk)->download((string) $item['berkas'], (string) ($item['nama_berkas'] ?? 'laporan'));
    }
}
