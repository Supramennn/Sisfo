<?php

namespace App\Providers;

use App\Enums\Peran;
use App\Models\Account;
use App\Models\Batch;
use App\Models\CashbankAccount;
use App\Models\GoodsReceipt;
use App\Models\GrItem;
use App\Models\Item;
use App\Models\Journal;
use App\Models\JournalLine;
use App\Models\JournalMapping;
use App\Models\Measurement;
use App\Models\Menu;
use App\Models\Opname;
use App\Models\OpnameItem;
use App\Models\Payment;
use App\Models\Period;
use App\Models\PoItem;
use App\Models\PurchaseList;
use App\Models\PurchaseListItem;
use App\Models\PurchaseOrder;
use App\Models\Recipe;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Transfer;
use App\Models\TransferItem;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\Waste;
use App\Models\WasteItem;
use App\Observers\AuditObserver;
use App\Policies\LaporanPolicy;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        DB::prohibitDestructiveCommands($this->app->isProduction());

        Password::defaults(fn () => Password::min(10)->letters()->numbers()->mixedCase());

        foreach ([
            Item::class, Supplier::class, Warehouse::class, Account::class, Period::class,
            JournalMapping::class, User::class, Role::class, PurchaseOrder::class, PoItem::class,
            GoodsReceipt::class, GrItem::class, Batch::class, StockMovement::class,
            Measurement::class, PurchaseList::class, PurchaseListItem::class,
            Transfer::class, TransferItem::class, Waste::class, WasteItem::class,
            Opname::class, OpnameItem::class, Menu::class, Recipe::class,
            Sale::class, SaleItem::class, SaleReturn::class, SaleReturnItem::class, Journal::class, JournalLine::class,
            CashbankAccount::class, Payment::class,
        ] as $model) {
            $model::observe(AuditObserver::class);
        }

        Gate::define('view-journal', fn (User $user) => $user->hasAnyRole([Peran::FINANCE, Peran::MANAJER_AKUNTANSI]));
        Gate::define('lihat-laporan', fn (User $user) => (new LaporanPolicy)->viewAny($user));
        Gate::define('lihat-laporan-pembelian', fn (User $user) => $user->hasAnyRole([
            Peran::PURCHASING, Peran::FINANCE, Peran::MANAJER_AKUNTANSI,
        ]));
        Gate::define('posting-po', fn (User $user) => $user->hasRole(Peran::PURCHASING));

        Paginator::defaultView('pagination.senju');
        Paginator::defaultSimpleView('pagination.senju');
    }
}
