<?php

namespace App\Http\Controllers;

use App\Models\StorePayoutAccount;
use App\Models\StoreReferral;
use App\Platform\StoreReferrals;
use App\Support\Barcode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** «ادعُ تاجرًا» (TAS-3951): رابط إحالة المنشأة ورمزه، واختيار المكافأة، وسجل الإحالات. للمالك فقط كصفحة الاشتراك */
class ReferralController extends Controller
{
    /** الرابط العام ‎/join/<رمز>: يحفظ المحيل ثم يفتح التسجيل */
    public function visit(Request $request, string $code): RedirectResponse
    {
        StoreReferrals::visit($code);

        return redirect()->route('signup', array_filter(['lang' => $request->query('lang') === 'en' ? 'en' : null]));
    }

    public function show(Request $request): View
    {
        abort_unless($request->user()->isOwner(), 403);
        $est = $request->user()->establishment;
        StoreReferrals::grantDue($est->id);
        $url = StoreReferrals::url($est);

        return view('settings.referrals', [
            'est' => $est->refresh(), 'url' => $url, 'qr' => Barcode::qrSvg($url, 180), 'stats' => StoreReferrals::stats($est), 'cash' => StoreReferrals::cash(),
            'rows' => StoreReferral::with('referred:id,name,brand_name,brand_name_en,created_at')->where('referrer_id', $est->id)->latest('id')->paginate(25),
            'bank' => StorePayoutAccount::where('establishment_id', $est->id)->where('status', 'approved')->exists(),
            'guarantee' => (int) config('platform.guarantee_days', 30),
        ]);
    }

    public function reward(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $data = $request->validate(['reward' => ['required', Rule::in(array_keys(StoreReferral::REWARDS))]], [], ['reward' => __('المكافأة')]);
        $request->user()->establishment->forceFill(['referral_reward' => $data['reward']])->save();

        return back()->with('status', __('حُفظ اختيار المكافأة، ويسري على الإحالات القادمة.'));
    }
}
