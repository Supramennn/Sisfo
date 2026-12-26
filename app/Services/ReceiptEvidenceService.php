<?php

namespace App\Services;

use App\Enums\Peran;
use App\Models\GoodsReceipt;
use App\Models\User;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use InvalidArgumentException;

class ReceiptEvidenceService
{
    /**
     * Aturan validasi berkas bukti penerimaan; dipakai juga oleh Livewire agar
     * pesan galat muncul sebelum service dipanggil.
     *
     * @return array<int, string>
     */
    public function aturan(): array
    {
        return [
            'file',
            'mimes:'.implode(',', (array) config('senju.bukti_penerimaan_mimes', ['pdf', 'jpg', 'jpeg', 'png'])),
            'mimetypes:'.implode(',', (array) config('senju.bukti_penerimaan_mimetypes', ['application/pdf', 'image/jpeg', 'image/png'])),
            'max:'.(int) config('senju.bukti_penerimaan_maks_kb', 5120),
        ];
    }

    public function simpanBukti(GoodsReceipt $receipt, UploadedFile $file, ?User $pelaku = null): GoodsReceipt
    {
        $this->pastikanInventory($pelaku ?? Auth::user());

        $validator = Validator::make(['bukti' => $file], [
            'bukti' => array_merge(['required'], $this->aturan()),
        ], $this->pesan('bukti'));

        if ($validator->fails()) {
            throw new InvalidArgumentException((string) $validator->errors()->first('bukti'));
        }

        $mime = (string) $file->getMimeType();
        $ekstensi = match ($mime) {
            'application/pdf' => 'pdf',
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            default => throw new InvalidArgumentException('Isi berkas bukti penerimaan harus PDF, JPG, atau PNG.'),
        };

        $disk = (string) config('senju.bukti_penerimaan_disk', 'local');
        $folder = 'bukti-penerimaan/'.now()->format('Y/m');
        $namaSimpan = Str::uuid()->toString().'.'.$ekstensi;
        $path = Storage::disk($disk)->putFileAs($folder, $file, $namaSimpan);

        if (! is_string($path) || $path === '') {
            throw new DomainException('Bukti penerimaan gagal disimpan ke penyimpanan privat.');
        }

        $namaAsli = $this->namaAsli($file, $ekstensi);
        $ukuran = (int) $file->getSize();

        try {
            [$data, $pathLama] = DB::transaction(function () use ($receipt, $path, $namaAsli, $mime, $ukuran) {
                $data = GoodsReceipt::query()->lockForUpdate()->findOrFail($receipt->id_gr);
                $pathLama = $data->bukti_path;

                $data->update([
                    'bukti_path' => $path,
                    'bukti_nama_asli' => $namaAsli,
                    'bukti_mime' => $mime,
                    'bukti_ukuran' => $ukuran,
                ]);

                return [$data, $pathLama];
            });
        } catch (\Throwable $e) {
            Storage::disk($disk)->delete($path);
            throw $e;
        }

        if (is_string($pathLama) && $pathLama !== '' && $pathLama !== $path) {
            Storage::disk($disk)->delete($pathLama);
        }

        return $data->fresh(['po', 'warehouse', 'user', 'items.item', 'items.batches', 'approver']);
    }

    public function hapusBukti(GoodsReceipt $receipt, ?User $pelaku = null): GoodsReceipt
    {
        $this->pastikanInventory($pelaku ?? Auth::user());
        $disk = (string) config('senju.bukti_penerimaan_disk', 'local');

        [$data, $pathLama] = DB::transaction(function () use ($receipt) {
            $data = GoodsReceipt::query()->lockForUpdate()->findOrFail($receipt->id_gr);

            if (! is_string($data->bukti_path) || $data->bukti_path === '') {
                throw new DomainException('Belum ada bukti penerimaan yang tersimpan.');
            }

            $pathLama = $data->bukti_path;
            $data->update([
                'bukti_path' => null,
                'bukti_nama_asli' => null,
                'bukti_mime' => null,
                'bukti_ukuran' => null,
            ]);

            return [$data, $pathLama];
        });

        if ($pathLama !== '') {
            Storage::disk($disk)->delete($pathLama);
        }

        return $data->fresh(['po', 'warehouse', 'user', 'items.item', 'items.batches', 'approver']);
    }

    private function namaAsli(UploadedFile $file, string $ekstensi): string
    {
        $nama = str_replace('\\', '/', $file->getClientOriginalName());
        $nama = preg_replace('/[\x00-\x1F\x7F]/u', '', $nama) ?? '';
        $nama = basename(trim($nama));

        if ($nama === '' || $nama === '.' || $nama === '..') {
            $nama = 'bukti-penerimaan.'.$ekstensi;
        }

        return mb_substr($nama, 0, 255);
    }

    /**
     * @return array<string, string>
     */
    public function pesan(string $field): array
    {
        $maksKb = (int) config('senju.bukti_penerimaan_maks_kb', 5120);

        return [
            "{$field}.required" => 'File bukti penerimaan wajib dipilih.',
            "{$field}.file" => 'Bukti penerimaan harus berupa berkas.',
            "{$field}.uploaded" => 'Bukti penerimaan gagal diunggah. Ukuran mungkin melebihi batas server.',
            "{$field}.mimes" => 'Bukti penerimaan harus berformat PDF, JPG, atau PNG.',
            "{$field}.mimetypes" => 'Isi berkas bukti penerimaan harus PDF, JPG, atau PNG.',
            "{$field}.max" => "Ukuran bukti penerimaan maksimal {$maksKb} KB.",
        ];
    }

    private function pastikanInventory(?User $pengguna): User
    {
        if (! $pengguna instanceof User || ! $pengguna->hasRole(Peran::INVENTORY)) {
            throw new AuthorizationException('Hanya Inventory yang dapat mengunggah atau menghapus bukti penerimaan.');
        }

        return $pengguna;
    }
}
