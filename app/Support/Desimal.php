<?php

namespace App\Support;

use InvalidArgumentException;

final class Desimal
{
    public static function normalisasi(string|int $nilai, string $label, int $skala, bool $bolehNegatif = false): string
    {
        $mentah = trim((string) $nilai);
        $pola = $bolehNegatif ? '/^-?\d{1,16}(\.\d+)?$/' : '/^\d{1,16}(\.\d+)?$/';

        if (! preg_match($pola, $mentah)) {
            throw new InvalidArgumentException("{$label} harus berupa angka yang valid.");
        }

        return bcadd($mentah, '0', $skala);
    }
}
