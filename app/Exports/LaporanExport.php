<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

class LaporanExport implements FromArray, WithHeadings, WithTitle
{
    /**
     * @param  array<int, array<int, string|int>>  $rows
     * @param  array<int, string>  $headings
     */
    public function __construct(
        private array $rows,
        private array $headings,
        private string $judulSheet,
    ) {}

    /**
     * @return array<int, array<int, string|int>>
     */
    public function array(): array
    {
        return $this->rows;
    }

    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        return $this->headings;
    }

    public function title(): string
    {
        $bersih = str_replace(['\\', '/', '?', '*', '[', ']', ':'], ' ', $this->judulSheet);

        return mb_substr(trim($bersih) !== '' ? trim($bersih) : 'Laporan', 0, 31);
    }
}
