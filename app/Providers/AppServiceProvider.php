<?php

namespace App\Providers;

use App\Models\CashMovement;
use App\Models\Invoice;
use App\Models\Purchase;
use App\Models\Role;
use App\Models\StockTransfer;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Relation::enforceMorphMap([
            'invoice' => Invoice::class,
            'purchase' => Purchase::class,
            'transfer' => StockTransfer::class,
            'stock_order' => \App\Models\StockOrder::class,
            'cash_movement' => CashMovement::class,
            'account_transfer' => \App\Models\AccountTransfer::class,
            'stock_count' => \App\Models\StockCount::class,
            'user' => User::class,
        ]);

        // كل صلاحية = Gate باسمها، والقرار من دور المستخدم
        foreach (Role::keys() as $permission) {
            Gate::define($permission, fn (User $user) => $user->hasPermission($permission));
        }
        Gate::define('settings-area', fn (User $user) => $user->hasPermission('settings') || $user->hasPermission('users'));
    }
}
