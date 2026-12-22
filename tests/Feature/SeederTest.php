<?php

use App\Models\Account;
use App\Models\CashbankAccount;
use App\Models\Item;
use App\Models\JournalMapping;
use App\Models\Menu;
use App\Models\Recipe;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\JournalMappingSeeder;

it('menjalankan seluruh seeder dengan data awal yang lengkap dan idempoten', function () {
    $this->seed(DatabaseSeeder::class);

    expect(Role::query()->count())->toBe(5);
    expect(Account::query()->count())->toBe(14);
    expect(CashbankAccount::query()->count())->toBe(2);
    expect(JournalMapping::query()->distinct()->pluck('event')->all())->toHaveCount(count(JournalMappingSeeder::peta()));
    expect(Item::query()->where('kategori', 'SEAFOOD')->count())->toBe(4);
    expect(Menu::query()->count())->toBe(3);
    expect(Recipe::query()->count())->toBe(7);
    expect(Supplier::query()->count())->toBe(3);
    expect(Warehouse::query()->count())->toBe(4);
    expect(User::query()->count())->toBe(5);
    expect(User::query()->whereDoesntHave('role')->count())->toBe(0);

    $this->seed(DatabaseSeeder::class);

    expect(Role::query()->count())->toBe(5);
    expect(Account::query()->count())->toBe(14);
    expect(Item::query()->count())->toBe(7);
    expect(Menu::query()->count())->toBe(3);
    expect(Recipe::query()->count())->toBe(7);
    expect(User::query()->count())->toBe(5);
});
