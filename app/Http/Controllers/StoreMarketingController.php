<?php

namespace App\Http\Controllers;

use App\Marketing\CatalogFeed;
use App\Marketing\MarketingReport;
use App\Marketing\MarketingTools;
use App\Marketing\ServerEvents;
use App\Models\OnlineStore;
use App\Models\StoreAdSpend;
use App\Models\StoreShortLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** أدوات التسويق والتحليلات لكل متجر (TAS-4162): الأدوات، والأحداث، والكتالوجات والروابط، والتقارير */
class StoreMarketingController extends Controller
{
    public const TABS = ['tools' => 'الأدوات', 'events' => 'الأحداث', 'catalog' => 'الكتالوجات والروابط', 'reports' => 'التقارير التسويقية'];

    public function show(Request $request, OnlineStore $store): View
    {
        $this->own($request, $store);
        $tab = array_key_exists($request->query('tab'), self::TABS) ? $request->query('tab') : 'tools';
        $set = MarketingTools::settings($store);
        $data = ['store' => $store, 'set' => $set, 'tab' => $tab, 'secrets' => collect(MarketingTools::secrets($store))->map(fn ($f) => array_keys(array_filter((array) $f)))->all()];
        if ($tab === 'catalog') {
            $data['links'] = $store->shortLinks()->latest('id')->get();
            $data['feeds'] = CatalogFeed::urls($store);
        }
        if ($tab === 'reports') {
            $data['report'] = MarketingReport::for($store, $request->query('from'), $request->query('to'), $request->query('platform'));
            $data['spends'] = $store->adSpends()->whereBetween('day', [$data['report']['from'], $data['report']['to']])
                ->when($data['report']['platform'], fn ($q, $p) => $q->where('platform', $p))->orderByDesc('day')->orderByDesc('id')->limit(100)->get();
        }

        return view('online-store-marketing', $data);
    }

    /** خانات أداة واحدة وتفعيلها: الرمز السري الفارغ يبقى كما هو، و«حذف الرمز» يمسحه */
    public function saveTool(Request $request, OnlineStore $store, string $tool): RedirectResponse
    {
        $this->own($request, $store);
        abort_unless(isset(MarketingTools::TOOLS[$tool]) && ! in_array($tool, MarketingTools::BUILTIN, true), 404);
        $fields = MarketingTools::TOOLS[$tool][2];
        $on = $request->boolean('on');
        $rules = ['on' => ['nullable', 'boolean']];
        $attrs = [];
        foreach ($fields as $f => [$label, , $re, $required, $secret]) {
            if ($f === 'events') {
                $rules['events'] = ['nullable', 'array'];
                $rules['events.*'] = ['nullable', 'string', 'max:40', 'regex:'.$re];
                $attrs['events.*'] = __($label);

                continue;
            }
            $have = $secret && MarketingTools::value($store, $tool, $f);
            // التعطيل من القائمة (toggle)، فخانات الأداة الإجبارية مطلوبة في النافذة مفعّلة أو معطّلة، كما في الواجهة
            $rules[$f] = [$required && ! $have ? 'required' : 'nullable', 'string', 'max:600', 'regex:'.$re];
            $attrs[$f] = __($label);
        }
        $request->merge(collect($fields)->keys()->reject(fn ($f) => $f === 'events')->mapWithKeys(fn ($f) => [$f => is_string($v = $request->input($f)) ? trim($v) : $v])->all());
        $d = $request->validate($rules, [], $attrs);

        $set = MarketingTools::settings($store);
        $secrets = MarketingTools::secrets($store);
        $row = ['on' => $on];
        foreach ($fields as $f => [, , , , $secret]) {
            if ($f === 'events') {
                $row['events'] = collect((array) ($d['events'] ?? []))->only(MarketingTools::TOOLS[$tool][3])->map(fn ($v) => strtolower(trim((string) $v)))->filter()->all();
            } elseif ($secret) {
                if ($request->boolean("forget_$f")) {
                    unset($secrets[$tool][$f]);
                } elseif (filled($d[$f] ?? null)) {
                    $secrets[$tool][$f] = $d[$f];
                }
            } else {
                $v = trim((string) ($d[$f] ?? ''));
                $row[$f] = $v === '' ? null : MarketingTools::normalize($tool, $f, $v);
            }
        }
        $set['tools'][$tool] = array_filter($row, fn ($v) => $v !== null && $v !== []);
        unset($set['status'][$tool]); // تغيّرت البيانات: الحالة من أول حدث أو اختبار جديد
        $store->update(['tracking' => MarketingTools::pack($set), 'marketing_secrets' => array_filter($secrets) ?: null]);

        return redirect()->route('online-stores.marketing', $store)->with('status', $on ? __('حُفظ ربط :tool.', ['tool' => MarketingTools::TOOLS[$tool][0]]) : __('عُطّلت :tool.', ['tool' => MarketingTools::TOOLS[$tool][0]]));
    }

    /** تفعيل أداة أو تعطيلها من القائمة مباشرة */
    public function toggleTool(Request $request, OnlineStore $store, string $tool): RedirectResponse
    {
        $this->own($request, $store);
        abort_unless(isset(MarketingTools::TOOLS[$tool]) && ! in_array($tool, MarketingTools::BUILTIN, true), 404);
        $set = MarketingTools::settings($store);
        $on = $request->boolean('on');
        $set['tools'][$tool] = ['on' => $on] + ($set['tools'][$tool] ?? []);
        if ($on && ($p = MarketingTools::problem($store, $tool, $set))) {
            return back()->with('error', MarketingTools::TOOLS[$tool][0].': '.$p);
        }
        $store->update(['tracking' => MarketingTools::pack($set)]);

        return back()->with('status', $on ? __('فُعّلت :tool.', ['tool' => MarketingTools::TOOLS[$tool][0]]) : __('عُطّلت :tool.', ['tool' => MarketingTools::TOOLS[$tool][0]]));
    }

    /** اختبار الربط: حدث اختبار من الخادم للأدوات التي تدعمه، وفحص المعرّف لدى المنصة لغيرها */
    public function testTool(Request $request, OnlineStore $store, string $tool): RedirectResponse
    {
        $this->own($request, $store);
        abort_unless(isset(MarketingTools::TOOLS[$tool]) && ! in_array($tool, MarketingTools::BUILTIN, true), 404);
        if ($p = MarketingTools::problem($store, $tool)) {
            return back()->with('error', MarketingTools::TOOLS[$tool][0].': '.$p);
        }
        [$ok, $msg] = app(ServerEvents::class)->test($store, $tool);
        MarketingTools::report($store, $tool, $ok, $ok ? null : $msg);

        return back()->with($ok ? 'status' : 'error', MarketingTools::TOOLS[$tool][0].': '.$msg);
    }

    public function saveEvents(Request $request, OnlineStore $store): RedirectResponse
    {
        $this->own($request, $store);
        $d = $request->validate(['events' => ['nullable', 'array'], 'events.*' => [Rule::in(array_keys(MarketingTools::EVENTS))]]);
        $set = MarketingTools::settings($store);
        $set['events'] = array_values(array_intersect(array_keys(MarketingTools::EVENTS), $d['events'] ?? []));
        $set['server'] = $request->boolean('server');
        $store->update(['tracking' => MarketingTools::pack($set)]);

        return redirect()->route('online-stores.marketing', [$store, 'tab' => 'events'])->with('status', __('حُفظت الأحداث.'));
    }

    /** لغة الكتالوج وعملته، وقواعد robots.txt */
    public function saveCatalog(Request $request, OnlineStore $store): RedirectResponse
    {
        $this->own($request, $store);
        $base = $store->establishment->currency ?? 'SAR';
        $d = $request->validate([
            'lang' => ['required', Rule::in(['ar', 'en'])],
            'currency' => ['required', Rule::in(array_keys(CatalogFeed::CURRENCIES))],
            'rate' => [Rule::requiredIf(fn () => $request->input('currency') !== $base), 'nullable', 'numeric', 'gt:0', 'max:100000'],
            'robots' => ['nullable', 'string', 'max:3000'],
        ], [], ['rate' => __('سعر التحويل'), 'robots' => __('قواعد الزحف')]);
        $set = MarketingTools::settings($store);
        $set['catalog'] = ['lang' => $d['lang'], 'currency' => $d['currency'], 'rate' => $d['currency'] === $base ? null : (float) $d['rate']];
        $set['robots'] = CatalogFeed::cleanRobots($d['robots'] ?? '');
        $store->update(['tracking' => MarketingTools::pack($set)]);

        return redirect()->route('online-stores.marketing', [$store, 'tab' => 'catalog'])->with('status', __('حُفظت إعدادات الكتالوج.'));
    }

    public function saveLink(Request $request, OnlineStore $store, ?StoreShortLink $link = null): RedirectResponse
    {
        $this->own($request, $store);
        abort_if($link && $link->online_store_id !== $store->id, 404);
        $request->merge(['code' => Str::lower(trim((string) $request->input('code')))]);
        $d = $request->validate([
            'code' => ['nullable', 'string', 'max:40', 'regex:/^[a-z0-9][a-z0-9-]{1,39}$/', Rule::unique('store_short_links')->where('online_store_id', $store->id)->ignore($link?->id)],
            'target' => ['required', 'string', 'max:500'],
            'utm_source' => ['nullable', 'string', 'max:100'], 'utm_medium' => ['nullable', 'string', 'max:100'], 'utm_campaign' => ['nullable', 'string', 'max:100'],
            'utm_term' => ['nullable', 'string', 'max:100'], 'utm_content' => ['nullable', 'string', 'max:100'],
        ], ['code.regex' => __('الاسم المختصر حروف إنجليزية صغيرة وأرقام وشرطة.')], ['code' => __('الاسم المختصر'), 'target' => __('الصفحة')]);
        $target = StoreShortLink::normalizeTarget($store, $d['target']);
        if ($target === null) {
            return back()->withInput()->withErrors(['target' => __('اكتب رابطًا من متجرك نفسه، مثل /products أو رابط منتج.')]);
        }
        $d['target'] = $target;
        $d['code'] = $d['code'] ?: StoreShortLink::freshCode($store);
        $link ? $link->update($d) : $store->shortLinks()->create($d);

        return redirect()->route('online-stores.marketing', [$store, 'tab' => 'catalog'])->with('status', __('حُفظ الرابط.'));
    }

    public function deleteLink(Request $request, OnlineStore $store, StoreShortLink $link): RedirectResponse
    {
        $this->own($request, $store);
        abort_if($link->online_store_id !== $store->id, 404);
        $link->delete();

        return back()->with('status', __('حُذف الرابط.'));
    }

    /** الإنفاق الإعلاني اليومي لكل منصة (وحملة اختيارية) */
    public function saveSpend(Request $request, OnlineStore $store): RedirectResponse
    {
        $this->own($request, $store);
        $d = $request->validate([
            'platform' => ['required', Rule::in(array_keys(MarketingReport::PLATFORMS))],
            'day' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now(config('app.display_timezone'))->toDateString()],
            'campaign' => ['nullable', 'string', 'max:120'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:10000000'],
        ], [], ['platform' => __('المنصة'), 'day' => __('اليوم'), 'campaign' => __('الحملة'), 'amount' => __('المبلغ')]);
        $store->adSpends()->create($d);

        return back()->with('status', __('سُجّل الإنفاق.'));
    }

    public function deleteSpend(Request $request, OnlineStore $store, StoreAdSpend $spend): RedirectResponse
    {
        $this->own($request, $store);
        abort_if($spend->online_store_id !== $store->id, 404);
        $spend->delete();

        return back()->with('status', __('حُذف الإنفاق.'));
    }

    private function own(Request $request, OnlineStore $store): void
    {
        abort_if($store->establishment_id !== $request->user()->establishment_id, 404);
    }
}
