<?php

namespace App\Http\Controllers;

use App\Models\CashMovement;
use App\Models\CashRegister;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $est = $request->user()->establishment;
        $today = CashMovement::where('establishment_id', $est->id)->whereDate('created_at', today());

        $byMethod = (clone $today)->where('direction', 'in')
            ->selectRaw('method, SUM(amount) as total')->groupBy('method')->pluck('total', 'method');

        $lowStock = DB::table('stock_levels')
            ->join('locations', 'locations.id', '=', 'stock_levels.location_id')
            ->join('branches', 'branches.id', '=', 'locations.branch_id')
            ->where('branches.establishment_id', $est->id)
            ->whereColumn('stock_levels.quantity', '<=', 'stock_levels.reorder_level')
            ->count();

        return view('dashboard', [
            'establishment' => $est,
            'stats' => [
                'in' => (float) (clone $today)->where('direction', 'in')->sum('amount'),
                'out' => (float) (clone $today)->where('direction', 'out')->sum('amount'),
                'branches' => $est->branches()->count(),
                'locations' => $est->locations()->count(),
                'registers' => CashRegister::whereIn('branch_id', $est->branches()->pluck('id'))->count(),
                'low_stock' => $lowStock,
            ],
            'byMethod' => $byMethod,
            'recent' => CashMovement::with(['cashRegister', 'financialAccount', 'terminal'])
                ->where('establishment_id', $est->id)->latest()->limit(8)->get(),
        ]);
    }
}
