<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\StorePayoutAccount;
use App\Models\StoreReferral;
use App\Platform\StoreReferrals;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** إحالات التجار (TAS-3951): كل الإحالات بحالاتها، وصرف المكافآت النقدية المستحقة إلى الحساب البنكي المعتمد للمحيل */
class ReferralController extends Controller
{
    public function index(Request $request): View
    {
        $data = $request->validate(['state' => ['nullable', Rule::in(['cash_due', ...array_keys(StoreReferral::STATES)])], 'q' => ['nullable', 'string', 'max:100']]);
        $state = $data['state'] ?? 'cash_due';
        $q = trim((string) ($data['q'] ?? ''));
        StoreReferrals::grantDue();
        $due = fn ($w) => $w->where('status', 'pending')->where('available_at', '<=', now());
        $rows = StoreReferral::with(['referrer:id,name,brand_name', 'referred:id,name,brand_name'])
            ->when($state === 'cash_due', fn ($w) => $due($w)->where('reward', 'cash'))
            ->when($state === 'due', $due)
            ->when($state === 'pending', fn ($w) => $w->where('status', 'pending')->where('available_at', '>', now()))
            ->when(! in_array($state, ['cash_due', 'due', 'pending'], true), fn ($w) => $w->where('status', $state))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->whereHas('referrer', fn ($e) => $e->where('name', 'like', "%{$q}%")->orWhere('brand_name', 'like', "%{$q}%"))
                ->orWhereHas('referred', fn ($e) => $e->where('name', 'like', "%{$q}%")->orWhere('brand_name', 'like', "%{$q}%"))))
            ->latest('id')->paginate(25)->withQueryString();

        return view('admin.referrals', [
            'rows' => $rows, 'state' => $state, 'q' => $q,
            'banks' => StorePayoutAccount::whereIn('establishment_id', $rows->pluck('referrer_id'))->get()->keyBy('establishment_id'),
            'stats' => [
                'signed' => StoreReferral::count(),
                'paid' => StoreReferral::whereNotIn('status', ['signed', 'cancelled'])->count(),
                'cash_due' => round((float) $due(StoreReferral::query())->where('reward', 'cash')->sum('amount'), 2),
                'months' => (int) StoreReferral::where('status', 'granted')->sum('months'),
            ],
        ]);
    }

    public function pay(Request $request, StoreReferral $referral): RedirectResponse
    {
        $data = $request->validate(['reference' => ['required', 'string', 'max:100']], [], ['reference' => __('مرجع التحويل')]);
        $admin = $request->user('platform');

        return StoreReferrals::pay($referral, $data['reference'], (string) ($admin?->name ?? $admin?->email))
            ? back()->with('status', __('سُجّل صرف المكافأة.'))
            : back()->with('error', __('هذه المكافأة ليست نقدية مستحقة.'));
    }
}
