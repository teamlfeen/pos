<?php

namespace App\Http\Controllers;

use App\Models\LfeenPointTransaction;
use App\Models\LfeenSettlement;
use App\Platform\LfeenPoints;
use App\Services\LfeenPointsService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** كشف نقاط لفين للمتجر (TAS-3375): رسوم ما منحه وقيمة ما استُبدل عنده، والتسويات الشهرية مع لفين. للقراءة فقط */
class LfeenPointsStatementController extends Controller
{
    public static function visible(int $estId): bool
    {
        return LfeenPoints::participates($estId) || LfeenSettlement::where('establishment_id', $estId)->exists();
    }

    public function index(Request $request): View
    {
        $est = (int) $request->user()->establishment_id;
        abort_unless(self::visible($est) || LfeenPointTransaction::where('establishment_id', $est)->exists(), 404);
        $open = LfeenPointTransaction::where('establishment_id', $est)->whereIn('type', LfeenPointsService::SETTLED)
            ->where(fn ($q) => $q->whereNull('lfeen_settlement_id')->orWhereIn('lfeen_settlement_id', LfeenSettlement::where('status', 'open')->select('id')));

        return view('accounting.lfeen-points', [
            'enabled' => LfeenPoints::participates($est),
            'settings' => LfeenPoints::settings(),
            'pending' => (clone $open)->reorder()->selectRaw('COALESCE(SUM(fee), 0) fee, COALESCE(SUM(value), 0) value')->first(),
            'settlements' => LfeenSettlement::with('financialAccount:id,name')->where('establishment_id', $est)->orderByDesc('period_start')->paginate(12, ['*'], 'sp')->withQueryString(),
            'transactions' => LfeenPointTransaction::with('invoice:id,public_id,number')->where('establishment_id', $est)->whereIn('type', LfeenPointsService::SETTLED)
                ->whereNull('lfeen_settlement_id')->latest('id')->paginate(30)->withQueryString(),
        ]);
    }
}
