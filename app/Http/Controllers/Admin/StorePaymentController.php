<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Platform\StoreScope;
use App\Models\Establishment;
use App\Models\EstablishmentDomain;
use App\Models\IbanManualReview;
use App\Models\Invoice;
use App\Models\LfeenPaymentCall;
use App\Models\LfeenPayMerchant;
use App\Models\OnlinePayment;
use App\Models\OnlineStore;
use App\Models\PlatformSetting;
use App\Models\ProviderSettlement;
use App\Models\StorePayout;
use App\Models\StorePayoutAccount;
use App\Models\StoreWalletEntry;
use App\Payments\Billing;
use App\Payments\Bnpl;
use App\Payments\HyperPay;
use App\Payments\HyperPaySettings;
use App\Payments\IbanVerification;
use App\Payments\LfeenPayments\Client as LfeenPayments;
use App\Payments\LfeenPayments\LfeenPaymentsException;
use App\Payments\LfeenPayments\Merchants;
use App\Payments\LfeenPayments\Settings as LfeenPaymentsSettings;
use App\Payments\LfeenPayments\Webhooks;
use App\Payments\ProviderSettlements;
use App\Services\PayoutAccounts;
use App\Services\PosPayLinks;
use App\Services\StoreApproval;
use App\Services\StorePayments;
use App\Support\InvoiceView;
use App\Support\StoreDomain;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * مدفوعات المتاجر الإلكترونية في لوحة المنصة (TAS-2771): التسويات المستحقة وتنفيذها، وأرصدة المحافظ،
 * والعمولات ومدة الحجز ويوم التسوية، ومفاتيح تابي وتمارا لحساب المنصة، وملف توثيق نطاق Apple Pay (TAS-2815).
 */
class StorePaymentController extends Controller
{
    public const TABS = ['approvals' => 'اعتماد المتاجر', 'accounts' => 'حسابات التسوية', 'manual' => 'التحقق اليدوي', 'payouts' => 'التسويات', 'wallets' => 'أرصدة المنشآت', 'payments' => 'مدفوعات العملاء', 'settlements' => 'تسويات تابي وتمارا', 'settings' => 'الإعداد'];

    public function index(Request $request): View
    {
        $pendingCount = StoreScope::apply(OnlineStore::query(), 'establishment')->whereIn('payments_status', ['pending', 'active'])->count(); // إعادة تشغيل، ومراجعة لاحقة لما يعمل تلقائيًا
        $accountsPending = StoreScope::apply(StorePayoutAccount::where('status', 'pending'), 'establishment')->count();
        $manualPending = IbanManualReview::where('status', 'pending')->count();
        // تفتح على طلبات الاعتماد حين يوجد طلب ينتظر، ثم حسابات التسوية بانتظار المراجعة، وإلا على التسويات
        $tab = array_key_exists((string) $request->query('tab'), self::TABS) ? $request->query('tab') : ($pendingCount ? 'approvals' : ($manualPending ? 'manual' : ($accountsPending ? 'accounts' : 'payouts')));
        $status = array_key_exists((string) $request->query('status'), StoreApproval::STATUSES + StorePayoutAccount::STATUSES) ? $request->query('status') : null;
        $now = now();

        return view('admin.store-payments', [
            'tab' => $tab,
            'settings' => StorePayments::platform(),
            'applePay' => $tab === 'settings' ? $this->applePayStatus() : null,
            'hyperpay' => $tab === 'settings' ? $this->hyperpayStatus() : null,
            'lfeenPayments' => $tab === 'settings' ? $this->lfeenPaymentsStatus() : null,
            'ibanVerify' => $tab === 'settings' ? ['mode' => IbanVerification::mode(), 'enabled' => IbanVerification::enabled()] : null,
            'totals' => [
                'pending' => (float) StoreWalletEntry::whereNull('store_payout_id')->where(fn ($q) => $q->whereNull('available_at')->orWhere('available_at', '>', $now))->sum('amount'),
                'available' => (float) StoreWalletEntry::whereNull('store_payout_id')->whereNotNull('available_at')->where('available_at', '<=', $now)->sum('amount'),
                'due' => (float) StorePayout::where('status', 'pending')->sum('net'),
                'fees' => (float) -StoreWalletEntry::whereIn('kind', ['fee', 'fee_refund', 'transfer'])->sum('amount'),
            ],
            'pendingCount' => $pendingCount,
            'accountsPending' => $accountsPending,
            'manualPending' => $manualPending,
            // طلبات التحقق اليدوي من الآيبان (TAS-3629): المفتوحة أولًا، ومعها المحاولات والقرار
            'reviews' => $tab === 'manual' ? IbanManualReview::with('establishment:id,public_id,name,cr_number', 'attempts.user:id,name', 'decider:id,name')
                ->orderByRaw("CASE status WHEN 'pending' THEN 0 ELSE 1 END")->latest('id')->paginate(30)->withQueryString() : null,
            'accounts' => $tab === 'accounts' ? StoreScope::apply(StorePayoutAccount::query(), 'establishment')->with('establishment:id,public_id,name,name_en,cr_number,legal_id_number,legal_nafath_id,legal_nafath_at,legal_absher_id,legal_absher_at')
                ->when($status && isset(StorePayoutAccount::STATUSES[$status]), fn ($q) => $q->where('status', $status))
                ->orderByRaw("CASE status WHEN 'pending' THEN 0 WHEN 'rejected' THEN 1 ELSE 2 END")->latest('submitted_at')->paginate(30)->withQueryString() : null,
            'status' => $status,
            'stores' => $tab === 'approvals' ? StoreScope::apply(OnlineStore::query(), 'establishment')->with(['establishment:id,public_id,name,cr_number,vat_number,settings', 'paymentReviews' => fn ($q) => $q->with('user:id,name', 'admin:id,name')->latest('id')])
                ->whereNotNull('payments_status')->when($status, fn ($q) => $q->where('payments_status', $status))
                ->orderByRaw("CASE payments_status WHEN 'pending' THEN 0 WHEN 'active' THEN 1 ELSE 2 END")->orderByDesc('payments_requested_at')->paginate(30)->withQueryString() : null,
            'payouts' => $tab === 'payouts' ? StoreScope::apply(StorePayout::query(), 'establishment')->with('establishment:id,public_id,name')->orderByRaw("CASE status WHEN 'pending' THEN 0 ELSE 1 END")->latest('id')->paginate(30)->withQueryString() : null,
            'wallets' => $tab === 'wallets' ? Establishment::whereIn('id', StoreWalletEntry::distinct()->pluck('establishment_id'))->orderBy('name')->get(['id', 'public_id', 'name', 'settings'])
                ->map(fn ($e) => ['est' => $e, 'b' => StorePayments::balances($e->id), 'account' => PayoutAccounts::for($e->id)]) : null,
            'settlements' => $tab === 'settlements' ? ProviderSettlement::latest('id')->paginate(30)->withQueryString() : null,
            'awaiting' => $tab === 'settlements' ? ProviderSettlements::awaitingSummary() : null,
            'payments' => $tab === 'payments' ? StoreScope::apply(OnlinePayment::query(), 'establishment')->with('establishment:id,public_id,name', 'order:id,public_id,number', 'invoice:id,public_id,number')->where('purpose', 'store_order')->latest('id')->paginate(40)->withQueryString() : null,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'card_fee_percent' => ['required', 'numeric', 'min:0', 'max:20'],
            'card_fee_fixed' => ['required', 'numeric', 'min:0', 'max:100'],
            'mada_fee_percent' => ['nullable', 'numeric', 'min:0', 'max:20'],
            'mada_fee_fixed' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'bnpl_fee_percent' => ['required', 'numeric', 'min:0', 'max:30'],
            'bnpl_fee_fixed' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'fee_vat' => ['nullable', 'boolean'],
            'hold_days' => ['required', 'integer', 'min:0', 'max:60'],
            'settle_days_card' => ['nullable', 'integer', 'min:0', 'max:60'],
            'payout_weekday' => ['required', 'integer', Rule::in(range(0, 6))],
            'transfer_fee_small' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'transfer_fee_large' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'transfer_fee_threshold' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'vat_number' => ['nullable', 'regex:/^3\d{13}3$/'],
            'vat_rate' => ['nullable', 'numeric', 'min:0', 'max:30'],
            'card_mode' => ['nullable', Rule::in(array_keys(PosPayLinks::CARD_MODES))],
        ] + self::bnplRules());
        $old = PlatformSetting::get('store_payments');
        $out = array_map('floatval', array_intersect_key($data, array_flip(['card_fee_percent', 'card_fee_fixed', 'bnpl_fee_percent'])))
            + ['hold_days' => (int) $data['hold_days'], 'payout_weekday' => (int) $data['payout_weekday'], 'vat_number' => $data['vat_number'] ?? null,
                'card_mode' => $data['card_mode'] ?? $old['card_mode'] ?? StorePayments::DEFAULTS['card_mode']];
        $out['bnpl_fee_fixed'] = (float) ($data['bnpl_fee_fixed'] ?? 0); // المبلغ الثابت للتقسيط، والضريبة على الرسوم (TAS-3933)
        $out['fee_vat'] = $request->boolean('fee_vat');
        foreach (['mada_fee_percent', 'mada_fee_fixed'] as $k) {
            $out[$k] = filled($data[$k] ?? null) ? (float) $data[$k] : null; // رسوم مدى (TAS-3933)، والفارغة = البطاقات
        }
        foreach (['transfer_fee_small', 'transfer_fee_large', 'transfer_fee_threshold', 'vat_rate'] as $k) {
            $out[$k] = (float) ($data[$k] ?? $old[$k] ?? StorePayments::DEFAULTS[$k]); // رسوم تحويل التسوية (TAS-3012)
        }
        // وصول المبالغ من المزودين (TAS-3089): عمولة لكل مزود (الفارغة = العامة)، وأيام الوصول، وانتظار التسوية المستوردة
        foreach (Bnpl::keys() as $p) {
            $out[$p.'_fee_percent'] = filled($data[$p.'_fee_percent'] ?? null) ? (float) $data[$p.'_fee_percent'] : null;
            if (isset(StorePayments::DEFAULTS['await_'.$p])) { // انتظار التسوية المستوردة لمن يدعمها (ProviderSettlements)
                $out['await_'.$p] = $request->has('await_'.$p) ? $request->boolean('await_'.$p) : (bool) ($old['await_'.$p] ?? StorePayments::DEFAULTS['await_'.$p]);
            }
        }
        foreach (['card', ...Bnpl::keys()] as $m) {
            $out['settle_days_'.$m] = (int) ($data['settle_days_'.$m] ?? $old['settle_days_'.$m] ?? StorePayments::DEFAULTS['settle_days_'.$m] ?? 7);
        }
        foreach (Bnpl::keys() as $p) {
            $class = Bnpl::PROVIDERS[$p];
            $fields = array_fill_keys($class::plain(), false) + array_fill_keys($class::secrets(), true);
            $out[$p] = ['live' => true, // الإنتاج فقط
                // إيقاف المزود في المنصة كلها (TAS-3203)، والجديد موقوف حتى يُشغَّل (TAS-3613)
                'on' => $request->has($p.'.on') ? $request->boolean($p.'.on') : (bool) ($old[$p]['on'] ?? ! in_array($p, Bnpl::OFF_BY_DEFAULT, true))];
            $changed = $request->boolean($p.'.remove');
            foreach ($fields as $k => $secret) {
                $v = trim((string) data_get($data, $p.'.'.$k));
                $changed = $changed || ($v !== '' && ($secret || $v !== ($old[$p][$k] ?? null)));
                $out[$p][$k] = $v === '' ? ($request->boolean($p.'.remove') ? null : ($old[$p][$k] ?? null)) : ($secret ? 'enc:'.Crypt::encryptString($v) : $v);
            }
            // تغيير المفاتيح أو البيئة يُسقط نتيجة الفحص السابقة (TAS-3067)، فتظهر الطريقة حتى يُفحص الجديد
            $out[$p]['checked'] = $changed ? null : ($old[$p]['checked'] ?? null);
            $out[$p]['webhook_id'] = $old[$p]['webhook_id'] ?? null; // رابط إشعارات تمارا المسجّل يُحدَّث عند الفحص التالي
        }
        PlatformSetting::put('store_payments', $out);

        return back()->with('status', __('تم حفظ إعداد مدفوعات المتاجر.'));
    }

    /** قواعد مزودي التقسيط في إعداد المنصة: التشغيل والعمولة وأيام الوصول، ومفاتيح كل مزود من كلاسه */
    private static function bnplRules(): array
    {
        $rules = [];
        foreach (Bnpl::PROVIDERS as $p => $class) {
            $rules += [$p.'_fee_percent' => ['nullable', 'numeric', 'min:0', 'max:30'], 'settle_days_'.$p => ['nullable', 'integer', 'min:0', 'max:60'], $p.'.on' => ['nullable', 'boolean']];
            foreach ($class::secrets() as $k) {
                $rules[$p.'.'.$k] = ['nullable', 'string', 'max:4096'];
            }
            foreach ($class::plain() as $k) {
                $rules[$p.'.'.$k] = ['nullable', 'string', 'max:600'];
            }
        }

        return $rules;
    }

    /**
     * «فحص المفاتيح» لتابي أو تمارا بحساب المنصة (TAS-3067): يسأل المزود بالمفاتيح المحفوظة ويحفظ النتيجة،
     * والفحص الفاشل يحجب الطريقة عن عملاء المتاجر بحساب المنصة حتى ينجح.
     */
    public function bnplCheck(string $provider): RedirectResponse
    {
        $back = redirect()->route('admin.store-payments.index', ['tab' => 'settings'])->withFragment('bnpl');
        $client = Bnpl::make($provider, StorePayments::platform()[$provider] ?? []);
        $name = __(Bnpl::NAMES[$provider]);
        if (! $client->configured()) {
            return $back->with('error', __('أدخل مفاتيح :provider أولًا.', ['provider' => $name]));
        }
        try {
            $r = $client->check(route('payments.bnpl.notify', $provider), null);
        } catch (ConnectionException) {
            $r = ['ok' => false, 'message' => __('تعذّر الاتصال بـ:provider. حاول بعد قليل.', ['provider' => $name])];
        }
        StorePayments::recordCheck(null, $provider, $r['ok'], $r['message']);
        if (! empty($r['webhook_id'])) {
            $all = PlatformSetting::get('store_payments');
            $all[$provider] = ['webhook_id' => $r['webhook_id']] + (array) ($all[$provider] ?? []);
            PlatformSetting::put('store_payments', $all);
        }

        return $r['ok'] ? $back->with('status', __('مفاتيح :provider صحيحة، والطريقة متاحة لعملاء المتاجر.', ['provider' => $name])) : $back->with('error', $r['message']);
    }

    /** مفاتيح HyperPay لحساب المنصة (TAS-2949): الأسرار مشفّرة، والحقل الفارغ يبقي المحفوظ، وما لم يُحفظ يبقى من .env */
    public function hyperpay(Request $request): RedirectResponse
    {
        $fields = array_keys(HyperPaySettings::FIELDS);
        $data = $request->validate([
            'mode' => ['nullable', Rule::in(HyperPaySettings::MODES)],
            'hp' => ['array'],
            'hp.token' => ['nullable', 'string', 'max:600'],
            'hp.webhook_secret' => ['nullable', 'string', 'max:200', 'regex:/^[0-9A-Fa-f]+$/'],
            ...array_fill_keys(array_map(fn ($k) => 'hp.'.str_replace('.', '_', $k), array_filter($fields, fn ($k) => str_contains($k, 'entities'))), ['nullable', 'string', 'max:64', 'regex:/^[0-9A-Za-z]+$/']),
            'clear' => ['array'],
            'clear.*' => [Rule::in(array_map(fn ($k) => str_replace('.', '_', $k), $fields))],
        ], ['hp.webhook_secret.regex' => __('سر الـ Webhook بصيغة hex كما في لوحة HyperPay.'), 'hp.*.regex' => __('المعرّف حروف إنجليزية وأرقام فقط.')]);
        $input = [];
        foreach ($fields as $k) {
            $input[$k] = data_get($data, 'hp.'.str_replace('.', '_', $k));
        }
        $clear = array_values(array_filter($fields, fn ($k) => in_array(str_replace('.', '_', $k), $data['clear'] ?? [], true)));
        HyperPaySettings::save($data['mode'] ?? null, $input, $clear);

        return redirect()->route('admin.store-payments.index', ['tab' => 'settings'])->withFragment('hyperpay')->with('status', __('تم حفظ مفاتيح HyperPay.'));
    }

    /** تشغيل الدفع الإلكتروني لاشتراكات المنصة أو إيقافه (TAS-3067)، والمطفأ يعيدها إلى طلب الترقية بالتحويل */
    public function billingOnline(Request $request): RedirectResponse
    {
        $on = (bool) $request->validate(['on' => ['required', 'boolean']])['on'];
        PlatformSetting::put(Billing::SETTING, ['on' => $on, 'at' => now()->toIso8601String(), 'by' => $request->user('platform')?->id] + array_intersect_key(PlatformSetting::get(Billing::SETTING), ['bnpl' => 1]));

        return redirect()->route('admin.store-payments.index', ['tab' => 'settings'])->withFragment('hyperpay')
            ->with('status', $on ? __('فُعّل دفع الاشتراكات بالبطاقة عبر HyperPay.') : __('أُوقف دفع الاشتراكات بالبطاقة حتى يُفعَّل من جديد.'));
    }

    /** تابي وتمارا في الدفع للمنصة (TAS-3178): التفعيل وحد المبلغ الأدنى والأقصى لكل مزود، بمفاتيح حساب المنصة نفسها */
    public function billingBnpl(Request $request): RedirectResponse
    {
        $rules = [];
        foreach (Billing::BNPL as $p) {
            $rules += [$p => ['array'], "$p.on" => ['nullable', 'boolean'], "$p.min" => ['nullable', 'numeric', 'min:0', 'max:100000'], "$p.max" => ['nullable', 'numeric', 'min:1', 'max:100000']];
        }
        $data = $request->validate($rules, [], collect(Billing::BNPL)->flatMap(fn ($p) => ["$p.min" => __('أقل مبلغ'), "$p.max" => __('أعلى مبلغ')])->all());
        $bnpl = [];
        foreach (Billing::BNPL as $p) {
            $bnpl[$p] = ['on' => (bool) ($data[$p]['on'] ?? false), 'min' => isset($data[$p]['min']) ? round((float) $data[$p]['min'], 2) : null, 'max' => isset($data[$p]['max']) ? round((float) $data[$p]['max'], 2) : null];
            if ($bnpl[$p]['min'] !== null && $bnpl[$p]['max'] !== null && $bnpl[$p]['max'] < $bnpl[$p]['min']) {
                throw ValidationException::withMessages(["$p.max" => __('أعلى مبلغ أقل من أقل مبلغ.')]);
            }
        }
        PlatformSetting::put(Billing::SETTING, ['bnpl' => $bnpl] + PlatformSetting::get(Billing::SETTING));

        return redirect()->route('admin.store-payments.index', ['tab' => 'settings'])->withFragment('billing-bnpl')->with('status', __('تم حفظ تابي وتمارا في الدفع للمنصة.'));
    }

    /** زر «تحقق»: صفحة دفع تجريبية بريال لكل وسيلة لها معرّف، بالمفاتيح الفعلية (المحفوظة أو من .env) */
    public function hyperpayCheck(HyperPay $hp): RedirectResponse
    {
        $back = redirect()->route('admin.store-payments.index', ['tab' => 'settings'])->withFragment('hyperpay');
        if ($hp->mode() !== 'simulator' && blank(HyperPaySettings::value('token'))) {
            return $back->with('error', __('أدخل رمز الوصول (Access token) أولًا.'));
        }
        if ($hp->methods() === []) {
            return $back->with('error', __('أدخل معرّف وسيلة واحدة على الأقل (مدى أو البطاقات أو Apple Pay).'));
        }
        $results = [];
        foreach ($hp->methods() as $m) {
            $results[$m] = $hp->probe($m) + ['at' => now()->toIso8601String()];
        }
        $failed = count(array_filter($results, fn ($r) => ! $r['ok']));

        return $back->with('hp_check', ['mode' => $hp->mode(), 'results' => $results])
            ->with($failed ? 'warning' : 'status', $failed ? __('رفضت HyperPay بعض المعرّفات. التفاصيل في قسم HyperPay.') : __('المفاتيح صحيحة: أنشأت HyperPay صفحة دفع تجريبية لكل وسيلة.'));
    }

    /** بوابة دفع لفين (TAS-2851): البيئة وبيانات العميل. السر مشفّر بمفتاح مستقل، والحقل الفارغ يبقي المحفوظ */
    public function lfeenPayments(Request $request): RedirectResponse
    {
        $fields = array_keys(LfeenPaymentsSettings::FIELDS);
        $data = $request->validate([
            'mode' => ['nullable', Rule::in(LfeenPaymentsSettings::MODES)],
            'lp' => ['array'],
            'lp.base_url' => ['nullable', 'url:https', 'max:200'],
            'lp.client_id' => ['nullable', 'string', 'max:100', 'regex:/^cli_(test|live)_[A-Za-z0-9_]+$/'],
            'lp.client_secret' => ['nullable', 'string', 'max:300'],
            'lp.scope' => ['nullable', 'string', 'max:300', 'regex:/^[a-z_:.]+( [a-z_:.]+)*$/'],
            'lp.webhook_secret' => ['nullable', 'string', 'max:300'],
            'lp.billing_merchant' => ['nullable', 'string', 'max:60', 'regex:/^mer_[A-Za-z0-9]+$/'],
            'route' => ['nullable', 'boolean'],
            'clear' => ['array'],
            'clear.*' => [Rule::in($fields)],
        ], ['lp.client_id.regex' => __('معرّف العميل يبدأ بـ cli_test_ أو cli_live_ كما أعطاه لفين.'), 'lp.scope.regex' => __('الصلاحيات كلمات إنجليزية تفصل بينها مسافة، مثل payments.write.'), 'lp.billing_merchant.regex' => __('معرّف المنشأة لدى لفين يبدأ بـ mer_.')]);
        $mode = $data['mode'] ?? null;
        $effective = $mode ?? config('lfeenpay.mode');
        $id = $data['lp']['client_id'] ?? null;
        $prefix = LfeenPaymentsSettings::CLIENT_PREFIX[$effective] ?? 'cli_test_';
        if (filled($id) && ! str_starts_with($id, $prefix)) {
            throw ValidationException::withMessages(['lp.client_id' => __('هذه البيئة تحتاج معرّفًا يبدأ بـ :prefix.', ['prefix' => $prefix])]);
        }
        $route = $request->has('route') ? $request->boolean('route') : null;
        if ($route && $effective === 'mock' && app()->isProduction()) {
            throw ValidationException::withMessages(['route' => __('المحاكي لا يحصّل مالًا حقيقيًا، فلا يُوجَّه إليه دفع العملاء في بيئة الإنتاج. اختر بيئة لفين التجريبية أو الحقيقية.')]);
        }
        LfeenPaymentsSettings::save($mode, (array) ($data['lp'] ?? []), $data['clear'] ?? [], $route);

        return redirect()->route('admin.store-payments.index', ['tab' => 'settings'])->withFragment('lfeen-payments')->with('status', __('تم حفظ إعداد بوابة لفين.'));
    }

    /** «اختبار الاتصال»: توكن جديد ثم GET /client، والنتيجة برقم Request-Id */
    public function lfeenPaymentsCheck(LfeenPayments $lp): RedirectResponse
    {
        $r = $lp->check();

        return redirect()->route('admin.store-payments.index', ['tab' => 'settings'])->withFragment('lfeen-payments')->with('lp_check', $r)
            ->with($r['ok'] ? 'status' : 'warning', $r['ok'] ? __('الاتصال ببوابة لفين يعمل.') : __('فشل الاتصال ببوابة لفين. التفاصيل في قسمها.'));
    }

    /**
     * رابط الإشعارات لدى لفين (TAS-3040): register = PUT webhook_endpoint برابط النظام (والسر يُحفظ فور وصوله)،
     * rotate = سر جديد، test = إشعار webhook.ping إلى الرابط المسجّل.
     */
    public function lfeenWebhook(Request $request, Webhooks $webhooks): RedirectResponse
    {
        $action = $request->validate(['action' => ['required', Rule::in(['register', 'rotate', 'test'])]])['action'];
        $back = redirect()->route('admin.store-payments.index', ['tab' => 'settings'])->withFragment('lfeen-webhook');
        try {
            $r = match ($action) {
                'register' => $webhooks->register(Webhooks::url()),
                'rotate' => $webhooks->rotate(),
                'test' => $webhooks->test(),
            };
        } catch (LfeenPaymentsException $e) {
            return $back->with('error', __('رفض لفين الطلب: :message', ['message' => $e->getMessage()]).($e->requestId ? ' · Request-Id: '.$e->requestId : ''));
        }

        return $back->with('status', match ($action) {
            'register' => ($r['secret_saved'] ?? false) ? __('سُجّل رابط الإشعارات لدى لفين وحُفظ سر التوقيع.') : __('سُجّل رابط الإشعارات لدى لفين، والسر المحفوظ سابقًا باقٍ.'),
            'rotate' => __('أصدر لفين سرًا جديدًا وحُفظ، ويبقى السابق مقبولًا حتى انتهاء مهلته.'),
            'test' => __('أرسل لفين إشعارًا تجريبيًا إلى رابط النظام.'),
        });
    }

    /** رفع ملف توثيق نطاق Apple Pay الذي يعطيه HyperPay، أو حذفه */
    public function applePay(Request $request): RedirectResponse
    {
        if ($request->boolean('remove')) {
            PlatformSetting::put('apple_pay', []);

            return back()->with('status', __('تم حذف ملف توثيق Apple Pay.'));
        }
        $request->validate(['domain_file' => ['required', 'file', 'max:64']]);
        $content = trim((string) file_get_contents($request->file('domain_file')->getRealPath()));
        if ($content === '' || ! mb_check_encoding($content, 'UTF-8') || preg_match('/[^\x20-\x7E\r\n\t]/', $content)) {
            throw ValidationException::withMessages(['domain_file' => __('الملف غير صالح: يجب أن يكون ملف التوثيق النصي الذي يعطيه HyperPay كما هو.')]);
        }
        PlatformSetting::put('apple_pay', ['domain_file' => $content, 'name' => $request->file('domain_file')->getClientOriginalName(), 'uploaded_at' => now()->toIso8601String()]);

        return back()->with('status', __('تم حفظ ملف توثيق Apple Pay، وصار متاحًا على كل النطاقات.'));
    }

    /** يقدّم ملف التوثيق على أي نطاق (المنصة ونطاقات المنشآت) لتتحقق منه Apple */
    public function applePayFile(): Response
    {
        $content = PlatformSetting::get('apple_pay')['domain_file'] ?? null;
        abort_unless(filled($content), 404);

        return response($content, 200, ['Content-Type' => 'text/plain', 'Cache-Control' => 'public, max-age=300']);
    }

    /**
     * حالة Apple Pay: البوابة ومعرّف Apple Pay فيها، والملف، والنطاقات التي يظهر فيها الزر (نطاقات المنصة،
     * ونطاقات المنشآت الموثقة للمتجر أو للنظام كله) وتُسجَّل في HyperPay.
     *
     * @return array{gateway: bool, mode: string, entity: bool, file: array<string, mixed>, domains: list<array{domain: string, owner: ?string}>}
     */
    private function applePayStatus(): array
    {
        $hp = app(HyperPay::class);
        $main = array_values(array_filter(StoreDomain::mainHosts(), fn ($h) => ! in_array($h, ['localhost', '127.0.0.1'], true)));
        $own = EstablishmentDomain::with('establishment:id,name')->whereIn('purpose', ['main', 'store'])->whereNotNull('verified_at')->orderBy('domain')->get(['establishment_id', 'domain']);

        return [
            'gateway' => $hp->enabled(),
            'mode' => $hp->mode(),
            'entity' => in_array('applepay', $hp->methods(), true),
            'file' => PlatformSetting::get('apple_pay'),
            'domains' => [...array_map(fn ($h) => ['domain' => $h, 'owner' => null], $main), ...$own->map(fn ($d) => ['domain' => $d->domain, 'owner' => $d->establishment?->name])->all()],
        ];
    }

    /** @return array{mode: string, methods: list<string>, enabled: bool, saved: array<string, mixed>, webhook: string} */
    private function hyperpayStatus(): array
    {
        $hp = app(HyperPay::class);

        return ['mode' => $hp->mode(), 'methods' => $hp->methods(), 'enabled' => $hp->enabled(), 'saved' => HyperPaySettings::saved(), 'webhook' => route('payments.webhook')];
    }

    private function lfeenPaymentsStatus(): array
    {
        $lp = app(LfeenPayments::class);

        return [
            'mode' => $lp->mode(), 'base_url' => $lp->baseUrl(), 'configured' => $lp->configured(), 'saved' => LfeenPaymentsSettings::saved(),
            'client_id' => LfeenPaymentsSettings::value('client_id'), 'token_expires_at' => $lp->tokenExpiresAt(),
            'routing' => LfeenPaymentsSettings::routing(), 'webhook_url' => Webhooks::url(), 'production' => app()->isProduction(),
            'calls' => LfeenPaymentCall::latest('id')->limit(8)->get(),
            // نطاقات المنصة كما يراها لفين (null = تعذّرت القراءة أو الإعداد ناقص)، والمنشآت المسجلة في البيئة الحالية
            'webhook' => $lp->configured() ? rescue(fn () => app(Webhooks::class)->get(), null, false) : null,
            'domains' => $lp->configured() ? rescue(fn () => app(Merchants::class)->platformDomains(), null, false) : null,
            'merchants' => LfeenPayMerchant::query()->where('mode', $lp->mode())->whereNotNull('merchant_id')->with('establishment:id,name,public_id')->latest('id')->limit(50)->get(),
        ];
    }

    /** إنشاء التسويات المستحقة الآن (بدل انتظار يوم التسوية) */
    /** قرار اعتماد المتجر للدفع الإلكتروني بحساب المنصة: اعتماد، أو رفض أو إيقاف بسبب (TAS-2774) */
    public function review(Request $request, OnlineStore $store, StoreApproval $approval): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', Rule::in(['approved', 'rejected', 'suspended'])], 'reason' => ['nullable', 'string', 'max:500']]);
        $approval->decide($store, $data['action'], $data['reason'] ?? null, auth('platform')->id());

        return back()->with('status', match ($data['action']) {
            'approved' => __('اعتُمد «:name»، وتظهر طرق الدفع الإلكتروني لعملائه.', ['name' => $store->name]),
            'rejected' => __('رُفض طلب «:name»، وأُبلغ التاجر بالسبب.', ['name' => $store->name]),
            default => __('أُوقف الدفع الإلكتروني في «:name»، وبقي الدفع عند الاستلام.', ['name' => $store->name]),
        });
    }

    /** اعتماد حساب التسوية أو رفضه بسبب (TAS-2953) */
    public function decideAccount(Request $request, Establishment $store, PayoutAccounts $accounts): RedirectResponse
    {
        $account = PayoutAccounts::for($store->id) ?? abort(404);
        $data = $request->validate(['action' => ['required', Rule::in(['approve', 'reject'])], 'reason' => ['nullable', 'string', 'max:300']]);
        $accounts->decide($account, $data['action'], $data['reason'] ?? null, auth('platform')->id());

        return back()->with('status', $data['action'] === 'approve'
            ? __('اعتُمد حساب التسوية لـ«:name»، وتُنشأ تسوياته من الدورة القادمة.', ['name' => $store->name])
            : __('رُفض حساب التسوية لـ«:name»، وأُبلغ المالك بالسبب.', ['name' => $store->name]));
    }

    /** قرار فريق المنصة في طلب التحقق اليدوي من الآيبان (TAS-3629) */
    public function decideIbanReview(Request $request, IbanManualReview $ibanReview, PayoutAccounts $accounts): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', Rule::in(['approve', 'reject'])], 'reason' => ['nullable', 'string', 'max:300']]);
        $accounts->decideManual($ibanReview, $data['action'], $data['reason'] ?? null, auth('platform')->id());
        $name = $ibanReview->establishment->name;

        return back()->with('status', $data['action'] === 'approve'
            ? __('وُثّق الآيبان يدويًا واعتُمد حساب التسوية لـ«:name».', ['name' => $name])
            : __('رُفض طلب التحقق اليدوي لـ«:name»، وأُبلغ المالك بالسبب.', ['name' => $name]));
    }

    /** المراجع يعيد التحقق من البنك لحساب التسوية (TAS-2960) */
    public function reverifyAccount(Establishment $store, PayoutAccounts $accounts): RedirectResponse
    {
        $account = $accounts->reverify(PayoutAccounts::for($store->id) ?? abort(404));

        return back()->with($account->verify_status === IbanVerification::VERIFIED ? 'status' : 'warning', $account->verifyLabel(false).'.');
    }

    public function accountCertificate(Establishment $store): StreamedResponse
    {
        $account = PayoutAccounts::for($store->id);
        abort_unless($account?->certificate_path && Storage::disk('local')->exists($account->certificate_path), 404);

        return Storage::disk('local')->response($account->certificate_path, $account->certificate_name ?: 'iban-certificate', [], 'inline');
    }

    public function prepare(StorePayments $payments): RedirectResponse
    {
        $n = $payments->preparePayouts();

        return redirect()->route('admin.store-payments.index', ['tab' => 'payouts'])->with('status', $n ? __('أُنشئت :n تسوية مستحقة.', ['n' => $n]) : __('لا توجد أرصدة متاحة لمنشآت لها حساب تسوية معتمد.'));
    }

    /** تنفيذ التسوية بعد التحويل البنكي: رقم الحوالة، ويُسجَّل سند التحويل في دفاتر المنشأة */
    public function pay(Request $request, StorePayout $payout, StorePayments $payments): RedirectResponse
    {
        $data = $request->validate(['reference' => ['required', 'string', 'max:80']], [], ['reference' => __('رقم الحوالة')]);
        try {
            $payments->markPaid($payout, $data['reference'], auth('platform')->id());
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('status', __('نُفّذت التسوية :number.', ['number' => $payout->number]));
    }

    public function cancel(StorePayout $payout): RedirectResponse
    {
        abort_unless($payout->status === 'pending', 404);
        try {
            StorePayments::cancelPayout($payout);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('status', __('أُلغيت التسوية :number، وعادت حركاتها إلى الرصيد المتاح.', ['number' => $payout->number]));
    }

    /** استيراد كشف تسوية تابي أو تمارا (TAS-3089): يطابق أسطره مع دفعات المتاجر بحساب المنصة ويُتيح مبالغها للتجار */
    public function importSettlement(Request $request, ProviderSettlements $settlements): RedirectResponse
    {
        $data = $request->validate([
            'provider' => ['required', Rule::in(array_keys(ProviderSettlements::PROVIDERS))],
            'file' => ['required', 'file', 'max:10240', 'mimes:xlsx,csv,txt'],
        ]);
        $st = $settlements->import($data['provider'], $request->file('file')->getRealPath(), $request->file('file')->getClientOriginalName(), auth('platform')->id());
        $msg = __('استُورد كشف :ref: طابق :m من :n سطرًا، والصافي :amount ر.س.', ['ref' => $st->reference, 'm' => $st->matched, 'n' => $st->rows, 'amount' => number_format((float) $st->amount, 2)]);

        return redirect()->route('admin.store-payments.index', ['tab' => 'settlements'])->with($st->unmatched ? 'warning' : 'status', $msg);
    }

    public function show(StorePayout $payout): View
    {
        return view('store-payout', ['payout' => $payout->load(StorePayout::STATEMENT, 'establishment'), 'admin' => true, 'platform' => StorePayments::platform()]);
    }

    /** مستند حركة في الكشف (TAS-3426) كما يراه العميل، للقراءة فقط: يُفتح فقط ما هو مرجع لحركة في هذا الكشف */
    public function invoice(StorePayout $payout, Invoice $invoice): View
    {
        $refs = $payout->load(StorePayout::STATEMENT)->entries->map(fn ($e) => $e->reference()['invoice']?->id)->filter();
        abort_unless($invoice->status === 'issued' && $refs->contains($invoice->id), 404);

        return view('invoices.a4', InvoiceView::printable($invoice, 'a4') + ['pdfUrl' => StoreDomain::route('invoices.public.pdf', $invoice->public_token), 'public' => true, 'platformView' => true]); // بلا عروض العميل (بطاقة المحفظة و«صُنع بلفين»)
    }
}
