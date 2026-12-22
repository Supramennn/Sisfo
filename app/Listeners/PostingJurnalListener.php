<?php

namespace App\Listeners;

use App\Events\TransaksiTerposting;
use App\Services\AccountingService;

class PostingJurnalListener
{
    public function __construct(private readonly AccountingService $accounting) {}

    public function handle(TransaksiTerposting $event): void
    {
        $this->accounting->catatJurnalOtomatis($event);
    }
}
