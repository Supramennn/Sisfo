<?php

use App\Support\Format;

it('memformat rupiah dan kuantitas tanpa float', function () {
    expect(Format::rupiah('400000.00'))->toBe('Rp400.000');
    expect(Format::rupiah('0.00'))->toBe('Rp0');
    expect(Format::rupiah('14285.71'))->toBe('Rp14.286');
    expect(Format::rupiah('14285.49'))->toBe('Rp14.285');
    expect(Format::qty('1000.000', 'g'))->toBe('1.000 g');
    expect(Format::qty('0.500', 'kg'))->toBe('0,5 kg');
    expect(Format::qty('25000.000'))->toBe('25.000');
    expect(Format::bulan(12))->toBe('Desember');
    expect(Format::bulan(1))->toBe('Januari');
});
