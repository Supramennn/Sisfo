<?php

namespace App\Http\Controllers;

use App\Models\GoodsReceipt;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GoodsReceiptEvidenceController extends Controller
{
    public function __invoke(GoodsReceipt $goodsReceipt): StreamedResponse
    {
        Gate::authorize('lihatBukti', $goodsReceipt);

        $path = (string) ($goodsReceipt->bukti_path ?? '');
        if ($path === '') {
            abort(404, 'Bukti penerimaan belum diunggah.');
        }

        $disk = (string) config('senju.bukti_penerimaan_disk', 'local');
        if (! Storage::disk($disk)->exists($path)) {
            abort(404, 'Berkas bukti penerimaan tidak ditemukan.');
        }

        return Storage::disk($disk)->download(
            $path,
            (string) ($goodsReceipt->bukti_nama_asli ?: 'bukti-penerimaan'),
        );
    }
}
