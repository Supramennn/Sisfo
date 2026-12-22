<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

class TransaksiTerposting
{
    use Dispatchable;

    /**
     * @param  array<int, array{event: string, konteks: string|null, nominal: string}>  $baris
     */
    public function __construct(
        public readonly string $refTipe,
        public readonly int $refId,
        public readonly string $tgl,
        public readonly int $idUser,
        public readonly string $keterangan,
        public readonly array $baris,
    ) {}
}
