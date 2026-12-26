<?php

namespace App\Http\Controllers;

use App\Models\Influencer;
use App\Models\InfluencerCampaign;
use App\Models\InfluencerPayout;
use App\Models\OnlineStore;
use App\Models\Promotion;
use App\Services\Influencers;
use App\Services\Promotions;
use App\Support\StoreDomain;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** المؤثرون والتسويق بالعمولة (TAS-2848): المؤثرون وأكوادهم وروابطهم، والحملات ونتائجها، وتسوية العمولة وتصديرها */
class InfluencerController extends Controller
{
    public function index(Request $request): View
    {
        $estId = $request->user()->establishment_id;
        [$from, $to] = $this->period($request);
        $influencers = Influencer::where('establishment_id', $estId)->with('promotion')->orderByDesc('is_active')->orderBy('name')->get();
        $stats = Influencers::stats($estId, $influencers->pluck('id')->all(), $from, $to);
        $cost = InfluencerCampaign::whereIn('influencer_id', $influencers->pluck('id'))->where('starts_on', '<=', $to)->where('ends_on', '>=', $from)
            ->groupBy('influencer_id')->selectRaw('influencer_id, SUM(ad_cost) c')->pluck('c', 'influencer_id');

        return view('influencers.index', [
            'influencers' => $influencers, 'stats' => $stats, 'cost' => $cost, 'from' => $from, 'to' => $to,
            'codes' => $this->freeCodes($estId),
        ]);
    }

    public function show(Request $request, Influencer $influencer): View
    {
        $this->own($request, $influencer);
        [$from, $to] = $this->period($request);
        $estId = $influencer->establishment_id;
        [$a, $b] = Influencers::window($from, $to);
        $stores = OnlineStore::where('establishment_id', $estId)->where('is_active', true)->orderBy('id')->get(['id', 'slug', 'name']);

        return view('influencers.show', [
            'i' => $influencer->load('promotion', 'campaigns', 'payouts.creator'),
            'stats' => Influencers::stats($estId, [$influencer->id], $from, $to)[$influencer->id],
            'campaigns' => $influencer->campaigns->map(fn ($c) => ['c' => $c] + Influencers::campaign($c)),
            'invoices' => Influencers::invoices($estId, [$influencer->id], $a, $b),
            'balance' => Influencers::balance($influencer),
            'links' => $stores->map(fn ($s) => ['name' => $s->name, 'url' => StoreDomain::route('store.show', $s->slug).'?ref='.$influencer->ref]),
            'from' => $from, 'to' => $to,
            'codes' => $this->freeCodes($estId, $influencer),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $estId = $request->user()->establishment_id;
        $i = DB::transaction(fn () => Influencer::create($this->validated($request) + ['establishment_id' => $estId]));

        return redirect()->route('influencers.show', $i)->with('status', __('تمت إضافة المؤثر «:name».', ['name' => $i->name]));
    }

    public function update(Request $request, Influencer $influencer): RedirectResponse
    {
        $this->own($request, $influencer);
        DB::transaction(fn () => $influencer->update($this->validated($request, $influencer)));

        return back()->with('status', __('تم تحديث بيانات «:name».', ['name' => $influencer->name]));
    }

    public function toggle(Request $request, Influencer $influencer): RedirectResponse
    {
        $this->own($request, $influencer);
        $influencer->update(['is_active' => ! $influencer->is_active]);
        // إيقاف المؤثر يوقف كوده أيضًا، وتفعيله يعيده
        $influencer->promotion?->update(['is_active' => $influencer->is_active]);

        return back()->with('status', __($influencer->is_active ? 'تم تفعيل «:name» وكوده.' : 'تم إيقاف «:name» وكوده.', ['name' => $influencer->name]));
    }

    public function storeCampaign(Request $request, Influencer $influencer): RedirectResponse
    {
        $this->own($request, $influencer);
        $influencer->campaigns()->create($this->campaignData($request));

        return back()->with('status', __('تمت إضافة الحملة.'));
    }

    public function updateCampaign(Request $request, Influencer $influencer, InfluencerCampaign $campaign): RedirectResponse
    {
        $this->own($request, $influencer);
        abort_unless($campaign->influencer_id === $influencer->id, 404);
        $campaign->update($this->campaignData($request));

        return back()->with('status', __('تم تحديث الحملة.'));
    }

    public function destroyCampaign(Request $request, Influencer $influencer, InfluencerCampaign $campaign): RedirectResponse
    {
        $this->own($request, $influencer);
        abort_unless($campaign->influencer_id === $influencer->id, 404);
        $campaign->delete();

        return back()->with('status', __('تم حذف الحملة.'));
    }

    public function storePayout(Request $request, Influencer $influencer): RedirectResponse
    {
        $this->own($request, $influencer);
        $d = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:99999999'],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'reference' => ['nullable', 'string', 'max:120'],
        ]);
        $influencer->payouts()->create($d + ['created_by' => $request->user()->id]);

        return back()->with('status', __('تم تسجيل تسوية بمبلغ :amount.', ['amount' => number_format((float) $d['amount'], 2)]));
    }

    public function destroyPayout(Request $request, Influencer $influencer, InfluencerPayout $payout): RedirectResponse
    {
        $this->own($request, $influencer);
        abort_unless($payout->influencer_id === $influencer->id, 404);
        $payout->delete();

        return back()->with('status', __('تم حذف التسوية.'));
    }

    /** كشف المؤثر CSV: فواتير الفترة بعمولة كل فاتورة، ثم التسويات */
    public function export(Request $request, Influencer $influencer): StreamedResponse
    {
        $this->own($request, $influencer);
        [$from, $to] = $this->period($request);
        [$a, $b] = Influencers::window($from, $to);
        $tz = config('app.display_timezone');
        $rows = [[__('الفاتورة'), __('التاريخ'), __('القناة'), __('العميل'), __('المبيعات قبل الضريبة'), __('المرتجع'), __('الصافي'), __('العمولة')]];
        foreach (Influencers::invoices($influencer->establishment_id, [$influencer->id], $a, $b) as $r) {
            $net = max(0, (float) $r->subtotal - (float) $r->returned);
            $rows[] = [$r->number, \Carbon\Carbon::parse($r->issued_at)->timezone($tz)->format('Y-m-d H:i'), $r->online_order_id ? __('المتجر الإلكتروني') : __('نقطة البيع'), $r->party_name ?? '',
                $r->subtotal, $r->returned, number_format($net, 2, '.', ''), number_format(Influencers::commission($influencer, $net, $net > 0.009 ? 1 : 0), 2, '.', '')];
        }
        $rows[] = [];
        $rows[] = [__('التسويات'), __('التاريخ'), __('المرجع'), '', '', '', '', __('المبلغ')];
        foreach ($influencer->payouts as $p) {
            $rows[] = ['', $p->paid_on->toDateString(), $p->reference ?? '', '', '', '', '', $p->amount];
        }
        $bal = Influencers::balance($influencer);
        $rows[] = [__('العمولة المستحقة الآن'), '', '', '', '', '', '', $bal['due']];

        return $this->csv('influencer-'.Str::slug($influencer->ref).'-'.$from.'_'.$to.'.csv', $rows);
    }

    /** أداء كل المؤثرين في الفترة CSV */
    public function exportAll(Request $request): StreamedResponse
    {
        $estId = $request->user()->establishment_id;
        [$from, $to] = $this->period($request);
        $list = Influencer::where('establishment_id', $estId)->with('promotion')->orderBy('name')->get();
        $stats = Influencers::stats($estId, $list->pluck('id')->all(), $from, $to);
        $rows = [[__('المؤثر'), __('الكود'), __('الزيارات'), __('الطلبات'), __('صافي المبيعات'), __('المرتجعات'), __('العملاء الجدد'), __('متوسط الطلب'), __('العمولة')]];
        foreach ($list as $i) {
            $s = $stats[$i->id];
            $rows[] = [$i->name, $i->promotion?->code ?? '', $s['visits'], $s['orders'], $s['sales'], round($s['returns'], 2), $s['new_customers'], $s['aov'], $s['commission']];
        }

        return $this->csv('influencers-'.$from.'_'.$to.'.csv', $rows);
    }

    private function csv(string $name, array $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($rows as $r) {
                fputcsv($out, $r);
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function own(Request $request, Influencer $influencer): void
    {
        abort_unless($influencer->establishment_id === $request->user()->establishment_id, 404);
    }

    /** الفترة بتوقيت المنشأة، والافتراضي آخر 30 يومًا */
    private function period(Request $request): array
    {
        $tz = config('app.display_timezone');
        $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d']]);
        $from = $request->query('from') ?: now($tz)->subDays(29)->toDateString();
        $to = $request->query('to') ?: now($tz)->toDateString();

        return $from <= $to ? [$from, $to] : [$to, $from];
    }

    /** أكواد الخصم غير المربوطة بمؤثر آخر */
    private function freeCodes(int $estId, ?Influencer $except = null)
    {
        $taken = Influencer::where('establishment_id', $estId)->whereNotNull('promotion_id')->when($except, fn ($q) => $q->whereKeyNot($except->id))->pluck('promotion_id');

        return Promotion::where('establishment_id', $estId)->whereNotNull('code')->whereNotIn('id', $taken)->orderBy('code')->get(['id', 'name', 'code', 'type', 'value']);
    }

    private function validated(Request $request, ?Influencer $influencer = null): array
    {
        $estId = $request->user()->establishment_id;
        $request->merge([
            'code' => Promotions::normalize($request->input('code')),
            'ref' => strtolower(trim((string) $request->input('ref'))) ?: null,
        ]);
        $taken = Influencer::where('establishment_id', $estId)->whereNotNull('promotion_id')->when($influencer, fn ($q) => $q->whereKeyNot($influencer->id))->pluck('promotion_id')->all();
        $own = $influencer?->promotion_id;
        $d = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:20'],
            'accounts' => ['nullable', 'array'],
            'accounts.*' => ['nullable', 'string', 'max:120'],
            'ref' => ['nullable', 'string', 'max:40', 'regex:/^[a-z0-9_\-]+$/', Rule::unique('influencers', 'ref')->where('establishment_id', $estId)->ignore($influencer?->id)],
            'code_mode' => ['required', Rule::in(['new', 'existing', 'none'])],
            'promotion_id' => ['nullable', 'required_if:code_mode,existing', 'integer', Rule::exists('promotions', 'id')->where('establishment_id', $estId)->whereNotNull('code'), Rule::notIn($taken)],
            'code' => ['nullable', 'required_if:code_mode,new', 'string', 'max:40', 'regex:/^[A-Z0-9_\-]+$/', Rule::unique('promotions', 'code')->where('establishment_id', $estId)->ignore($own)],
            'discount' => ['nullable', 'required_if:code_mode,new', 'numeric', 'min:0', 'max:100'],
            'max_uses' => ['nullable', 'integer', 'min:1', 'max:10000000'],
            'commission_type' => ['required', Rule::in(array_keys(Influencer::COMMISSION))],
            'commission_value' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'notes' => ['nullable', 'string', 'max:500'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'code.unique' => __('هذا الكود مستخدم في عرض آخر.'),
            'code.regex' => __('الكود حروف إنجليزية وأرقام و - و _ فقط.'),
            'ref.unique' => __('رمز الرابط مستخدم لمؤثر آخر.'),
            'ref.regex' => __('رمز الرابط حروف إنجليزية صغيرة وأرقام و - و _ فقط.'),
            'promotion_id.not_in' => __('هذا الكود مربوط بمؤثر آخر.'),
        ]);
        if ($d['commission_type'] === 'percent' && $d['commission_value'] > 100) {
            throw \Illuminate\Validation\ValidationException::withMessages(['commission_value' => __('النسبة لا تتجاوز 100%.')]);
        }
        $active = $request->boolean('is_active');
        $promotionId = match ($d['code_mode']) {
            'existing' => (int) $d['promotion_id'],
            'none' => null,
            // كود جديد: عرض بكود خصم نسبة على كل الأصناف، يُعدَّل لاحقًا من «العروض الترويجية» إن أراد التاجر قيودًا أخرى
            'new' => tap(Promotion::where('establishment_id', $estId)->find($own) ?? new Promotion(['establishment_id' => $estId, 'scope' => 'all', 'created_by' => $request->user()->id]), fn ($p) => $p->fill([
                'name' => __('كود المؤثر :name', ['name' => $d['name']]),
                'code' => $d['code'], 'type' => 'percent', 'value' => (float) $d['discount'], 'max_uses' => $d['max_uses'] ?? null, 'is_active' => $active,
            ])->save())->id,
        };

        return [
            'name' => $d['name'],
            'phone' => $d['phone'] ?? null,
            'accounts' => array_filter(array_intersect_key($d['accounts'] ?? [], Influencer::PLATFORMS)) ?: null,
            'ref' => $d['ref'] ?? $influencer?->ref ?? $this->newRef($estId, $d['code'] ?? $d['name']),
            'promotion_id' => $promotionId,
            'commission_type' => $d['commission_type'],
            'commission_value' => (float) $d['commission_value'],
            'notes' => $d['notes'] ?? null,
            'is_active' => $active,
        ];
    }

    private function newRef(int $estId, string $seed): string
    {
        $base = Str::limit(trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(Str::ascii($seed))), '-'), 30, '') ?: 'ref';
        $ref = $base;
        while (Influencer::where('establishment_id', $estId)->where('ref', $ref)->exists()) {
            $ref = $base.'-'.Str::lower(Str::random(4));
        }

        return $ref;
    }

    private function campaignData(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
            'ad_cost' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'target_roas' => ['required', 'numeric', 'min:0.1', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], ['ends_on.after_or_equal' => __('يجب أن تكون نهاية الحملة في يوم بدايتها أو بعده.')]);
    }
}
