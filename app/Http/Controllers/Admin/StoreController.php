<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AccountChange;
use App\Models\Activity;
use App\Models\DesktopDevice;
use App\Models\Establishment;
use App\Models\OnlinePayment;
use App\Models\PaymentCard;
use App\Models\Plan;
use App\Models\PlatformControlChange;
use App\Models\SectorRequest;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Platform\ActivityAccess;
use App\Platform\AddonLedger;
use App\Platform\DemoStores;
use App\Platform\DesktopLicenses;
use App\Platform\Marketing;
use App\Platform\MerchantRecord;
use App\Platform\PaymentEnv;
use App\Platform\PlanLimits;
use App\Platform\PosControls;
use App\Platform\Signup;
use App\Platform\StoreProvisioner;
use App\Platform\StoreReferrals;
use App\Platform\StoreScope;
use App\Platform\SubscriptionBilling;
use App\Services\AccountSecurity;
use App\Services\BranchChannels;
use App\Services\LegalVerification;
use App\Services\UserInvitation;
use App\Support\ActivityCatalog;
use App\Support\BranchBrand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** إدارة المتاجر: القائمة، والتفاصيل، والاشتراك، وتسجيل الدفعات، والإيقاف والتشغيل */
class StoreController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q'));
        $state = $request->query('state');
        $stores = Establishment::query()->with(['subscription.plan', 'users' => fn ($u) => $u->where('role', 'owner')])
            ->withCount(['branches', 'users', 'sectorRequests as sector_requests_count' => fn ($r) => $r->where('status', 'pending')])
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('vat_number', 'like', "%{$q}%")
                ->orWhereHas('users', fn ($u) => $u->where('email', 'like', "%{$q}%")->orWhere('phone', 'like', "%{$q}%"))))
            ->when($request->query('legal') === 'pending', fn ($b) => $b->where('legal_status', 'pending'))
            ->when($request->query('legal') === 'sectors', fn ($b) => $b->whereHas('sectorRequests', fn ($r) => $r->where('status', 'pending')))
            ->when($request->filled('plan'), fn ($b) => $b->whereHas('subscription', fn ($s) => $s->where('plan_id', $request->integer('plan'))))
            ->tap(fn ($b) => StoreScope::apply($b)) // الإنتاج أو التجربة أو الكل من القائمة بجوار العنوان (TAS-3877)
            ->latest('id')->get();
        // عدد كل حالة قبل تصفيتها، لتبويبات الحالة فوق الجدول
        $stateCounts = $stores->countBy(fn ($e) => $e->subscription?->state() ?? 'none');
        if ($state) {
            $stores = $stores->filter(fn ($e) => ($e->subscription?->state() ?? 'none') === $state)->values();
        }

        return view('admin.stores', ['stores' => $stores, 'plans' => Plan::orderBy('sort')->get(), 'q' => $q, 'state' => $state, 'stateCounts' => $stateCounts]);
    }

    public function show(Establishment $store, PlanLimits $limits): View
    {
        $store->load('subscription.plan', 'subscription.requestedPlan', 'branches');

        return view('admin.store', [
            'store' => $store,
            'sub' => $store->subscription,
            'owner' => $owner = $store->users()->where('role', 'owner')->first(),
            'accountLog' => $owner ? AccountChange::query()->where('establishment_id', $store->id)->with('user:id,name', 'admin:id,name')->latest('id')->limit(30)->get() : collect(),
            'usage' => $limits->usage($store->id),
            'controlLog' => PlatformControlChange::query()->where('establishment_id', $store->id)->with('admin:id,name')->latest('id')->limit(30)->get(),
            'desktopDevices' => DesktopDevice::with('user:id,name')->where('establishment_id', $store->id)->orderByRaw('CASE WHEN revoked_at IS NULL THEN 0 ELSE 1 END')->orderByDesc('last_seen_at')->limit(100)->get(),
            'plans' => Plan::orderBy('sort')->get(),
            'payments' => $store->subscriptionPayments()->with('plan', 'recorder')->latest('id')->get(),
            'online' => OnlinePayment::query()->where('establishment_id', $store->id)->where('purpose', '!=', 'store_order')->with('plan')->latest('id')->limit(30)->get(),
            'card' => PaymentCard::query()->where('establishment_id', $store->id)->latest('id')->first(),
            'record' => MerchantRecord::for($store),
            ...AddonLedger::forEstablishment($store->id),
            'stats' => [
                'invoices' => DB::table('invoices')->where('establishment_id', $store->id)->where('status', 'issued')->where('kind', 'sale')->count(),
                'sales' => (float) DB::table('invoices')->where('establishment_id', $store->id)->where('status', 'issued')->where('kind', 'sale')->sum('total'),
                'products' => DB::table('products')->where('establishment_id', $store->id)->count(),
                'last_login' => DB::table('users')->where('establishment_id', $store->id)->max('last_login_at'),
            ],
        ]);
    }

    public function store(Request $request, StoreProvisioner $provisioner): RedirectResponse
    {
        $data = $request->validate([
            'store_name' => ['required', 'string', 'max:120'],
            'store_name_other' => ['nullable', 'string', 'max:120'],
            'owner_name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')],
            'phone' => ['nullable', 'regex:/^05\d{8}$/'],
            'password' => ['nullable', Password::min(8)],
            'plan_id' => ['required', Rule::exists('plans', 'id')],
            'cycle' => ['required', Rule::in(array_keys(Subscription::CYCLES))],
            'trial_days' => ['required', 'integer', 'min:0', 'max:365'],
            'business_mode' => ['nullable', Rule::in(array_keys(Activity::MODES))],
            'business_kind' => ['nullable', Rule::in(array_keys(Activity::kinds((string) ($request->input('business_mode') ?: 'retail'))))],
            'demo' => ['boolean'],
            'channels' => ['nullable', 'array'],
            'channels.*' => [Rule::in(array_keys(BranchChannels::CHANNELS))],
        ], ['phone.regex' => __('اكتب رقم الجوال بالصيغة 05XXXXXXXX.')]);
        $owner = $provisioner->create($data, Plan::findOrFail($data['plan_id']), $data['cycle'], $data['trial_days']);
        // قنوات الفرع الأول كما في التسجيل (TAS-3921)، وبلا اختيار يبقى المحل كما كان
        if ($channels = BranchChannels::clean($data['channels'] ?? [])) {
            Signup::applyChannels($owner->establishment, BranchChannels::single($owner->establishment) ? [$channels[0]] : $channels);
        }
        $status = __('تم إنشاء المتجر «:name».', ['name' => $data['store_name']]);
        if ($request->boolean('demo')) {
            DemoStores::make($owner->establishment, auth('platform')->user());
            $status = __('تم إنشاء المنشأة التجريبية «:name»: الدفع في متجرها الإلكتروني بوضع التجربة، ولا تدخل في التسويات ولا في إحصاءات المنصة.', ['name' => $data['store_name']]);
        }
        if ($owner->isPendingInvite()) {
            $link = UserInvitation::send($owner);
            $status .= ' '.__('وأُرسلت إلى المالك دعوة على :email ليعيّن كلمة مروره (الرابط صالح 7 أيام): :link', ['email' => $owner->email, 'link' => $link]);
        }

        return redirect()->route('admin.stores.show', $owner->establishment)->with('status', $status);
    }

    /** تعديل الاشتراك مباشرة (الباقة، والدورة، والحالة، والتواريخ، والملاحظات) */
    public function subscription(Request $request, Establishment $store): RedirectResponse
    {
        $data = $request->validate([
            'plan_id' => ['required', Rule::exists('plans', 'id')],
            'cycle' => ['required', Rule::in(array_keys(Subscription::CYCLES))],
            'status' => ['required', Rule::in(['pending', 'trial', 'active', 'cancelled'])],
            'pay_by' => ['nullable', 'date', 'required_if:status,pending'],
            'trial_ends_at' => ['nullable', 'date', 'required_if:status,trial'],
            'ends_at' => ['nullable', 'date'],
            'admin_notes' => ['nullable', 'string', 'max:2000'],
        ], ['trial_ends_at.required_if' => __('حدد نهاية المهلة.'), 'pay_by.required_if' => __('حدد آخر موعد للدفع.')]);
        $sub = $store->subscription ?? new Subscription(['establishment_id' => $store->id]);
        $sub->fill($data + ['suspend_reason' => null])->save();

        return back()->with('status', __('تم تحديث الاشتراك.'));
    }

    /** تسجيل دفعة: تمدد الفترة من نهايتها الحالية (أو من اليوم إذا انتهت) وتفعّل الاشتراك */
    public function payment(Request $request, Establishment $store): RedirectResponse
    {
        $sub = $store->subscription;
        abort_unless($sub, 404);
        $data = $request->validate([
            'plan_id' => ['required', Rule::exists('plans', 'id')],
            'cycle' => ['required', Rule::in(array_keys(Subscription::CYCLES))],
            'periods' => ['required', 'integer', 'min:1', 'max:36'],
            'amount' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'method' => ['required', Rule::in(array_keys(SubscriptionPayment::METHODS))],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        app(SubscriptionBilling::class)->record($sub, $data, $request->user('platform')->id);

        return back()->with('status', __('تم تسجيل الدفعة وتفعيل الاشتراك.'));
    }

    /** تنفيذ طلب الإلغاء بالضمان: يُسجَّل المبلغ المحوَّل ومرجعه، ويُلغى الاشتراك فيتوقف الدخول */
    public function refund(Request $request, Establishment $store): RedirectResponse
    {
        $sub = $store->subscription;
        abort_unless($sub && $sub->hasOpenCancellation() && $sub->cancel_refund, 404);
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0', 'max:'.$sub->paidTotal()],
            'reference' => ['required', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:2000'],
        ], [], ['amount' => __('المبلغ المسترد'), 'reference' => __('مرجع التحويل')]);
        $sub->update([
            'status' => 'cancelled', 'cancelled_at' => now(), 'refunded_at' => now(), 'refund_amount' => $data['amount'], 'refund_reference' => $data['reference'],
            'admin_notes' => trim(($sub->admin_notes ? $sub->admin_notes."\n" : '').($data['note'] ?? '')) ?: null,
        ]);
        Marketing::reverseFor($store); // عمولة المسوّق تُلغى مع الاسترداد (TAS-2975)
        StoreReferrals::cancelFor($store); // ومكافأة التاجر المحيل (TAS-3951)

        return back()->with('status', __('تم تسجيل الاسترداد وإلغاء الاشتراك.'));
    }

    public function suspend(Request $request, Establishment $store): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        abort_unless($store->subscription, 404);
        $store->subscription->update(['status' => 'suspended', 'suspend_reason' => $data['reason']]);

        return back()->with('status', __('تم إيقاف المتجر. لا يستطيع مستخدموه الدخول إلى النظام.'));
    }

    /** إبطال نسخة سطح مكتب واحدة للمتجر (TAS-3110) */
    public function revokeDesktop(Request $request, Establishment $store, DesktopDevice $device): RedirectResponse
    {
        abort_unless($device->establishment_id === $store->id, 404);
        DesktopLicenses::revoke($device, 'platform', $request->user('platform')->name);

        return back()->with('status', __('أُبطل ترخيص «:name». تتوقف النسخة عند فحصها التالي وتُمسح بياناتها من الجهاز.', ['name' => $device->name]));
    }

    public function revokeAllDesktop(Request $request, Establishment $store): RedirectResponse
    {
        $n = DesktopLicenses::revokeAll($store, 'platform', $request->user('platform')->name);

        return back()->with('status', __('أُبطلت :n نسخة من تطبيق سطح المكتب.', ['n' => $n]));
    }

    /** تعديل بيانات المالك (TAS-3051): الاسم والبريد والجوال بسبب يُسجَّل، ويُشعَر المالك بالبريد */
    public function owner(Request $request, Establishment $store): RedirectResponse
    {
        $owner = $this->ownerOf($store);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:190'],
            'phone' => ['nullable', 'string', 'max:20'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ], [], ['reason' => __('سبب التعديل')]);
        if (filled($data['phone']) && ! preg_match('/^05\d{8}$/', AccountSecurity::phone($data['phone']))) {
            throw ValidationException::withMessages(['phone' => __('اكتب رقم الجوال بالصيغة 05XXXXXXXX.')]);
        }
        $changed = AccountSecurity::adminUpdate($owner, $data, $data['reason'], $request->user('platform'), $request);

        return back()->with('status', ! $changed ? __('لم يتغيّر شيء.') : (in_array('email', $changed, true)
            ? __('حُفظت بيانات المالك. أُرسل رابط توثيق إلى البريد الجديد، وإشعار إلى البريد السابق.')
            : __('حُفظت بيانات المالك، وأُشعر بالبريد.')));
    }

    /** رابط تعيين كلمة المرور للمالك (لا يكتب المشرف كلمة مرور) */
    public function ownerPasswordLink(Request $request, Establishment $store): RedirectResponse
    {
        $owner = $this->ownerOf($store);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']], [], ['reason' => __('السبب')]);
        AccountSecurity::sendPasswordLink($owner, $data['reason'], $request->user('platform'), $request);

        return back()->with('status', __('أُرسل رابط تعيين كلمة المرور إلى :email.', ['email' => $owner->email]));
    }

    /** إعادة إرسال رابط توثيق البريد للمالك */
    public function ownerVerification(Request $request, Establishment $store): RedirectResponse
    {
        $owner = $this->ownerOf($store);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']], [], ['reason' => __('السبب')]);
        AccountSecurity::sendVerification($owner, $data['reason'], $request->user('platform'), $request);

        return back()->with('status', __('أُرسل رابط التوثيق إلى :email.', ['email' => $owner->email]));
    }

    private function ownerOf(Establishment $store): User
    {
        return $store->users()->where('role', 'owner')->firstOrFail();
    }

    /** توثيق المنشأة (TAS-2787): الأدمن يصحّح نوع الكيان وأرقامه، ثم يعتمد الشارات الصحيحة أو يرفض بسبب */
    public function legal(Request $request, Establishment $store, LegalVerification $verification): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['approve', 'reject'])],
            'legal_type' => ['required', Rule::in(array_keys(Establishment::LEGAL_TYPES))],
            'cr_number' => ['nullable', Rule::requiredIf($request->input('action') === 'approve' && $request->input('legal_type') === 'company'), 'digits:10'],
            'freelance_number' => ['nullable', 'required_if:legal_type,freelance', 'string', 'max:20', 'regex:/^\s*(FL)?[\s-]*\d{6,12}\s*$/i'],
            'sbc_url' => ['nullable', 'string', 'max:300', function ($attr, $value, $fail) {
                LegalVerification::sbcUrlValid($value) || $fail(__('رابط التوثيق ليس من موقع المركز السعودي للأعمال.'));
            }],
            'badges' => ['array', 'required_if:action,approve'],
            'badges.*' => [Rule::in(['sbc', 'freelance', 'cr', 'vat'])],
            'note' => ['nullable', 'string', 'max:300', 'required_if:action,reject'],
        ], [
            'badges.required_if' => __('اختر شارة واحدة على الأقل للاعتماد.'),
            'note.required_if' => __('اكتب سبب عدم الاعتماد ليصل إلى التاجر.'),
            'freelance_number.regex' => __('رقم وثيقة العمل الحر مثل FL-891075461.'),
            'cr_number.digits' => __('الرقم الموحد عشرة أرقام.'),
        ]);
        // نوع الكيان يحدد رقمه وشارته (BUG-3556): المنشأة بالرقم الموحد، والعمل الحر بوثيقته، ولا يُحفظ رقم النوع الآخر
        $other = $data['legal_type'] === 'company' ? ['freelance_number', 'freelance'] : ['cr_number', 'cr'];
        $data[$other[0]] = null;
        $data['badges'] = array_values(array_diff($data['badges'] ?? [], [$other[1]]));
        $verification->decide($store, $data['action'], $data, (int) auth('platform')->id());

        return back()->with('status', $store->legal_status === 'approved' ? __('اعتُمدت شارات التوثيق، وأُبلغ المالك.') : __('لم يُعتمد التوثيق، وأُبلغ المالك بالسبب.'));
    }

    /** هوية الفروع (TAS-2971): ميزة تمنحها المنصة للمنشأة أو تسحبها، ويُسجَّل من فعل ذلك ومتى. السحب يعيد كل الفروع إلى هوية المنشأة دون حذف ما حُفظ */
    public function branchBrands(Request $request, Establishment $store): RedirectResponse
    {
        $on = $request->validate(['on' => ['required', 'boolean']])['on'];
        BranchBrand::grant($store, (bool) $on, (string) auth('platform')->user()?->name);

        return back()->with('status', $on ? __('فُعّلت هوية الفروع لهذه المنشأة.') : __('أُلغيت هوية الفروع، وعادت كل الفروع إلى هوية المنشأة.'));
    }

    /** فئات النشاط المسموحة (TAS-2972): قفل المنشأة على فئات حسب سجلها التجاري أو فتحها، ويُسجَّل من غيّر ومتى */
    public function activityAccess(Request $request, Establishment $store): RedirectResponse
    {
        $data = $request->validate([
            'locked' => ['required', 'boolean'],
            'sectors' => ['array'],
            'sectors.*' => [Rule::in(array_keys(ActivityCatalog::SECTORS))],
            'note' => ['nullable', 'string', 'max:200'],
        ]);
        ActivityAccess::set($store, (bool) $data['locked'], $data['sectors'] ?? [], (string) auth('platform')->user()?->name, $data['note'] ?? null);

        return redirect()->to(route('admin.stores.show', $store).'#activity-access')->with('status', $data['locked']
            ? __('قُفلت المنشأة على الفئات المختارة، ولا يختار التاجر غيرها إلا بإذن.') : __('فُتحت كل فئات النشاط لهذه المنشأة.'));
    }

    /**
     * ضوابط نقطة البيع والتأجير (TAS-3020): لكل إعداد «حسب التاجر» (فارغ) أو قيمة تثبّتها المنصة.
     * السبب إجباري ويراه التاجر بجانب الإعداد المقفل، وكل تغيير يُسجَّل بقيمته قبل وبعد.
     */
    public function posControls(Request $request, Establishment $store): RedirectResponse
    {
        $rules = ['reason' => ['required', 'string', 'min:3', 'max:300']];
        // ما لا يخص قنوات المنشأة لا يُثبَّت (BUG-4209)، والمثبّت من قبل يبقى قابلًا للفتح
        $controls = PosControls::applicable($store);
        foreach ($controls as $key => $c) {
            $rules["c.$key"] = ['nullable', ...match ($c['type']) {
                'bool' => [Rule::in(['0', '1'])],
                'choice' => [Rule::in(array_keys($c['options']))],
                'number' => ['numeric', 'min:'.$c['min'], 'max:'.$c['max']],
                'int' => ['integer', 'min:'.$c['min'], 'max:'.$c['max']],
            }];
        }
        $data = $request->validate($rules, ['reason.required' => __('اكتب سبب التغيير، فهو يظهر للتاجر بجانب الإعداد.')],
            collect($controls)->mapWithKeys(fn ($c, $k) => ["c.$k" => __($c['label'])])->all() + ['reason' => __('السبب')]);
        // ما لم يُرسل لا يتغير، والفارغ يعيد الإعداد للتاجر
        $wanted = collect((array) ($data['c'] ?? []))->only(array_keys($controls))->map(fn ($v) => $v === null || $v === '' ? null : $v)->all();
        $n = PosControls::set($store, $wanted, trim($data['reason']), auth('platform')->user());

        return redirect()->to(route('admin.stores.show', $store).'#pos-controls')
            ->with('status', $n ? __('حُفظت الضوابط. عدد التغييرات: :n.', ['n' => $n]) : __('لم يتغير شيء في الضوابط.'));
    }

    /** تحويل المنشأة التجريبية إلى حقيقية (TAS-3043): الدفع بالإنتاج، والاشتراك بانتظار الدفع بمهلته المعتادة */
    public function demoToReal(Establishment $store): RedirectResponse
    {
        abort_unless(DemoStores::is($store), 404);
        DemoStores::toReal($store, auth('platform')->user());

        return redirect()->route('admin.stores.show', $store)->with('status', __('صارت «:name» منشأة حقيقية: الدفع فيها بالإنتاج ويعمل حين تكتمل بياناتها، واشتراكها بانتظار الدفع.', ['name' => $store->name]));
    }

    /** حذف المنشأة التجريبية نهائيًا بكل بياناتها ومستخدميها. المنشأة الحقيقية لا تُحذف من هنا */
    public function destroy(Request $request, Establishment $store): RedirectResponse
    {
        abort_unless(DemoStores::is($store), 404);
        $request->validate(['confirm' => ['required', Rule::in([$store->name])]], ['confirm.in' => __('اكتب اسم المنشأة كما هو لتأكيد الحذف.'), 'confirm.required' => __('اكتب اسم المنشأة كما هو لتأكيد الحذف.')]);
        $name = $store->name;
        DemoStores::destroy($store);

        return redirect()->route('admin.stores.index')->with('status', __('حُذفت المنشأة التجريبية «:name» بكل بياناتها.', ['name' => $name]));
    }

    /** نوع الحساب وبيئات مزودي الدفع (TAS-3093): الحقيقي على الإنتاج دائمًا، والتجريبي بما تتيحه المنصة */
    public function paymentEnv(Request $request, Establishment $store): RedirectResponse
    {
        abort_if(DemoStores::is($store), 404); // المنشأة التجريبية بوضع التجربة دائمًا حتى تُحوَّل
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(PaymentEnv::KINDS))],
            'envs' => ['array', 'required_if:kind,test'], 'envs.*' => [Rule::in(array_keys(PaymentEnv::ENVS))],
        ], ['envs.required_if' => __('اختر بيئة واحدة على الأقل للحساب التجريبي.')]);
        PaymentEnv::set($store, $data['kind'], (array) ($data['envs'] ?? []), auth('platform')->user());

        return redirect()->to(route('admin.stores.show', $store).'#payment-env')->with('status', $data['kind'] === 'test'
            ? __('صار «:name» حسابًا تجريبيًا، وبيئاته: :envs.', ['name' => $store->name, 'envs' => collect(PaymentEnv::envs($store->fresh()))->map(fn ($e) => __(PaymentEnv::ENVS[$e]))->join(__('، '))])
            : __('صار «:name» حسابًا حقيقيًا، ومزودو الدفع فيه على الإنتاج دائمًا.', ['name' => $store->name]));
    }

    /** قبول طلب فتح فئة (يضيفها إلى المسموح) أو طلب نشاط (يُطبَّق، TAS-3141)، أو رفضه بسبب يصل إلى التاجر */
    public function sectorRequest(Request $request, SectorRequest $sectorRequest): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', Rule::in(['approve', 'reject'])], 'note' => ['nullable', 'string', 'max:300']]);
        ActivityAccess::decide($sectorRequest, $data['action'] === 'approve', (string) auth('platform')->user()?->name, $data['note'] ?? null);

        return redirect()->to(route('admin.stores.show', $sectorRequest->establishment_id).'#activity-access')->with('status', $data['action'] === 'approve'
            ? ($sectorRequest->type === 'sector' ? __('قُبل الطلب وفُتحت فئة «:name»، وأُبلغ التاجر.', ['name' => $sectorRequest->sectorLabel()]) : __('قُبل الطلب وطُبّق (:what)، وأُبلغ التاجر.', ['what' => $sectorRequest->summary()]))
            : __('رُفض الطلب، وأُبلغ التاجر بالسبب.'));
    }

    /** ملف الوثيقة الأساسية في طلب التوثيق (TAS-2958)، من التخزين الخاص */
    public function legalDocument(Establishment $store): StreamedResponse
    {
        abort_unless($store->legal_doc_path && Storage::disk('local')->exists($store->legal_doc_path), 404);

        return Storage::disk('local')->response($store->legal_doc_path, $store->legal_doc_name ?: 'document', [], 'inline');
    }

    /** صورة هوية صاحب العمل الحر (TAS-3052) */
    public function legalIdImage(Establishment $store): StreamedResponse
    {
        abort_unless($store->legal_id_image_path && Storage::disk('local')->exists($store->legal_id_image_path), 404);

        return Storage::disk('local')->response($store->legal_id_image_path, $store->legal_id_image_name ?: 'id', [], 'inline');
    }

    public function resume(Establishment $store): RedirectResponse
    {
        $sub = $store->subscription;
        abort_unless($sub && $sub->status === 'suspended', 404);
        // يعود إلى حالته قبل الإيقاف: فعال إن دفع، وإلا بانتظار الدفع (أو المهلة التي منحها المشرف)
        $paid = $sub->ends_at || $store->subscriptionPayments()->exists();
        $sub->update(['status' => $paid ? 'active' : ($sub->pay_by ? 'pending' : 'trial'), 'suspend_reason' => null]);

        return back()->with('status', __('تم تشغيل المتجر.'));
    }
}
