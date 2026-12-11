<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CustomerAccount;
use App\Models\Establishment;
use App\Models\LfeenPointTransaction;
use App\Platform\LfeenPoints;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** نقاط لفين (TAS-3375): التفعيل والقواعد والمتاجر المشاركة، بقرار إدارة لفين وحدها */
class LfeenPointsController extends Controller
{
    public function index(): View
    {
        $from = now(config('app.display_timezone'))->startOfMonth()->setTimezone(config('app.timezone'));
        $month = LfeenPointTransaction::query()->where('created_at', '>=', $from)
            ->selectRaw('type, SUM(points) AS points, SUM(value) AS value, SUM(fee) AS fee')->groupBy('type')->reorder()->get()->keyBy('type');

        return view('admin.lfeen-points', [
            'settings' => LfeenPoints::settings(),
            'stores' => Establishment::query()->real()->orderBy('name')->get(['id', 'name']),
            'members' => CustomerAccount::query()->where('lfeen_points', '>', 0)->count(),
            'outstanding' => (int) CustomerAccount::query()->sum('lfeen_points'),
            'month' => $month,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => ['boolean'],
            'earn_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'point_value' => ['required', 'numeric', 'min:0.0001', 'max:10'],
            'issue_fee' => ['required', 'numeric', 'min:0', 'max:10'],
            'min_redeem' => ['required', 'integer', 'min:0', 'max:1000000'],
            'max_redeem_pct' => ['required', 'integer', 'min:1', 'max:100'],
            'expiry_months' => ['required', 'integer', 'min:0', 'max:60'],
            'stores' => ['required', Rule::in(['all', 'selected'])],
            'store_ids' => ['array', 'required_if:stores,selected'], 'store_ids.*' => ['integer', Rule::exists('establishments', 'id')],
        ], ['store_ids.required_if' => __('اختر المتاجر المشاركة، أو اجعل البرنامج لكل المتاجر.')], [
            'earn_rate' => __('النقاط لكل ريال'), 'point_value' => __('قيمة النقطة'), 'issue_fee' => __('رسوم المنح على المتجر'),
            'min_redeem' => __('أقل رصيد للاستبدال'), 'max_redeem_pct' => __('أعلى نسبة من الفاتورة'), 'expiry_months' => __('مدة الصلاحية'),
        ]);
        LfeenPoints::save([
            'enabled' => $request->boolean('enabled'),
            'earn_rate' => round((float) $data['earn_rate'], 4), 'point_value' => round((float) $data['point_value'], 4), 'issue_fee' => round((float) $data['issue_fee'], 4),
            'min_redeem' => (int) $data['min_redeem'], 'max_redeem_pct' => (int) $data['max_redeem_pct'], 'expiry_months' => (int) $data['expiry_months'],
            'stores' => $data['stores'], 'store_ids' => $data['stores'] === 'selected' ? array_values(array_unique(array_map('intval', $data['store_ids']))) : [],
        ]);

        return back()->with('status', LfeenPoints::enabled() ? __('حُفظت نقاط لفين، والبرنامج مفعّل.') : __('حُفظت نقاط لفين، والبرنامج معطّل.'));
    }
}
