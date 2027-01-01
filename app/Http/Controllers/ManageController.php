<?php

namespace App\Http\Controllers;

use App\Courier\Network;
use App\Models\Activity;
use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Department;
use App\Models\Establishment;
use App\Models\FinancialAccount;
use App\Models\Location;
use App\Models\PaymentTerminal;
use App\Models\WorkOrder;
use App\Payments\LfeenPayments\Merchants;
use App\Payments\Terminals\NearPay;
use App\Payments\Terminals\TerminalManager;
use App\Platform\ActivityAccess;
use App\Platform\PlanLimits;
use App\Platform\PosControls;
use App\Services\BelowCost;
use App\Services\BranchChannels;
use App\Services\LegalVerification;
use App\Services\MenuOrdering;
use App\Services\PaymentMethods;
use App\Support\ActivityCatalog;
use App\Support\Addons;
use App\Support\InvoiceTerms;
use App\Support\Letterhead;
use App\Support\MapLink;
use App\Support\ScaleBarcode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * إضافة/تعديل عناصر الهيكل من نافذة واحدة:
 * activity · branch · location · department · register · terminal · account
 */
class ManageController extends Controller
{
    private const MODELS = [
        'activity' => Activity::class,
        'branch' => Branch::class,
        'location' => Location::class,
        'department' => Department::class,
        'register' => CashRegister::class,
        'terminal' => PaymentTerminal::class,
        'account' => FinancialAccount::class,
    ];

    private const LABELS = [
        'activity' => 'النشاط', 'branch' => 'الفرع', 'location' => 'الموقع', 'department' => 'القسم',
        'register' => 'الصندوق', 'terminal' => 'جهاز الشبكة', 'account' => 'الحساب',
    ];

    public function store(Request $request, string $type): RedirectResponse
    {
        $this->guard($request, $type);
        $data = $this->validated($request, $type);
        $type === 'activity' && $data = $this->activityData($data);
        $type === 'activity' && ActivityAccess::assertNotFrozen($request->user()->establishment); // إضافة نشاط بطلب (TAS-3141)
        $type === 'activity' && ActivityAccess::assertKind($request->user()->establishment, $data['kind']); // الفئات المسموحة (TAS-2972)
        $type === 'branch' && array_key_exists('map_url', $data) && $data['map_url'] = MapLink::normalize($data['map_url']) ?: null;
        if ($type === 'location' && isset($data['type'])) {
            $data['service_kind'] = $data['type'] === 'service_center' ? ($data['service_kind'] ?? 'general') : null;
        }
        if (in_array($type, ['branch', 'register'], true)) {
            app(PlanLimits::class)->assertCanAdd($request->user()->establishment_id, $type === 'branch' ? 'branches' : 'registers');
        }
        $team = $this->pullTeam($type, $data);
        $model = new (self::MODELS[$type]);
        $primary = $this->pullPrimary($type, $data);
        $type === 'branch' && isset($data['point']) && MenuOrdering::savePoint($model, (array) Arr::pull($data, 'point'));
        $model->fill($data + $this->ownerColumns($request, $type))->save();
        $type === 'branch' && $model->ensureStockLocation();
        $team && $model->syncTeam(...$team);
        $primary && $model->makePrimary();

        return back()->with('status', __('تمت إضافة :type «:name».', ['type' => __(self::LABELS[$type]), 'name' => $model->name ?? '']));
    }

    public function update(Request $request, string $type, int $id): RedirectResponse
    {
        $this->guard($request, $type);
        $model = $this->find($request, $type, $id);
        $data = $this->validated($request, $type, $model);
        $type === 'activity' && $data = $this->activityData($data, $model);
        $type === 'activity' && $data['kind'] !== $model->kind && ActivityAccess::assertNotFrozen($request->user()->establishment); // تغيير النوع بطلب، والاسم مباشر
        $type === 'activity' && ActivityAccess::assertKind($request->user()->establishment, $data['kind'], $model->kind);
        $type === 'branch' && array_key_exists('map_url', $data) && $data['map_url'] = MapLink::normalize($data['map_url']) ?: null;
        if ($type === 'location' && isset($data['type'])) {
            $data['service_kind'] = $data['type'] === 'service_center' ? ($data['service_kind'] ?? 'general') : null;
        }
        if ($type === 'terminal') {
            // الحقول الفارغة لا تمسح المحفوظ (مفتاح API لا يُعرض في النموذج)، وwss يُضبط صراحة من الخانة
            $connection = array_merge($model->connection ?? [], $data['connection'] ?? []);
            if ($request->has('connection.secure')) {
                $connection['secure'] = $request->boolean('connection.secure');
            }
            $data['connection'] = array_filter($connection) ?: null;
        }
        $team = $this->pullTeam($type, $data);
        $primary = $this->pullPrimary($type, $data);
        $type === 'branch' && isset($data['point']) && MenuOrdering::savePoint($model, (array) Arr::pull($data, 'point'));
        $model->fill($data)->save();
        $type === 'branch' && $model->wasChanged('site_type') && $model->ensureStockLocation(); // سحابي صار فعليًا
        $team && $model->syncTeam(...$team);
        $primary && $model->makePrimary();

        return back()->with('status', __('تم تحديث :type «:name».', ['type' => __(self::LABELS[$type]), 'name' => $model->name ?? '']));
    }

    /**
     * الأنشطة ثابتة (تجزئة، مطاعم) وتُفعَّل أو تُوقف بدل الإضافة والحذف: التفعيل يعيد النشاط الموجود أو ينشئه
     * (والمطعم يفعّل إضافته)، والإيقاف لا يكون لنشاط عليه فروع ولا لآخر نشاط فعّال.
     */
    public function activityMode(Request $request, string $mode): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        abort_unless(isset(Activity::MODES[$mode]), 404);
        $est = $request->user()->establishment;
        $on = $request->boolean('on');
        $name = __(Activity::MODES[$mode]);
        if (ActivityAccess::frozen($est)) {
            return back()->with('error', ActivityAccess::frozenMessage());
        }
        if ($on) {
            if (! ActivityAccess::allowsMode($est, $mode) && ! $est->activities()->where(['mode' => $mode, 'is_active' => true])->exists()) {
                return back()->with('error', __('فئة «:name» غير مسموحة لمنشأتك حسب سجلها التجاري. اطلب فتحها من المنصة.', ['name' => $name]));
            }
            $this->enableMode($est, $mode);

            return redirect()->route('structure')->with('status', __('فُعّلت فئة «:name». اختر نشاطها الفعلي من «تعديل»، ثم أضف إليها فروعها أو انقلها إليها من صفحة الفروع.', ['name' => $name]));
        }
        if ($error = $this->disableBlocker($est, $mode)) {
            return back()->with('error', $error);
        }
        if (! Activity::query()->where(['establishment_id' => $est->id, 'is_active' => true])->where('mode', '!=', $mode)->exists()) {
            return back()->with('error', __('يلزم نشاط واحد فعّال على الأقل.'));
        }
        Activity::query()->where(['establishment_id' => $est->id, 'mode' => $mode])->update(['is_active' => false]);

        return redirect()->route('structure')->with('status', __('أُوقف نشاط «:name». بياناته محفوظة ويعود بالتفعيل.', ['name' => $name]));
    }

    public function establishment(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
            'brand_name' => ['nullable', 'string', 'max:120'],
            'brand_name_en' => ['nullable', 'string', 'max:120'],
            'vat_number' => ['nullable', 'digits:15'],
            // السجل التجاري جزء من طلب التوثيق (TAS-2958): بعد إرسال الطلب يتغيّر من «طلب التوثيق» فقط
            'cr_number' => ['nullable', 'string', 'max:20', function ($attr, $value, $fail) use ($request) {
                $est = $request->user()->establishment;
                $est->legal_status !== 'none' && $est->legal_type !== 'freelance' && (string) $value !== (string) $est->cr_number
                    && $fail(__('السجل التجاري موثّق أو قيد المراجعة، فغيّره من «طلب التوثيق» ليُراجع مع ملفه.'));
            }],
            'address.city' => ['nullable', 'string', 'max:100'],
            'address.district' => ['nullable', 'string', 'max:100'],
            'address.street' => ['nullable', 'string', 'max:150'],
            // العنوان الوطني اللي تطلبه الهيئة في الفاتورة الإلكترونية
            'address.building_number' => ['nullable', 'digits:4'],
            'address.additional_number' => ['nullable', 'digits:4'],
            'address.postal_code' => ['nullable', 'digits:5'],
            'address.short_address' => ['nullable', 'regex:/^[A-Za-z]{4}\d{4}$/'],
            'address.business_category_en' => ['nullable', 'string', 'max:60', 'regex:/^[\x20-\x7E]+$/'],
            'address.note' => ['nullable', 'string', 'max:200'],
            'logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg', 'max:1024'],
            'remove_logo' => ['boolean'],
            // النشاط الرئيسي (TAS-2735): من أنشطة المنشأة الفعّالة
            'primary_activity_id' => ['nullable', 'required_with:modes_sent', Rule::exists('activities', 'id')->where('establishment_id', $request->user()->establishment_id)->where('is_active', true)],
            // الفئات المفعّلة (تُرسل مع modes_sent من نافذة التعديل)
            'modes' => ['array', 'required_with:modes_sent'],
            'modes.*' => [Rule::in(array_keys(Activity::MODES))],
        ], [
            'modes.required_with' => __('فعّل فئة واحدة على الأقل.'),
            'address.short_address.regex' => __('العنوان المختصر 4 حروف إنجليزية ثم 4 أرقام، مثل RRRD2929.'),
            'address.business_category_en.regex' => __('اكتب النشاط بالإنجليزية، مثل Retail.'),
        ]);
        $est = $request->user()->establishment;
        // العمل الحر بلا ضريبة ولا سجل تجاري (BUG-4209): الحقلان لا يظهران له، وما يُرسل منهما لا يُحفظ
        if ($est->legal_type === 'freelance') {
            unset($data['vat_number'], $data['cr_number']);
        }
        $legalBefore = $est->only(LegalVerification::FIELDS);
        $address = array_merge((array) $est->address, $data['address'] ?? []);
        if (! empty($address['short_address'])) {
            $address['short_address'] = strtoupper($address['short_address']);
        }
        $primary = isset($data['primary_activity_id']) ? (int) $data['primary_activity_id'] : null;
        $modes = $request->has('modes_sent') ? $data['modes'] : null;
        unset($data['logo'], $data['remove_logo'], $data['primary_activity_id'], $data['modes']);
        // تفعيل الفئات وإيقافها بطلب بعد إنشاء المنشأة (TAS-3141)
        if ($modes !== null && ActivityAccess::frozen($est)) {
            $current = $est->activities()->where('is_active', true)->pluck('mode')->unique()->all();
            if (array_diff($modes, $current) || array_diff($current, $modes)) {
                return back()->withErrors(['modes' => ActivityAccess::frozenMessage()])->withInput();
            }
        }
        // إيقاف الفئات يُفحص قبل أي حفظ، حتى لا تُحفظ البيانات نصفها
        $off = $modes === null ? [] : array_values(array_filter(array_keys(Activity::MODES), fn ($m) => ! in_array($m, $modes, true)
            && Activity::query()->where(['establishment_id' => $est->id, 'mode' => $m, 'is_active' => true])->exists()));
        foreach ($off as $m) {
            if ($error = $this->disableBlocker($est, $m, $primary)) {
                return back()->withErrors(['modes' => $error])->withInput();
            }
        }
        // تفعيل فئة مقفلة لا تملك المنشأة فيها نشاطًا سابقًا (TAS-2972)
        foreach ($modes ?? [] as $m) {
            if (! ActivityAccess::allowsMode($est, $m) && ! $est->activities()->where(['mode' => $m, 'is_active' => true])->exists()) {
                return back()->withErrors(['modes' => __('فئة «:name» غير مسموحة لمنشأتك حسب سجلها التجاري. اطلب فتحها من المنصة.', ['name' => __(Activity::MODES[$m])])])->withInput();
            }
        }
        DB::transaction(function () use ($est, $address, $request, $data, $primary, $modes, $off) {
            $est->update(['address' => $address, 'settings' => $this->withLogo($request, $est)] + $data);
            foreach ($modes ?? [] as $m) {
                $this->enableMode($est, $m);
            }
            $primary && Activity::query()->findOrFail($primary)->makePrimary();
            $off && Activity::query()->where('establishment_id', $est->id)->whereIn('mode', $off)->update(['is_active' => false]);
        });
        app(LegalVerification::class)->submitted($est->refresh(), $legalBefore);
        // العلامة أو الاسم تغيّر: يُرسل إلى بوابة لفين ما تغيّر فقط (لا شيء إن لم تكن المنشأة مسجلة)
        $est->wasChanged(['name', 'name_en', 'brand_name', 'brand_name_en']) && defer(fn () => app(Merchants::class)->syncQuietly($est));

        return back()->with('status', __('تم حفظ بيانات المنشأة.'));
    }

    /** شعار المنشأة (settings.invoice.logo): ملف جديد يستبدل القديم، وremove_logo يحذفه */
    private function withLogo(Request $request, Establishment $est): array
    {
        $settings = $est->settings ?? [];
        $logo = $settings['invoice']['logo'] ?? null;
        if ($logo && ($request->boolean('remove_logo') || $request->hasFile('logo'))) {
            Storage::disk('local')->delete($logo);
            $logo = null;
        }
        if ($request->hasFile('logo')) {
            $file = $request->file('logo');
            $logo = $file->storeAs('logos', 'est-'.$est->id.'-'.time().'.'.($file->extension() === 'png' ? 'png' : 'jpg'), 'local');
        }
        $settings['invoice'] = array_merge($settings['invoice'] ?? [], ['logo' => $logo]);

        return $settings;
    }

    /** إعدادات البيع والميزان (منفصلة عن بيانات المنشأة) */
    public function salesSettings(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $data = $request->validate([
            'allow_negative_stock' => ['boolean'],
            'below_cost' => ['sometimes', Rule::in(array_keys(BelowCost::MODES))],
            'block_below_cost' => ['boolean'], // القديم: true = block
            'cross_branch_payments' => ['boolean'],
            'scale.enabled' => ['boolean'],
            'scale.prefix' => ['nullable', 'required_if:scale.enabled,1', 'digits_between:1,2'],
            'scale.plu_digits' => ['nullable', 'integer', 'between:4,6'],
            'scale.mode' => ['nullable', Rule::in(array_keys(ScaleBarcode::MODES))],
        ], [
            'scale.prefix.required_if' => __('حدد بادئة باركود الميزان (غالبًا 2 أو 20).'),
        ]);
        $est = $request->user()->establishment;
        $settings = $est->settings ?? [];
        // نافذة البيع ونافذة الميزان منفصلتان: يُحدَّث ما أُرسل فقط
        foreach (['allow_negative_stock', 'cross_branch_payments'] as $k) {
            if ($request->has($k)) {
                $settings[$k] = (bool) $data[$k];
            }
        }
        if (isset($data['below_cost']) || $request->has('block_below_cost')) {
            $settings = array_merge($settings, BelowCost::settings($data['below_cost'] ?? (! empty($data['block_below_cost']) ? 'block' : 'allow')));
        }
        if (isset($data['scale'])) {
            $settings['scale'] = ['enabled' => (bool) ($data['scale']['enabled'] ?? false), 'prefix' => $data['scale']['prefix'] ?? '2',
                'plu_digits' => (int) ($data['scale']['plu_digits'] ?? 5), 'mode' => $data['scale']['mode'] ?? 'weight'];
        }
        $est->update(['settings' => $settings]);

        return redirect(route('sales-policies.index').(isset($data['scale']) ? '#scale' : '#rules'))->with('status', isset($data['scale']) ? __('تم حفظ إعدادات الميزان.') : __('تم حفظ إعدادات البيع.'));
    }

    /** الرسالة الختامية وشروط الفاتورة (بنود متعددة) ومكان طباعتها */
    public function invoiceSettings(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $data = $request->validate([
            'closing' => ['nullable', 'string', 'max:300'],
            'footer' => ['nullable', 'string', 'max:500'],
            'position' => ['required', Rule::in(array_keys(InvoiceTerms::POSITIONS))],
            'thermal' => ['boolean'],
            'accounting_copy' => ['boolean'],
            'share_text' => ['nullable', 'string', 'max:500'],
            'terms' => ['nullable', 'array', 'max:20'],
            'terms.*.title' => ['nullable', 'string', 'max:80'],
            'terms.*.text' => ['nullable', 'string', 'max:600'],
        ]);
        $terms = collect($data['terms'] ?? [])
            ->map(fn ($t) => ['title' => trim((string) ($t['title'] ?? '')) ?: null, 'text' => trim((string) ($t['text'] ?? ''))])
            ->filter(fn ($t) => $t['text'] !== '')->values()->all();
        $est = $request->user()->establishment;
        // المحتوى فقط: الشعار (نافذة المنشأة) وشكل كل نوع وقوالبه (الطباعة والقوالب) تبقى كما هي
        $est->update(['settings' => array_merge($est->settings ?? [], ['invoice' => array_merge($est->settings['invoice'] ?? [], [
            'closing' => trim((string) ($data['closing'] ?? '')) ?: null,
            'footer' => trim((string) ($data['footer'] ?? '')) ?: null,
            'terms' => $terms, 'position' => $data['position'],
            // ظهور الشروط في الحراري صار خيارًا في كل قالب؛ القيمة القديمة تبقى للقالب القياسي
            'thermal' => array_key_exists('thermal', $data) ? (bool) $data['thermal'] : (bool) ($est->settings['invoice']['thermal'] ?? true),
            'accounting_copy' => (bool) ($data['accounting_copy'] ?? false),
            // نص مشاركة الفاتورة بواتساب (TAS-3280): فارغ = النص الافتراضي، ومن لا يرسله يبقى كما هو
            'share_text' => $request->has('share_text') ? (trim((string) ($data['share_text'] ?? '')) ?: null) : ($est->settings['invoice']['share_text'] ?? null),
        ])])]);

        return redirect(route('print-templates.index').'#tab-content')->with('status', __('تم حفظ إعدادات الفاتورة المطبوعة.'));
    }

    /** تفعيل فئة: يعيد أول نشاط فيها أو ينشئه بالنوع الافتراضي، والمطعم يفعّل إضافته */
    private function enableMode(Establishment $est, string $mode): void
    {
        // النوع الافتراضي من أول فئة مسموحة في طريقة البيع (TAS-2972)
        $kind = collect(Activity::kinds($mode))->keys()->first(fn ($k) => ActivityAccess::allowsKind($est, $k)) ?? Activity::defaultKind($mode);
        $activity = Activity::query()->where(['establishment_id' => $est->id, 'mode' => $mode])->orderBy('id')->first()
            ?? new Activity(['establishment_id' => $est->id, 'mode' => $mode, 'kind' => $kind, 'name' => Activity::kindLabel($kind)]);
        $activity->fill(['is_active' => true])->save();
        if ($mode === 'restaurant' && $est->addons !== null && ! in_array('restaurant', $est->addons, true)) {
            $est->update(['addons' => [...$est->addons, 'restaurant']]);
        }
        // شركة الشحن (TAS-3370): إضافتها، وتجهيز الشبكة والأنواع والأسعار إن لم تكن
        if ($mode === 'courier') {
            $est->addons !== null && ! in_array('courier', $est->addons, true) && $est->update(['addons' => [...$est->addons, 'courier']]);
            Network::starter($est->fresh(), $activity->branches()->orderBy('id')->first());
        }
    }

    /** ما يمنع إيقاف فئة: فيها النشاط الرئيسي (الحالي أو المختار $primaryId)، أو عليها فروع */
    private function disableBlocker(Establishment $est, string $mode, ?int $primaryId = null): ?string
    {
        $list = Activity::query()->where(['establishment_id' => $est->id, 'mode' => $mode])->withCount('branches')->get();
        $name = __(Activity::MODES[$mode]);
        if ($primaryId ? $list->contains('id', $primaryId) : $list->contains('is_primary', true)) {
            return __('فئة «:name» فيها النشاط الرئيسي للمنشأة. اختر نشاطًا رئيسيًا من فئة أخرى أولًا.', ['name' => $name]);
        }
        if ($list->sum('branches_count') > 0) {
            return __('لا يمكن إيقاف «:name» وعليه فروع. انقل فروعه إلى نشاط آخر من «تعديل الفرع» أولًا.', ['name' => $name]);
        }

        return null;
    }

    /** «النشاط الرئيسي» في نافذة النشاط: يُطبَّق بعد الحفظ (makePrimary)، والرئيسي لا يُلغى بإلغاء الخانة بل باختيار غيره */
    private function pullPrimary(string $type, array &$data): bool
    {
        $primary = $type === 'activity' && ! empty($data['is_primary']);
        unset($data['is_primary']);

        return $primary;
    }

    /** النشاط: الفئة ثابتة بعد الإنشاء، والاسم الفارغ يأخذ تسمية النوع، والإضافة تكون لفئة فعّالة */
    private function activityData(array $data, ?Model $model = null): array
    {
        if ($model) {
            $data['mode'] = $model->mode;
        } else {
            $data['is_active'] = true;
        }
        $data['name'] = filled($data['name'] ?? null) ? trim($data['name']) : Activity::kindLabel($data['kind']);

        return $data;
    }

    private function guard(Request $request, string $type): void
    {
        abort_unless(isset(self::MODELS[$type]), 404);
        abort_unless($request->user()->can('settings'), 403);
        // الفروع والأنشطة والحسابات على مستوى المنشأة للمالك فقط
        if (in_array($type, ['activity', 'branch', 'account'], true)) {
            abort_unless($request->user()->isOwner(), 403);
        }
    }

    /** فريق القسم يُحفظ في department_members لا في أعمدة الجدول: [مدير، أعضاء] أو null لغير القسم */
    private function pullTeam(string $type, array &$data): ?array
    {
        if ($type !== 'department') {
            return null;
        }
        $team = [isset($data['manager_employee_id']) ? (int) $data['manager_employee_id'] : null, array_map('intval', $data['members'] ?? [])];
        unset($data['manager_employee_id'], $data['members']);

        return $team;
    }

    private function find(Request $request, string $type, int $id): Model
    {
        $estId = $request->user()->establishment_id;
        $branchIds = $request->user()->branchIds();
        $query = (self::MODELS[$type])::query();

        return match ($type) {
            'activity', 'branch', 'account' => $query->where('establishment_id', $estId)->findOrFail($id),
            default => $query->whereIn('branch_id', $branchIds)->findOrFail($id),
        };
    }

    private function ownerColumns(Request $request, string $type): array
    {
        return in_array($type, ['activity', 'branch', 'account'], true)
            ? ['establishment_id' => $request->user()->establishment_id]
            : [];
    }

    /**
     * نوع الفرع أو الموقع يناسب النشاط (طلب حسن 02/12: لا مركز صيانة لبقالة)، أو هو نوعه المحفوظ من قبل.
     * النشاط: نشاط الفرع المختار، وإلا أنشطة المنشأة
     */
    /** الفرع يُربط بنشاط من فئة مسموحة، إلا نشاطه الحالي (TAS-2972) */
    private function allowedActivity(Request $request, ?Model $model): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($request, $model) {
            if ($value === null || (int) $value === (int) $model?->activity_id) {
                return;
            }
            $kind = Activity::query()->where('establishment_id', $request->user()->establishment_id)->whereKey($value)->value('kind');
            if ($kind && ! ActivityAccess::allowsKind($request->user()->establishment, $kind)) {
                $fail(ActivityAccess::lockedMessage(ActivityCatalog::sectorOf($kind)));
            }
        };
    }

    private function fitsActivity(Request $request, int $estId, ?Model $model, ?int $activityId, ?int $branchId = null): \Closure
    {
        return function ($attr, $value, $fail) use ($request, $estId, $model, $activityId, $branchId) {
            if ($model && in_array($value, [$model->site_type ?? null, $model->type ?? null], true)) {
                return;
            }
            if ($value === 'service_center' && Addons::chosen($request->user()->establishment, 'workshop')) {
                return; // فعّل التاجر الورشة وأوامر الشغل
            }
            if ($branchId) { // موقع داخل الفرع: المعرض (صالة البيع) والمستودع لكل نشاط، ومركز الصيانة حسب النشاط
                if ($value !== 'service_center') {
                    return;
                }
                $kinds = Branch::where('establishment_id', $estId)->find($branchId)?->activityKinds() ?? [];
            } else {
                $kind = $activityId ? Activity::where('establishment_id', $estId)->whereKey($activityId)->value('kind') : null;
                $kinds = $kind ? [$kind] : Activity::where('establishment_id', $estId)->where('is_active', true)->pluck('kind')->filter()->all();
            }
            if (! ActivityCatalog::allowsSite((string) $value, $kinds)) {
                $fail(__('هذا النوع لا يناسب نشاط الفرع.'));
            }
        };
    }

    private function validated(Request $request, string $type, ?Model $model = null): array
    {
        $estId = $request->user()->establishment_id;
        $branchIds = $request->user()->branchIds()->all();
        $branchId = (int) $request->input('branch_id', $model?->branch_id);
        $branch = Rule::in($branchIds);
        $locationInBranch = Rule::exists('locations', 'id')->where('branch_id', $branchId);
        $uniqueInBranch = fn (string $table, string $col) => Rule::unique($table, $col)->where('branch_id', $branchId)->ignore($model?->id);
        $account = Rule::exists('financial_accounts', 'id')->where('establishment_id', $estId);
        $active = ['is_active' => ['boolean']];

        $rules = match ($type) {
            // الفئة لا تتغير بعد الإنشاء (تحدد السلوك)، والنوع من أنواع فئته
            'activity' => [
                'name' => ['nullable', 'string', 'max:100'],
                'mode' => ['required', Rule::in(array_keys(Activity::MODES))],
                'kind' => ['required', Rule::in(array_keys(Activity::kinds((string) ($model?->mode ?? $request->input('mode')))))],
                'is_primary' => ['boolean'],
            ],
            'branch' => [
                'activity_id' => ['nullable', Rule::exists('activities', 'id')->where('establishment_id', $estId), $this->allowedActivity($request, $model)],
                'code' => ['required', 'alpha_dash', 'max:20', Rule::unique('branches', 'code')->where('establishment_id', $estId)->ignore($model?->id)],
                'name' => ['required', 'string', 'max:255'],
                'phone' => ['nullable', 'string', 'max:20'],
                'whatsapp' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9\s-]{8,20}$/'], // زر واتساب في صفحة الفروع (TAS-2917)
                // بيانات الفرع في ترويسة المستندات (TAS-3230)
                'contact_info' => ['sometimes', 'nullable', 'array'],
                'contact_info.name_en' => ['nullable', 'string', 'max:120'],
                'contact_info.address_en' => ['nullable', 'string', 'max:200'], // عنوان الفرع في الواجهة الإنجليزية (TAS-3618)
                'contact_info.landline' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9\s-]{6,20}$/'],
                'contact_info.email' => ['nullable', 'email', 'max:120'],
                'contact_info.website' => ['nullable', 'string', 'max:120', 'regex:/^(https?:\/\/)?[^\s\/]+\.[^\s]+$/i'],
                'contact_info.cr_number' => ['nullable', 'digits_between:7,10'],
                // قنوات البيع (TAS-3866): محل فعلي، ومتجر إلكتروني، ومنيو إلكتروني
                'channels' => ['sometimes', 'array'],
                'channels.*' => [Rule::in(array_keys(BranchChannels::CHANNELS))],
                'site_type' => ['sometimes', 'required', Rule::in(array_keys(Branch::SITE_TYPES)), $this->fitsActivity($request, $estId, $model, (int) $request->input('activity_id', $model?->activity_id))], // محل أو سحابي (TAS-2866)
                // العنوان الوطني للفرع (اختياري): يظهر في فواتيره ويُرسل للهيئة بدل عنوان المنشأة
                'address.street' => ['nullable', 'string', 'max:150'],
                'address.district' => ['nullable', 'string', 'max:100'],
                'address.city' => ['nullable', 'string', 'max:100'],
                'address.building_number' => ['nullable', 'digits:4'],
                'address.additional_number' => ['nullable', 'digits:4'],
                'address.postal_code' => ['nullable', 'digits:5'],
                'address.short_address' => ['nullable', 'regex:/^[A-Za-z]{4}\d{4}$/'],
                'address.note' => ['nullable', 'string', 'max:200'],
                // موقع الفرع على الخريطة (TAS-2744): رابط Google Maps أو Apple Maps بـ https، أو «خط العرض، خط الطول»
                'map_url' => ['nullable', 'string', 'max:500', fn ($a, $v, $fail) => MapLink::normalize($v) === false
                    && $fail(__('الصق رابط الموقع من Google Maps أو Apple Maps (يبدأ بـ https)، أو اكتب الإحداثيات مثل 24.7136, 46.6753.'))],
                // ملكية المقر من نافذة الفرع نفسها (طلب حسن #117)، وعقد الإيجار والخدمات من تبويبات الفرع (TAS-2865)
                'ownership' => ['sometimes', 'nullable', Rule::in(array_keys(Branch::OWNERSHIP))],
                'owned_since' => ['sometimes', 'nullable', 'date'],
                'property_value' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:9999999999'],
                'deed_number' => ['sometimes', 'nullable', 'string', 'max:60'],
                // نوع فرع النادي وفئة صالته (TAS-3623): يتحقق منهما الاستقبال والبيع
                'club_gender' => ['sometimes', 'nullable', Rule::in(array_keys(Branch::CLUB_GENDERS))],
                'club_tier' => ['sometimes', 'nullable', Rule::in(array_keys(Branch::CLUB_TIERS))],
                // نقطة استلام الفرع السحابي (طلب حسن #15، TAS-3047): تُحفظ في إعدادات طلب المنيو نفسها
                'point' => ['sometimes', 'array'],
                ...MenuOrdering::pointRules('point'),
            ],
            'location' => [
                'branch_id' => ['required', $branch],
                'type' => ['required', Rule::in(array_keys(Location::TYPES)), $this->fitsActivity($request, $estId, $model, null, $branchId)],
                'service_kind' => ['nullable', 'required_if:type,service_center', Rule::in(array_keys(WorkOrder::KINDS))],
                'code' => ['required', 'alpha_dash', 'max:20', $uniqueInBranch('locations', 'code')],
                'name' => ['required', 'string', 'max:255'],
                'is_sellable' => ['boolean'],
            ],
            'department' => [
                'branch_id' => ['required', $branch],
                'location_id' => ['nullable', $locationInBranch],
                'type' => ['required', Rule::in(array_keys(Department::TYPES))],
                'description' => ['nullable', 'string', 'max:500'],
                'code' => ['required', 'alpha_dash', 'max:20', $uniqueInBranch('departments', 'code')],
                'name' => ['required', 'string', 'max:255'],
                // الفريق: موظفو المنشأة النشطون (من أي فرع)، والموظف يكون في أكثر من قسم
                'manager_employee_id' => ['nullable', 'integer', Rule::exists('employees', 'id')->where('establishment_id', $estId)],
                'members' => ['nullable', 'array', 'max:500'],
                'members.*' => ['integer', Rule::exists('employees', 'id')->where('establishment_id', $estId)],
            ],
            'register' => [
                'branch_id' => ['required', $branch],
                'department_id' => ['nullable', Rule::exists('departments', 'id')->where('branch_id', $branchId)],
                'location_id' => ['required', $locationInBranch],
                'cash_account_id' => ['required', (clone $account)->where('type', 'cash')->where('branch_id', $branchId)],
                'code' => ['required', 'alpha_dash', 'max:20', $uniqueInBranch('cash_registers', 'code')],
                'name' => ['required', 'string', 'max:255'],
                'printer_type' => ['required', Rule::in(['thermal58', 'thermal80', 'a4'])],
                'pos_mode' => ['sometimes', 'required', Rule::in(['keys', 'touch'])],
                'cat_layout' => ['sometimes', 'required', Rule::in(['side', 'top'])], // تصنيفات المطعم (TAS-3112)
                'auto_print' => ['sometimes', 'boolean'],
                'default_pay' => ['sometimes', 'nullable', Rule::in(array_keys(CashRegister::DEFAULT_PAYS))],
            ],
            'terminal' => [
                'branch_id' => ['required', $branch],
                'cash_register_id' => ['nullable', Rule::exists('cash_registers', 'id')->where('branch_id', $branchId)],
                'settlement_account_id' => ['required', $account],
                'name' => ['required', 'string', 'max:255'],
                'terminal_id' => ['required', 'alpha_num', 'max:30', $uniqueInBranch('payment_terminals', 'terminal_id')],
                'merchant_id' => ['nullable', 'alpha_num', 'max:30'],
                'receipt_print' => ['sometimes', 'required', Rule::in(['terminal', 'pos'])], // إيصال الشبكة (TAS-3113)
                'provider' => ['nullable', 'string', 'max:50'],
                'serial_number' => ['nullable', 'string', 'max:50'],
                'fee_percent' => ['nullable', 'numeric', 'min:0', 'max:10'],
                'integration' => ['required', Rule::in(['manual', 'integrated'])],
                'driver' => ['nullable', 'required_if:integration,integrated', Rule::in(array_keys(TerminalManager::available()))],
                'connection.host' => ['nullable', 'ip'],
                'connection.port' => ['nullable', 'integer', 'between:1,65535'],
                'connection.secure' => ['nullable', 'boolean'],
                'connection.api_key' => ['nullable', 'string', 'max:255'],
                // نير باي (TAS-4030): بيئة الحساب وطريقة الدخول، ومعرّف اللوحة ومفتاح توقيع JWT للدخول التلقائي
                'connection.np_env' => ['nullable', Rule::in(array_keys(NearPay::ENVIRONMENTS))],
                'connection.np_login' => ['nullable', Rule::in(array_keys(NearPay::LOGINS))],
                'connection.np_owner' => ['nullable', Rule::in(array_keys(NearPay::OWNERS))],
                'connection.np_uuid' => ['nullable', 'uuid'],
                'connection.np_key' => ['nullable', 'string', 'max:8000'],
            ],
            'account' => [
                // النقدية خاصة بفرع دائمًا، وغيرها الفرع اختياري ومعه «خاص بهذا الفرع / لكل الفروع»
                'branch_id' => ['nullable', 'required_if:type,cash', $branch],
                'all_branches' => ['sometimes', 'boolean'],
                'type' => ['required', Rule::in(array_keys(FinancialAccount::TYPES))],
                'name' => ['required', 'string', 'max:255'],
                // البنك يطلب اسم البنك والآيبان، والمحفظة مزودها ورقمها، والنقدية بلا بيانات بنكية
                'bank_name' => ['nullable', 'required_if:type,bank', 'string', 'max:100'],
                'iban' => ['nullable', 'required_if:type,bank', 'regex:/^SA\d{22}$/'],
                'account_number' => ['nullable', 'string', 'max:40'],
                // حقول الطريقة ومرفقاتها (طرق الدفع): req[inherit] = حسب النوع، وreq[fields|attachments][key] = optional|required
                'req' => ['nullable', 'array'],
            ],
        };
        if ($type === 'account' && $request->filled('iban')) {
            $request->merge(['iban' => strtoupper(preg_replace('/\s+/', '', (string) $request->input('iban')))]);
        }

        $rules += $active;
        $data = $request->validate($rules, [
            'iban.regex' => __('يجب أن يبدأ الآيبان بـ SA ويليه 22 رقمًا.'),
            'iban.required_if' => __('اكتب الآيبان للحساب البنكي.'),
            'bank_name.required_if' => __('اكتب اسم البنك.'),
            'driver.required_if' => __('اختر مزود الربط.'),
            'branch_id.required_if' => __('الحساب النقدي خاص بفرع: اختر الفرع.'),
            'address.short_address.regex' => __('العنوان المختصر 4 حروف إنجليزية ثم 4 أرقام، مثل RRRD2929.'),
            'contact_info.landline.regex' => __('اكتب الهاتف الثابت بالأرقام، مثل 0112345678.'),
            'contact_info.website.regex' => __('اكتب الموقع مثل example.com.'),
            'contact_info.cr_number.digits_between' => __('السجل التجاري أرقام فقط (من 7 إلى 10).'),
        ], [
            'contact_info.name_en' => __('اسم الفرع بالإنجليزية'), 'contact_info.landline' => __('الهاتف الثابت'),
            'contact_info.email' => __('البريد الإلكتروني'), 'contact_info.website' => __('الموقع الإلكتروني'), 'contact_info.cr_number' => __('السجل التجاري للفرع'),
        ]);
        if ($type === 'account') {
            $data['all_branches'] = empty($data['branch_id']) || ($data['type'] !== 'cash' && $request->boolean('all_branches'));
            if ($data['type'] === 'cash') {
                $data['bank_name'] = $data['iban'] = $data['account_number'] = null;
            } elseif ($data['type'] !== 'bank') {
                $data['iban'] = null;
            }
            if ($request->has('req')) {
                $data['requirements'] = PaymentMethods::fromRequest(PaymentMethods::typeOfAccount(new FinancialAccount(['type' => $data['type']])), $data['req'] ?? null);
            }
            unset($data['req']);
        }
        if ($type === 'register' && PosControls::lock($request->user()->establishment, 'pos_mode')) {
            unset($data['pos_mode']); // شاشة البيع مثبّتة من المنصة (TAS-3020)
        }
        if ($type === 'branch') {
            // القنوات من النافذة (وبلا خانة مؤشَّرة تُرسل channels_sent وحدها)، ونوع المقر يتبعها: بلا محل = cloud
            if ($request->boolean('channels_sent') || array_key_exists('channels', $data)) {
                $data['channels'] = BranchChannels::clean((array) ($data['channels'] ?? []));
                BranchChannels::assertValid($request->user()->establishment, $data['channels'], $model);
                $data['site_type'] = BranchChannels::siteType($data['channels'], $data['site_type'] ?? $model?->site_type);
            }
            $address = array_filter($data['address'] ?? [], fn ($v) => filled($v));
            if (! empty($address['short_address'])) {
                $address['short_address'] = strtoupper($address['short_address']);
            }
            $data['address'] = $address ?: null;
            if (array_key_exists('contact_info', $data)) {
                $data['contact_info'] = Letterhead::branchInfo($data['contact_info']);
            }
            // غير المملوك بلا بيانات تملّك، والسحابي بلا مقر
            if (array_key_exists('ownership', $data) && (($cloud = ($data['site_type'] ?? $model?->site_type) === 'cloud') || $data['ownership'] !== 'owned')) {
                $data = ['ownership' => $cloud ? null : $data['ownership'], 'owned_since' => null, 'property_value' => null, 'deed_number' => null] + $data;
            }
        }

        // النماذج ترسل 0 مخفية قبل كل checkbox. نافذة النشاط بلا خانة «فعّال» (يُفعَّل ويُوقف بالفئة أو بطلب)، فتعديل اسمه لا يوقفه
        foreach (['is_active', 'is_sellable'] as $flag) {
            if (array_key_exists($flag, $rules) && ! ($type === 'activity' && $flag === 'is_active' && ! $request->has($flag))) {
                $data[$flag] = $request->boolean($flag);
            }
        }
        if ($type === 'terminal') {
            $data['connection'] = array_filter($data['connection'] ?? []) ?: null;
            $data['fee_percent'] ??= 0;
            $this->checkNearPay($data, $model);
        }

        return $data;
    }

    /** نير باي بالدخول التلقائي يحتاج معرّف اللوحة ومفتاح توقيع صالحًا (المحفوظ يبقى إن تُرك الحقل فارغًا) */
    private function checkNearPay(array &$data, ?Model $model): void
    {
        if (($data['integration'] ?? null) !== 'integrated' || ($data['driver'] ?? null) !== 'nearpay') {
            return;
        }
        if (isset($data['connection']['np_key'])) {
            $data['connection']['np_key'] = trim(str_replace("\r\n", "\n", $data['connection']['np_key']))."\n";
            if (! NearPay::validKey($data['connection']['np_key'])) {
                throw ValidationException::withMessages(['connection.np_key' => __('مفتاح التوقيع غير صالح. الصق محتوى ملف pos_key.pem كاملًا من لوحة نير باي.')]);
            }
        }
        $c = array_merge($model?->connection ?? [], $data['connection'] ?? []);
        if (($c['np_login'] ?? 'jwt') === 'jwt') {
            if (blank($c['np_uuid'] ?? null)) {
                throw ValidationException::withMessages(['connection.np_uuid' => __('اكتب معرّف لوحة نير باي (Client Key أو Merchant UUID)، أو اختر دخول الموظف برمز الجوال.')]);
            }
            if (blank($c['np_key'] ?? null)) {
                throw ValidationException::withMessages(['connection.np_key' => __('الصق مفتاح توقيع JWT (pos_key.pem) من لوحة نير باي، أو اختر دخول الموظف برمز الجوال.')]);
            }
        }
    }
}
