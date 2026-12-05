<?php

namespace App\Http\Controllers;

use App\Models\Establishment;
use App\Models\Marketer;
use App\Models\MarketerCommission;
use App\Models\MarketerPayout;
use App\Platform\Marketing;
use App\Services\OnlineOrderService;
use App\Services\Outbox;
use App\Support\Countries;
use App\Support\Sms;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * بوابة مسوّق المنصة (TAS-2975): الدخول برمز على الجوال، والرصيد (معلّق، قابل للسحب، في طلب، مصروف)،
 * والمشتركون عن طريقه، والعمولات، ورابطه ورمزه، وطلب سحب تعتمده المنصة.
 */
class MarketerPortalController extends Controller
{
    private const SESSION = 'marketer_id';

    private const TTL = 300;

    /** زيارة رابط المسوّق: يُحفظ الرمز ثم صفحة التسجيل */
    public function track(string $code): RedirectResponse
    {
        Marketing::track($code);

        return redirect()->route('signup');
    }

    public function login(Request $request): View|RedirectResponse
    {
        if ($this->current($request)) {
            return redirect()->route('marketer.home');
        }

        return view('marketer.login', ['phone' => session('marketer_phone'), 'debug' => Sms::exposesCode() ? session('marketer_debug') : null]);
    }

    public function sendCode(Request $request): RedirectResponse
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:20']], [], ['phone' => __('الجوال')]);
        $phone = OnlineOrderService::phone($data['phone']) ?? throw ValidationException::withMessages(['phone' => Countries::invalidMessage()]);
        $m = Marketer::where('phone', $phone)->where('is_active', true)->first();
        if (Cache::has('mk-wait:'.$phone)) {
            throw ValidationException::withMessages(['phone' => __('أُرسل رمز قبل قليل — انتظر دقيقة ثم أعد الإرسال.')]);
        }
        Cache::put('mk-wait:'.$phone, 1, 60);
        $debug = null;
        // الرقم غير المسجّل يأخذ الرد نفسه، فلا تُكشف أرقام المسوقين
        if ($m) {
            $code = (string) random_int(1000, 9999);
            Cache::put('mk-code:'.$phone, ['hash' => hash('sha256', $code), 'tries' => 0], self::TTL);
            if (! Outbox::send(null, $phone, __('رمز الدخول إلى بوابة المسوقين: :code', ['code' => $code]), 'marketer_login')) {
                throw ValidationException::withMessages(['phone' => __('تعذر إرسال الرمز — حاول بعد قليل.')]);
            }
            $debug = $code;
        }

        return redirect()->route('marketer.login')->with(['marketer_phone' => $phone, 'marketer_debug' => $debug, 'status' => __('أرسلنا رمز الدخول إلى جوالك إن كان مسجلًا لدينا مسوّقًا.')]);
    }

    public function verify(Request $request): RedirectResponse
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:20'], 'code' => ['required', 'digits:4']], ['code.digits' => __('الرمز 4 أرقام.')]);
        $phone = OnlineOrderService::phone($data['phone']) ?? '';
        $row = Cache::get('mk-code:'.$phone);
        $back = fn (string $msg) => redirect()->route('marketer.login')->with('marketer_phone', $phone)->withErrors(['code' => $msg]);
        if (! $row || $row['tries'] >= 5) {
            return $back(__('انتهت صلاحية الرمز — اطلب رمزًا جديدًا.'));
        }
        if (! hash_equals($row['hash'], hash('sha256', $data['code']))) {
            Cache::put('mk-code:'.$phone, ['hash' => $row['hash'], 'tries' => $row['tries'] + 1], self::TTL);

            return $back(__('الرمز غير صحيح.'));
        }
        Cache::forget('mk-code:'.$phone);
        $m = Marketer::where('phone', $phone)->where('is_active', true)->firstOrFail();
        $request->session()->regenerate();
        $request->session()->put(self::SESSION, $m->id);
        $m->update(['last_login_at' => now()]);

        return redirect()->route('marketer.home');
    }

    public function logout(Request $request): RedirectResponse
    {
        $request->session()->forget(self::SESSION);

        return redirect()->route('marketer.login');
    }

    public function home(Request $request): View|RedirectResponse
    {
        $m = $this->current($request);
        if (! $m) {
            return redirect()->route('marketer.login');
        }

        return view('marketer.home', [
            'm' => $m,
            'balances' => Marketing::balances($m),
            'settings' => Marketing::settings(),
            'link' => Marketing::link($m),
            // يرى المسوّق اسم المتجر وتاريخه وحالة دفعه فقط
            'stores' => Establishment::where('marketer_id', $m->id)->with('subscription:id,establishment_id,status,started_at')->latest('marketer_at')->get(['id', 'name', 'marketer_at']),
            'commissions' => MarketerCommission::where('marketer_id', $m->id)->with('establishment:id,name')->latest('id')->limit(50)->get(),
            'payouts' => MarketerPayout::where('marketer_id', $m->id)->latest('id')->limit(20)->get(),
            'payingIds' => MarketerCommission::where('marketer_id', $m->id)->where('kind', '!=', 'reversal')->where('status', '!=', 'reversed')->distinct()->pluck('establishment_id')->flip(),
        ]);
    }

    public function payout(Request $request): RedirectResponse
    {
        $m = $this->current($request);
        abort_unless($m, 403);
        $request->merge(['iban' => $request->filled('iban') ? strtoupper(preg_replace('/\s+/', '', (string) $request->input('iban'))) : null]);
        $data = $request->validate([
            'iban' => ['nullable', 'regex:/^SA\d{22}$/'],
            'holder' => ['nullable', 'string', 'max:120'],
        ], ['iban.regex' => __('الآيبان سعودي يبدأ بـ SA ويليه 22 رقمًا.')]);
        $p = Marketing::requestPayout($m, $data['iban'] ?? null, $data['holder'] ?? null);

        return redirect()->route('marketer.home')->with('status', __('أُرسل طلب سحب :amount ريال، ونحوّله بعد المراجعة.', ['amount' => number_format((float) $p->amount, 2)]));
    }

    private function current(Request $request): ?Marketer
    {
        $id = $request->session()->get(self::SESSION);
        $m = $id ? Marketer::where('is_active', true)->find($id) : null;
        if ($id && ! $m) {
            $request->session()->forget(self::SESSION);
        }

        return $m;
    }
}
