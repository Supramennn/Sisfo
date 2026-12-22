<?php

namespace Tests;

use Database\Seeders\CashbankAccountSeeder;
use Database\Seeders\CoaSeeder;
use Database\Seeders\JournalMappingSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        // Semua transaksi kini membentuk jurnal otomatis, jadi COA dan pemetaan dasar selalu tersedia di test.
        $this->seed([CoaSeeder::class, JournalMappingSeeder::class, CashbankAccountSeeder::class]);
    }
}
