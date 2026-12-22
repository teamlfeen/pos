<?php

namespace App\Http\Controllers;

use App\Models\MessageBalance;
use App\Models\MessageCreditMove;
use App\Models\MessageLog;
use App\Payments\Billing;
use App\Services\AutoReminders;
use App\Services\MessageCredits;
use App\Services\Outbox;
use App\Support\Calls;
use App\Support\MessageTexts;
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
