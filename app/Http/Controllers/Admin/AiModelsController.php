<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiUsage;
use App\Support\AiModels;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * نماذج الذكاء باشتراك المنصة (TAS-4069) في «التكاملات»: مفاتيح Claude وChatGPT وGemini مشفّرة، والمزود الأساسي والاحتياطي،
 * والحد اليومي لكل منشأة، واختبار الاتصال، واستخدام آخر 30 يومًا بالرموز والتكلفة لكل مزود ولأكثر المنشآت استخدامًا.
 */
class AiModelsController extends Controller
{
    public function edit(): View
    {
        $since = now()->subDays(30)->startOfDay();
        $usage = AiUsage::query()->where('created_at', '>=', $since)->reorder()
            ->selectRaw('provider, count(*) as n, sum(input_tokens) as tin, sum(output_tokens) as tout, sum(cost) as cost')->groupBy('provider')->get()->keyBy('provider');
        $top = AiUsage::query()->where('created_at', '>=', $since)->whereNotNull('establishment_id')->reorder()
            ->selectRaw('establishment_id, count(*) as n, sum(input_tokens + output_tokens) as tokens, sum(cost) as cost')
            ->groupBy('establishment_id')->orderByDesc('n')->limit(8)->with('establishment:id,name')->get();
        $s = AiModels::settings();

        return view('admin.ai-models', [
            'settings' => $s,
            'hasKey' => collect(array_keys(AiModels::PROVIDERS))->mapWithKeys(fn ($p) => [$p => filled(AiModels::key($p))])->all(),
            'enabled' => AiModels::enabled(),
            'usage' => $usage,
            'top' => $top,
            'today' => AiUsage::where('created_at', '>=', now()->startOfDay())->count(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $providers = array_keys(AiModels::PROVIDERS);
        // التوكن المنسوخ من الطرفية يلتف على أسطر، فتُنسخ معه مسافات وأسطر وحروف خفية، وربما عنوانه قبله («Your OAuth token: sk-ant-…»)
        foreach ($providers as $p) {
            if (is_string($k = $request->input("providers.$p.key"))) {
                $k = preg_replace('/[\s\x{200B}-\x{200F}\x{2028}-\x{202F}\x{2060}\x{FEFF}]+/u', '', $k);
                $request->merge(['providers' => array_replace_recursive($request->input('providers', []), [$p => ['key' => ($i = strpos($k, 'sk-ant-')) ? substr($k, $i) : $k]])]);
            }
        }
        $rules = [
            'on' => ['boolean'],
            'primary' => ['nullable', Rule::in($providers)],
            'fallback' => ['nullable', Rule::in($providers)],
            'daily_limit' => ['required', 'integer', 'min:1', 'max:5000'],
            'remove' => ['array'], 'remove.*' => [Rule::in($providers)],
        ];
        $names = ['primary' => __('المزود الأساسي'), 'fallback' => __('المزود الاحتياطي'), 'daily_limit' => __('الحد اليومي لكل منشأة')];
        foreach ($providers as $p) {
            $rules["providers.$p.key"] = ['nullable', 'string', 'min:20', 'max:300', 'regex:/^[A-Za-z0-9_\-]+$/'];
            $rules["providers.$p.model"] = ['nullable', 'string', 'max:80', 'regex:/^[A-Za-z0-9_\-.:\/]+$/'];
            $rules["providers.$p.price_in"] = ['nullable', 'numeric', 'min:0', 'max:1000'];
            $rules["providers.$p.price_out"] = ['nullable', 'numeric', 'min:0', 'max:1000'];
            $names["providers.$p.key"] = __('مفتاح :name', ['name' => AiModels::name($p)]);
            $names["providers.$p.model"] = __('نموذج :name', ['name' => AiModels::name($p)]);
        }
        $data = $request->validate($rules, ['regex' => __('حروف إنجليزية وأرقام فقط.'), 'providers.*.key.regex' => __('في المفتاح رمز غير مقبول. انسخ المفتاح وحده كما ظهر، دون أي نص قبله أو بعده.')], $names);
        $remove = $data['remove'] ?? [];
        $hasKey = fn ($p) => $p && ! in_array($p, $remove, true) && (filled($data['providers'][$p]['key'] ?? null) || filled(AiModels::key($p)));
        if ($request->boolean('on') && ! $hasKey($data['primary'] ?? null)) {
            return back()->withErrors(['primary' => __('اختر مزودًا أساسيًا له مفتاح قبل التشغيل.')])->withInput();
        }
        AiModels::save(['on' => $request->boolean('on')] + $data, $remove);

        return redirect()->route('admin.ai-models.edit')->with('status', AiModels::enabled()
            ? __('حُفظ الإعداد، وصار مساعد لفين في صندوق الدعم يجيب التجار بالذكاء الاصطناعي.')
            : __('حُفظ الإعداد، والمساعد يجيب من مركز المساعدة فقط حتى يُشغَّل.'));
    }

    /** اختبار مزود بالمفتاح المحفوظ: سؤال قصير، والنتيجة تُحفظ «آخر فحص» */
    public function test(Request $request): RedirectResponse
    {
        $p = $request->validate(['provider' => ['required', Rule::in(array_keys(AiModels::PROVIDERS))]])['provider'];
        $back = redirect()->route('admin.ai-models.edit');
        if (! AiModels::key($p)) {
            return $back->with('error', __('احفظ مفتاح :name أولًا.', ['name' => AiModels::name($p)]));
        }
        // الفحص يجري بالعربية فيُحفظ «آخر فحص» بمفتاح الترجمة، ويُعرض بلغة من يفتح اللوحة
        $locale = app()->getLocale();
        app()->setLocale('ar');
        try {
            $r = AiModels::chat('Reply with the single word: OK', [['role' => 'user', 'text' => 'ping']], 20, [$p]);
            AiModels::recordCheck($p, true, $r['model']);
            app()->setLocale($locale);

            return $back->with('status', __(':name يعمل بالنموذج :model.', ['name' => AiModels::name($p), 'model' => $r['model']]));
        } catch (\Throwable $e) {
            AiModels::recordCheck($p, false, $e->getMessage());
            app()->setLocale($locale);

            return $back->with('error', __('تعذّر الاتصال بـ :name: :error', ['name' => AiModels::name($p), 'error' => mb_substr(__($e->getMessage()), 0, 200)]));
        }
    }
}
