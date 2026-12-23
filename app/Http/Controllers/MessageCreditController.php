<?php

namespace App\Http\Controllers;

use App\Models\MessageBalance;
use App\Models\MessageCreditMove;
use App\Models\MessageLog;
use App\Payments\Billing;
use App\Services\AutoReminders;
use App\Services\MessageCredits;
use App\Platform\PosControls;
use App\Services\OwnSms;
use App\Services\Outbox;
use App\Support\Calls;
use App\Support\MessageTexts;
use App\Support\Sms;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** رصيد الرسائل (TAS-2883): الرصيد والشحن، وما هو مجاني وما يُخصم، والاستهلاك وسجل الرسائل */
class MessageCreditController extends Controller
{
    public function show(Request $request, Billing $billing): View
    {
        $est = $request->user()->establishment;
        $tz = config('app.display_timezone');
        $data = $request->validate(['tier' => ['nullable', Rule::in(array_keys(Outbox::TIERS))], 'status' => ['nullable', Rule::in(['sent', 'failed', 'blocked'])]]);
        $monthFrom = now($tz)->startOfMonth()->setTimezone(config('app.timezone'));

        return view('settings.message-credits', [
            'settings' => MessageCredits::settings(),
            'balance' => MessageCredits::balance($est),
            'lowAlert' => MessageCredits::lowAlert($est),
            'ownAlert' => MessageBalance::query()->where('establishment_id', $est->id)->value('low_alert'),
            'basicToday' => MessageCredits::basicToday($est->id),
            'basicMonth' => MessageCredits::basicMonth($est->id),
            'basicLimits' => MessageCredits::basicLimits($est->id),
            'usage' => MessageCredits::usage($est, $monthFrom, now()),
            'logs' => MessageLog::query()->where('establishment_id', $est->id)
                ->when($data['tier'] ?? null, fn ($q, $t) => $q->where('tier', $t))
                ->when($data['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
                ->latest('id')->paginate(30)->withQueryString(),
            'moves' => MessageCreditMove::query()->where('establishment_id', $est->id)->latest('id')->limit(20)->get(),
            'methods' => $request->user()->isOwner() ? $billing->methods() : [],
            'isOwner' => $request->user()->isOwner(),
            'reminders' => AutoReminders::rulesFor($est) ? AutoReminders::settings($est) : null,
            'reminderRules' => AutoReminders::rulesFor($est),
            'callsOn' => Calls::available(),
            'textKinds' => MessageTexts::kindsFor($est),
            'texts' => MessageTexts::saved($est),
            'own' => [
                'state' => OwnSms::state($est), 'saved' => OwnSms::saved($est), 'allowed' => OwnSms::allowed($est), 'lock' => PosControls::lock($est, 'own_sms'),
                'balance' => OwnSms::state($est) === 'active' ? OwnSms::balance($est) : null,
                'sent' => MessageLog::query()->where('establishment_id', $est->id)->where('provider', 'own')->where('status', 'sent')->where('created_at', '>=', $monthFrom)->count(),
            ],
        ]);
    }

    /** حد تنبيه انخفاض الرصيد (فارغ = حد المنصة) */
    public function alert(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $data = $request->validate(['low_alert' => ['nullable', 'numeric', 'min:0', 'max:100000']], [], ['low_alert' => __('حد التنبيه')]);
        MessageBalance::query()->updateOrCreate(['establishment_id' => $request->user()->establishment_id], ['low_alert' => $data['low_alert'] ?? null]);

        return back()->with('status', __('حُفظ حد التنبيه.'));
    }

    /** يحفظ ربط مزوّد الرسائل الخاص (TAS-3868). المفتاح الفارغ يُبقي المحفوظ، ولا يعمل الربط إلا بعد رسالة تجريبية ناجحة */
    public function provider(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $est = $request->user()->establishment;
        abort_unless(OwnSms::allowed($est), 403, __('أوقفت إدارة المنصة المزوّد الخاص لمنشأتك.'));
        $saved = OwnSms::saved($est);
        $data = $request->validate([
            'driver' => ['required', Rule::in(array_keys(Sms::DRIVERS))],
            'key' => [Rule::requiredIf(fn () => blank($saved['key'] ?? null) || $request->input('driver') !== ($saved['driver'] ?? null)), 'nullable', 'string', 'max:500'],
            // اسم المرسل كما اعتمده المزوّد: حروف لاتينية وأرقام ومسافة وشرطة ونقطة (11 حرفًا عند أغلب المزودين)
            'sender' => ['required', 'string', 'max:11', 'regex:/^[A-Za-z0-9][A-Za-z0-9 .\-]*$/'],
            'url' => ['nullable', 'url:https', 'max:255'],
            'fallback' => ['nullable', 'boolean'],
        ], ['sender.regex' => __('اسم المرسل بحروف لاتينية وأرقام، كما اعتمده المزوّد.')],
            ['driver' => __('المزوّد'), 'key' => __('مفتاح الربط (API Key)'), 'sender' => __('اسم المرسل'), 'url' => __('رابط الإرسال')]);
        OwnSms::save($est, $data + ['fallback' => $request->boolean('fallback')]);

        return redirect()->to(route('message-credits.show').'#own-sms')->with('status', OwnSms::state($est) === 'active'
            ? __('حُفظ مزوّد الرسائل.') : __('حُفظ مزوّد الرسائل. أرسل رسالة تجريبية ليبدأ الإرسال منه.'));
    }

    /** رسالة تجريبية من حساب التاجر، ونجاحها يفعّل الربط */
    public function providerTest(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $est = $request->user()->establishment;
        abort_unless(OwnSms::allowed($est), 403, __('أوقفت إدارة المنصة المزوّد الخاص لمنشأتك.'));
        $data = $request->validate(['phone' => ['required', 'regex:/^05\d{8}$/']], ['phone.regex' => __('اكتب جوالًا سعوديًا بصيغة 05xxxxxxxx.')], ['phone' => __('الجوال')]);
        $r = OwnSms::test($est, $data['phone']);

        return redirect()->to(route('message-credits.show').'#own-sms')->with($r['ok'] ? 'status' : 'error', $r['ok']
            ? __('أُرسلت الرسالة التجريبية إلى :phone، وصارت رسائل منشأتك تُرسل من مزوّدك.', ['phone' => $data['phone']])
            : __('تعذّر الإرسال: :error', ['error' => (string) $r['error']]));
    }

    public function providerRemove(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        OwnSms::remove($request->user()->establishment);

        return redirect()->to(route('message-credits.show').'#own-sms')->with('status', __('أُلغي ربط مزوّد الرسائل، ورسائلك عبر المنصة.'));
    }

    /** قواعد التذكير الآلي: لكل قاعدة التشغيل، والقناة، والمدة قبل الموعد، ومحاولات الاتصال */
    public function reminders(Request $request): RedirectResponse
    {
        $est = $request->user()->establishment;
        $available = AutoReminders::rulesFor($est);
        abort_unless($available, 404);
        $rules = [];
        // تُحفظ القواعد المرسلة فقط، وما لم يُرسل يبقى كما هو
        $available = array_intersect_key($available, (array) $request->input('r', []));
        foreach (array_keys($available) as $key) {
            $rules += ["r.$key.on" => ['nullable', 'boolean'], "r.$key.channel" => ['required', Rule::in(['sms', 'call'])],
                "r.$key.hours" => ['required', 'integer', Rule::in(AutoReminders::HOURS)], "r.$key.attempts" => ['required', 'integer', 'between:1,3']];
        }
        $data = $request->validate($rules, [], ['r.*.channel' => __('القناة'), 'r.*.hours' => __('التوقيت'), 'r.*.attempts' => __('المحاولات')]);
        // قواعد الإضافات غير المفعّلة تبقى كما هي
        AutoReminders::save($est, collect(AutoReminders::settings($est))->merge(collect($available)->mapWithKeys(fn ($r, $key) => [$key => [
            'on' => (bool) ($data['r'][$key]['on'] ?? false), 'channel' => $data['r'][$key]['channel'], 'hours' => (int) $data['r'][$key]['hours'], 'attempts' => (int) $data['r'][$key]['attempts'],
        ]]))->all());

        return redirect()->to(route('message-credits.show').'#reminders')->with('status', __('حُفظ التذكير الآلي.'));
    }

    /** نصوص الرسائل للعملاء (TAS-3280): الفارغ يعيد النص الافتراضي، والنص الذي فيه رابط لا يُحفظ بدونه */
    public function texts(Request $request): RedirectResponse
    {
        $est = $request->user()->establishment;
        $kinds = MessageTexts::kindsFor($est);
        $rules = [];
        foreach ($kinds as $kind => $k) {
            $need = array_values(array_intersect(MessageTexts::REQUIRED, $k[2]));
            $rules["t.$kind"] = ['nullable', 'string', 'max:320', function ($attr, $value, $fail) use ($need) {
                foreach ($need as $var) {
                    if (! str_contains((string) $value, $var)) {
                        $fail(__('أبقِ المتغير :var في النص، فبدونه لا يصل العميل إلى صفحته.', ['var' => $var]));
                    }
                }
            }];
        }
        $data = $request->validate($rules, [], collect($kinds)->mapWithKeys(fn ($k, $kind) => ["t.$kind" => __($k[0])])->all());
        $settings = $est->settings ?? [];
        $settings['sms_templates'] = MessageTexts::clean((array) ($data['t'] ?? []), $kinds, MessageTexts::saved($est)) ?: null;
        $est->forceFill(['settings' => array_filter($settings, fn ($v) => $v !== null)])->save();

        return redirect()->to(route('message-credits.show').'#texts')->with('status', __('حُفظت نصوص الرسائل.'));
    }
}
