<?php

namespace App\Http\Controllers;

use App\Models\Establishment;
use App\Models\Marketer;
use App\Models\MarketerCommission;
use App\Models\MarketerPayout;
use App\Models\PreviewLink;
use App\Platform\PreviewLinks;
use App\Support\ActivityCatalog;
use Illuminate\Validation\Rule;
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
 * وروابط التجربة (TAS-3182): حساب تجربة جاهز لنشاط عميله، و«ابدأ اشتراكك» فيه يمر برابط المسوّق فيُنسب إليه المشترك.
 */
class MarketerPortalController extends Controller
{
    private const SESSION = 'marketer_id';

    private const TTL = 300;

    /** زيارة رابط المسوّق: يُحفظ الرمز ثم صفحة التسجيل */
    public function track(Request $request, string $code): RedirectResponse
    {
        Marketing::track($code);

        // ?type من «ابدأ اشتراكك» في رابط التجربة (TAS-3182) يختار فئة النشاط في التسجيل
        return redirect()->route('signup', in_array($request->query('type'), ['retail', 'restaurant'], true) ? ['type' => $request->query('type')] : []);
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

    // ───────────── التسجيل الذاتي (TAS-3127) ─────────────

    public function join(Request $request): View|RedirectResponse
    {
        if ($this->current($request)) {
            return redirect()->route('marketer.home');
        }

        return view('marketer.join', ['phone' => session('marketer_join_phone'), 'debug' => Sms::exposesCode() ? session('marketer_debug') : null, 'settings' => Marketing::settings()]);
    }

    /** بيانات الطلب تُحفظ مؤقتًا مع رمز التحقق، ولا يُنشأ المسوّق إلا بعد تأكيد الجوال */
    public function joinCode(Request $request): RedirectResponse
    {
        abort_unless(Marketing::settings()['on'], 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'phone' => ['required', 'string', 'max:20'],
            'email' => ['required', 'email:filter', 'max:190'],
            'city' => ['required', 'string', 'max:60'],
            'channels' => ['required', 'array', 'min:1'],
            'channels.*' => [\Illuminate\Validation\Rule::in(array_keys(Marketer::CHANNELS))],
            'cr_number' => ['nullable', 'digits_between:7,20'],
            'terms' => ['accepted'],
        ], ['terms.accepted' => __('وافق على شروط البرنامج لإكمال التسجيل.'), 'channels.required' => __('اختر قناة تسويق واحدة على الأقل.')],
            ['name' => __('الاسم'), 'phone' => __('الجوال'), 'email' => __('البريد'), 'city' => __('المدينة'), 'cr_number' => __('السجل التجاري')]);
        $phone = OnlineOrderService::phone($data['phone']) ?? throw ValidationException::withMessages(['phone' => Countries::invalidMessage()]);
        if (Marketer::where('phone', $phone)->exists()) {
            throw ValidationException::withMessages(['phone' => __('هذا الجوال مسجّل في البرنامج. ادخل من صفحة الدخول.')]);
        }
        if (Cache::has('mk-wait:'.$phone)) {
            throw ValidationException::withMessages(['phone' => __('أُرسل رمز قبل قليل — انتظر دقيقة ثم أعد الإرسال.')]);
        }
        Cache::put('mk-wait:'.$phone, 1, 60);
        $code = (string) random_int(1000, 9999);
        Cache::put('mk-join:'.$phone, ['hash' => hash('sha256', $code), 'tries' => 0, 'data' => ['phone' => $phone] + collect($data)->except('terms')->all()], self::TTL * 2);
        if (! Outbox::send(null, $phone, __('رمز تأكيد التسجيل في برنامج المسوقين: :code', ['code' => $code]), 'marketer_login')) {
            throw ValidationException::withMessages(['phone' => __('تعذر إرسال الرمز — حاول بعد قليل.')]);
        }

        return redirect()->route('marketer.join')->with(['marketer_join_phone' => $phone, 'marketer_debug' => $code, 'status' => __('أرسلنا رمز التأكيد إلى جوالك.')]);
    }

    public function joinVerify(Request $request): RedirectResponse
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:20'], 'code' => ['required', 'digits:4']], ['code.digits' => __('الرمز 4 أرقام.')]);
        $phone = OnlineOrderService::phone($data['phone']) ?? '';
        $row = Cache::get('mk-join:'.$phone);
        $back = fn (string $msg) => redirect()->route('marketer.join')->with('marketer_join_phone', $phone)->withErrors(['code' => $msg]);
        if (! $row || $row['tries'] >= 5) {
            return redirect()->route('marketer.join')->withErrors(['phone' => __('انتهت صلاحية الرمز — أعد إرسال الطلب.')]);
        }
        if (! hash_equals($row['hash'], hash('sha256', $data['code']))) {
            Cache::put('mk-join:'.$phone, ['tries' => $row['tries'] + 1] + $row, self::TTL * 2);

            return $back(__('الرمز غير صحيح.'));
        }
        Cache::forget('mk-join:'.$phone);
        if (Marketer::where('phone', $phone)->exists()) {
            return redirect()->route('marketer.login')->withErrors(['phone' => __('هذا الجوال مسجّل في البرنامج. ادخل من صفحة الدخول.')]);
        }
        $d = $row['data'];
        $m = Marketer::create([
            'name' => $d['name'], 'phone' => $phone, 'email' => $d['email'], 'city' => $d['city'], 'channels' => array_values($d['channels']),
            'cr_number' => $d['cr_number'] ?? null, 'terms_at' => now(), 'status' => 'pending', 'code' => null, 'holder' => $d['name'], 'is_active' => true,
        ]);
        if (Marketing::settings()['auto_approve']) {
            Marketing::approve($m);
        }
        $request->session()->regenerate();
        $request->session()->put(self::SESSION, $m->id);
        $m->update(['last_login_at' => now()]);

        return redirect()->route('marketer.home')->with('status', $m->approved() ? __('أهلًا بك في البرنامج. رمزك ورابطك جاهزان.') : __('استلمنا طلبك، ونراجعه خلال يومي عمل، ونرسل لك رمزك عند الاعتماد.'));
    }

    /** شروط البرنامج العامة من إعدادات المنصة ونسب الباقات */
    public function terms(): View
    {
        $s = Marketing::settings();
        $plans = \App\Models\Plan::where('is_active', true)->orderBy('sort')->orderBy('id')->get();
        $rates = $plans->flatMap(fn ($p) => collect(array_keys(\App\Models\Plan::CYCLE_MONTHS))->filter(fn ($c) => $p->price($c) > 0)->map(fn ($c) => ['plan' => $p->label(), 'cycle' => $c, 'price' => $p->price($c)] + Marketing::rate($p->id, $c)))->values();

        return view('marketer.terms', ['settings' => $s, 'rates' => $rates]);
    }

    /** كشف العمولات CSV */
    public function statement(Request $request): \Symfony\Component\HttpFoundation\Response
    {
        $m = $this->current($request) ?? abort(403);
        $rows = MarketerCommission::where('marketer_id', $m->id)->with('establishment:id,name')->orderBy('id')->get()->map(fn ($c) => [
            $c->created_at->timezone(config('app.display_timezone'))->format('Y-m-d'), self::short($c->establishment?->name), __(MarketerCommission::KINDS[$c->kind] ?? $c->kind),
            $c->kind === 'reversal' ? '' : (float) $c->paid, (float) $c->amount, $c->stateLabel(), $c->reason(), $c->available_at->timezone(config('app.display_timezone'))->format('Y-m-d'),
        ]);

        return \App\Support\Spreadsheet::download('commissions-'.$m->code, [__('التاريخ'), __('المتجر'), __('النوع'), __('الاشتراك'), __('العمولة'), __('الحالة'), __('السبب'), __('الاستحقاق')], $rows, 'csv');
    }

    /** بيانات البنك: الآيبان باسم المسوّق نفسه */
    public function bank(Request $request): RedirectResponse
    {
        $m = $this->current($request) ?? abort(403);
        $request->merge(['iban' => strtoupper(preg_replace('/\s+/', '', (string) $request->input('iban')))]);
        $data = $request->validate([
            'iban' => ['required', 'regex:/^SA\d{22}$/'],
            'holder' => ['required', 'string', 'max:120'],
        ], ['iban.regex' => __('الآيبان سعودي يبدأ بـ SA ويليه 22 رقمًا.')], ['holder' => __('اسم صاحب الحساب')]);
        $m->update($data);

        return redirect()->route('marketer.home')->with('status', __('حُفظت بيانات البنك.'));
    }

    /** اسم مختصر للمتجر (أول كلمتين) لا يكشف أكثر من اللازم */
    public static function short(?string $name): string
    {
        $words = preg_split('/\s+/u', trim((string) $name)) ?: [];

        return $name ? implode(' ', array_slice($words, 0, 2)).(count($words) > 2 ? '…' : '') : '—';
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
            'link' => $m->approved() ? Marketing::link($m) : null,
            'stats' => Marketing::stats($m),
            // يرى المسوّق اسم المتجر المختصر وتاريخه وباقته وحالته فقط
            'stores' => Establishment::where('marketer_id', $m->id)->with('subscription:id,establishment_id,status,started_at,plan_id', 'subscription.plan:id,name,name_en')->latest('marketer_at')->get(['id', 'name', 'marketer_at']),
            'commissions' => MarketerCommission::where('marketer_id', $m->id)->with('establishment:id,name')->latest('id')->limit(50)->get(),
            'payouts' => MarketerPayout::where('marketer_id', $m->id)->latest('id')->limit(20)->get(),
            'previews' => $m->approved() ? PreviewLink::where('marketer_id', $m->id)->latest('id')->limit(30)->get() : collect(),
            'payingIds' => MarketerCommission::where('marketer_id', $m->id)->where('kind', '!=', 'reversal')->where('status', '!=', 'reversed')->distinct()->pluck('establishment_id')->flip(),
        ]);
    }

    public function payout(Request $request): RedirectResponse
    {
        $m = $this->current($request);
        abort_unless($m && $m->approved(), 403);
        $request->merge(['iban' => $request->filled('iban') ? strtoupper(preg_replace('/\s+/', '', (string) $request->input('iban'))) : null]);
        $data = $request->validate([
            'iban' => ['nullable', 'regex:/^SA\d{22}$/'],
            'holder' => ['nullable', 'string', 'max:120'],
        ], ['iban.regex' => __('الآيبان سعودي يبدأ بـ SA ويليه 22 رقمًا.')]);
        $p = Marketing::requestPayout($m, $data['iban'] ?? null, $data['holder'] ?? null);

        return redirect()->route('marketer.home')->with('status', __('أُرسل طلب سحب :amount ريال، ونحوّله بعد المراجعة.', ['amount' => number_format((float) $p->amount, 2)]));
    }

    /** رابط تجربة لنشاط يختاره المسوّق: يوم أو أسبوع، وحتى PreviewLink::MARKETER_ACTIVE رابطًا صالحًا معًا */
    public function preview(Request $request, PreviewLinks $previews): RedirectResponse
    {
        $m = $this->current($request);
        abort_unless($m && $m->approved(), 403);
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(PreviewLinks::profiles()))],
            'attachments' => ['present', 'array', 'min:1'], 'attachments.*' => [Rule::in(array_keys(PreviewLink::ATTACHMENTS))],
            'duration' => ['required', Rule::in(PreviewLink::MARKETER_DURATIONS)],
            'note' => ['nullable', 'string', 'max:120'],
        ], ['attachments.present' => $pick = __('اختر ما يُرفق بالحساب: متجرًا أو منيو أو الاثنين.'), 'attachments.min' => $pick], ['kind' => __('النشاط'), 'note' => __('اسم العميل')]);
        if (PreviewLink::active()->where('marketer_id', $m->id)->count() >= PreviewLink::MARKETER_ACTIVE) {
            throw ValidationException::withMessages(['kind' => __('لديك :n روابط تجربة صالحة، وهذا هو الحد. أوقف رابطًا لا تحتاجه ثم أنشئ غيره.', ['n' => PreviewLink::MARKETER_ACTIVE])]);
        }
        $link = $previews->create($data['kind'], $data['attachments'], now()->addDays(PreviewLink::DURATIONS[$data['duration']][1]), null, $data['note'] ?? null, $m);

        return redirect()->to(route('marketer.home').'#previews')->with('status', __('أُنشئ رابط تجربة لنشاط «:kind». انسخه وأرسله لعميلك.', ['kind' => __(ActivityCatalog::kinds()[$link->kind] ?? $link->kind)]))->with('preview_new', $link->id);
    }

    /** إيقاف رابط تجربة للمسوّق نفسه */
    public function previewStop(Request $request, PreviewLink $link): RedirectResponse
    {
        $m = $this->current($request);
        abort_unless($m && (int) $link->marketer_id === $m->id, 404);
        $link->update(['disabled_at' => $link->disabled_at ?? now()]);

        return redirect()->to(route('marketer.home').'#previews')->with('status', __('أُوقف رابط التجربة، ولا يدخل به أحد بعد الآن.'));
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
