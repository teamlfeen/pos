<?php

namespace App\Providers;

use App\Models\CashMovement;
use App\Models\Invoice;
use App\Models\Purchase;
use App\Models\StockTransfer;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /** من يقدر يسوي إيش (حسب دور المستخدم) */
    public const ABILITIES = [
        'sell' => ['owner', 'manager', 'cashier'],
        'request-invoice' => ['owner', 'manager', 'cashier', 'employee', 'storekeeper'],
        'manage-cash' => ['owner', 'manager', 'cashier'],
        'purchase' => ['owner', 'manager', 'storekeeper'],
        'stock' => ['owner', 'manager', 'storekeeper'],
        'reports' => ['owner', 'manager'],
        'settings' => ['owner', 'manager'],
    ];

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
            'cash_movement' => CashMovement::class,
            'user' => User::class,
        ]);

        foreach (self::ABILITIES as $ability => $roles) {
            Gate::define($ability, fn (User $user) => ($user->is_active ?? true) && in_array($user->role, $roles, true));
        }
    }
}
