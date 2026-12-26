<?php

namespace App\Console\Commands;

use App\Services\InventoryService;
use App\Services\NotifikasiService;
use Illuminate\Console\Command;

class KirimPeringatanStokCommand extends Command
{
    protected $signature = 'senju:notifikasi-peringatan';

    protected $description = 'Kirim notifikasi dalam aplikasi untuk batch mendekati kedaluwarsa dan stok di bawah minimum';

    public function handle(InventoryService $inventory, NotifikasiService $notifikasi): int
    {
        $terkirim = $notifikasi->kirimPeringatanStok($inventory);

        $this->info("{$terkirim} notifikasi peringatan stok dikirim.");

        return self::SUCCESS;
    }
}
