<?php

namespace App\Services;

use App\Enums\PeriodeStatus;
use App\Models\Period;
use DomainException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class AccountingService
{
    public function buatPeriode(int $bulan, int $tahun): Period
    {
        if ($bulan < 1 || $bulan > 12 || $tahun < 2000 || $tahun > 2100) {
            throw new InvalidArgumentException('Bulan atau tahun periode tidak valid.');
        }

        if (Period::query()->where('bulan', $bulan)->where('tahun', $tahun)->exists()) {
            throw new DomainException('Periode tersebut sudah ada.');
        }

        return DB::transaction(fn () => Period::create([
            'bulan' => $bulan,
            'tahun' => $tahun,
            'status' => PeriodeStatus::BUKA->value,
        ]));
    }

    public function ubahStatusPeriode(Period $period, PeriodeStatus $status): Period
    {
        if ($period->status === $status) {
            return $period;
        }

        return DB::transaction(fn () => tap($period)->update(['status' => $status->value]));
    }
}
