<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Department;
use App\Models\FinancialAccount;
use App\Models\Location;
use App\Models\PaymentTerminal;
use App\Payments\Terminals\TerminalManager;
use App\Platform\PlanLimits;
use App\Support\ScaleBarcode;
use App\Support\StoreDomain;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
        $type === 'branch' && array_key_exists('map_url', $data) && $data['map_url'] = \App\Support\MapLink::normalize($data['map_url']) ?: null;
        if ($type === 'location' && isset($data['type'])) {
            $data['service_kind'] = $data['type'] === 'service_center' ? ($data['service_kind'] ?? 'general') : null;
        }
        if (in_array($type, ['branch', 'register'], true)) {
            app(PlanLimits::class)->assertCanAdd($request->user()->establishment_id, $type === 'branch' ? 'branches' : 'registers');
        }
        $team = $this->pullTeam($type, $data);
        $model = new (self::MODELS[$type]);
        $primary = $this->pullPrimary($type, $data);
        $model->fill($data + $this->ownerColumns($request, $type))->save();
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
        $type === 'branch' && array_key_exists('map_url', $data) && $data['map_url'] = \App\Support\MapLink::normalize($data['map_url']) ?: null;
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
        $model->fill($data)->save();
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
        if ($on) {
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

    /**
     * ربط نطاق خاص لغرض (الأساسي، أو المتجر الإلكتروني، أو المنيو الإلكتروني — TAS-2730): نطاق واحد لكل غرض،
     * يُحفظ ويُتحقق من إشارته فورًا، ويُفعَّل حين يشير إلى الخادم. والمتجر والمنيو متاحان حين تكون إضافتهما مفعّلة.
     */
    public function domain(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $est = $request->user()->establishment;
        $domain = StoreDomain::normalize($request->input('custom_domain'));
        $request->merge(['custom_domain' => $domain]);
        $purpose = (string) $request->input('purpose', 'main');
        $request->merge(['purpose' => $purpose]);
        $current = $est->domains()->where('purpose', $purpose)->first();
        $request->validate([
            'purpose' => ['required', Rule::in(array_keys(\App\Models\EstablishmentDomain::purposesFor($est)))],
            'custom_domain' => ['required', 'string', 'max:190', Rule::unique('establishment_domains', 'domain')->ignore($current?->id)],
        ], [
            'custom_domain.unique' => __('هذا النطاق مربوط بمتجر آخر أو بغرض آخر.'),
        ], ['purpose' => __('الغرض')]);
        if ($reason = StoreDomain::invalidReason($domain)) {
            return back()->withErrors(['custom_domain' => $reason])->withInput();
        }
        if (! $current) {
            $current = $est->domains()->create(['purpose' => $purpose, 'domain' => $domain]);
        } elseif ($domain !== $current->domain) {
            $current->forceFill(['domain' => $domain, 'verified_at' => null, 'checked_at' => null, 'error' => null])->save();
        }

        return $this->runDomainCheck($current);
    }

    public function verifyDomain(Request $request, \App\Models\EstablishmentDomain $domain): RedirectResponse
    {
        abort_unless($request->user()->isOwner() && $domain->establishment_id === $request->user()->establishment_id, 403);

        return $this->runDomainCheck($domain);
    }

    public function removeDomain(Request $request, \App\Models\EstablishmentDomain $domain): RedirectResponse
    {
        abort_unless($request->user()->isOwner() && $domain->establishment_id === $request->user()->establishment_id, 403);
        $domain->delete();

        return redirect(route('structure').'#tab-domain')->with('status', __('أُزيل النطاق :domain، وصارت روابطه بالنطاق الأساسي أو بنطاق المنصة.', ['domain' => $domain->domain]));
    }

    private function runDomainCheck(\App\Models\EstablishmentDomain $d): RedirectResponse
    {
        $result = StoreDomain::check($d->domain);
        // النطاق المفعّل يبقى مفعّلًا إن تعذّر التحقق مرة (انقطاع DNS مؤقت)، ويُسجَّل الخطأ للعرض
        $d->forceFill([
            'checked_at' => now(),
            'error' => $result['error'],
            'verified_at' => $result['ok'] ? ($d->verified_at ?? now()) : $d->verified_at,
        ])->save();
        $back = redirect(route('structure').'#tab-domain');

        return $result['ok']
            ? $back->with('status', __('النطاق :domain يشير إلى خادمنا وصار مفعّلًا. تصدر شهادة الأمان (HTTPS) تلقائيًا عند أول زيارة.', ['domain' => $d->domain]))
            : $back->with('warning', $result['error']);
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
            'cr_number' => ['nullable', 'string', 'max:20'],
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
        $address = array_merge((array) $est->address, $data['address'] ?? []);
        if (! empty($address['short_address'])) {
            $address['short_address'] = strtoupper($address['short_address']);
        }
        $primary = isset($data['primary_activity_id']) ? (int) $data['primary_activity_id'] : null;
        $modes = $request->has('modes_sent') ? $data['modes'] : null;
        unset($data['logo'], $data['remove_logo'], $data['primary_activity_id'], $data['modes']);
        // إيقاف الفئات يُفحص قبل أي حفظ، حتى لا تُحفظ البيانات نصفها
        $off = $modes === null ? [] : array_values(array_filter(array_keys(Activity::MODES), fn ($m) => ! in_array($m, $modes, true)
            && Activity::query()->where(['establishment_id' => $est->id, 'mode' => $m, 'is_active' => true])->exists()));
        foreach ($off as $m) {
            if ($error = $this->disableBlocker($est, $m, $primary)) {
                return back()->withErrors(['modes' => $error])->withInput();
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

        return back()->with('status', __('تم حفظ بيانات المنشأة.'));
    }

    /** شعار المنشأة (settings.invoice.logo): ملف جديد يستبدل القديم، وremove_logo يحذفه */
    private function withLogo(Request $request, \App\Models\Establishment $est): array
    {
        $settings = $est->settings ?? [];
        $logo = $settings['invoice']['logo'] ?? null;
        if ($logo && ($request->boolean('remove_logo') || $request->hasFile('logo'))) {
            \Illuminate\Support\Facades\Storage::disk('local')->delete($logo);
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
            'block_below_cost' => ['boolean'],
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
        foreach (['allow_negative_stock', 'block_below_cost', 'cross_branch_payments'] as $k) {
            if ($request->has($k)) {
                $settings[$k] = (bool) $data[$k];
            }
        }
        if (isset($data['scale'])) {
            $settings['scale'] = ['enabled' => (bool) ($data['scale']['enabled'] ?? false), 'prefix' => $data['scale']['prefix'] ?? '2',
                'plu_digits' => (int) ($data['scale']['plu_digits'] ?? 5), 'mode' => $data['scale']['mode'] ?? 'weight'];
        }
        $est->update(['settings' => $settings]);

        return redirect(url()->previous().(isset($data['scale']) ? '#tab-scale' : '#tab-sales'))->with('status', isset($data['scale']) ? __('تم حفظ إعدادات الميزان.') : __('تم حفظ إعدادات البيع.'));
    }

    /** الرسالة الختامية وشروط الفاتورة (بنود متعددة) ومكان طباعتها */
    public function invoiceSettings(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $data = $request->validate([
            'closing' => ['nullable', 'string', 'max:300'],
            'footer' => ['nullable', 'string', 'max:500'],
            'position' => ['required', Rule::in(array_keys(\App\Support\InvoiceTerms::POSITIONS))],
            'thermal' => ['boolean'],
            'accounting_copy' => ['boolean'],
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
        ])])]);

        return redirect(route('print-templates.index').'#tab-content')->with('status', __('تم حفظ إعدادات الفاتورة المطبوعة.'));
    }

    /** تفعيل فئة: يعيد أول نشاط فيها أو ينشئه بالنوع الافتراضي، والمطعم يفعّل إضافته */
    private function enableMode(\App\Models\Establishment $est, string $mode): void
    {
        $kind = Activity::defaultKind($mode);
        $activity = Activity::query()->where(['establishment_id' => $est->id, 'mode' => $mode])->orderBy('id')->first()
            ?? new Activity(['establishment_id' => $est->id, 'mode' => $mode, 'kind' => $kind, 'name' => Activity::kindLabel($kind)]);
        $activity->fill(['is_active' => true])->save();
        if ($mode === 'restaurant' && $est->addons !== null && ! in_array('restaurant', $est->addons, true)) {
            $est->update(['addons' => [...$est->addons, 'restaurant']]);
        }
    }

    /** ما يمنع إيقاف فئة: فيها النشاط الرئيسي (الحالي أو المختار $primaryId)، أو عليها فروع */
    private function disableBlocker(\App\Models\Establishment $est, string $mode, ?int $primaryId = null): ?string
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
                'activity_id' => ['nullable', Rule::exists('activities', 'id')->where('establishment_id', $estId)],
                'code' => ['required', 'alpha_dash', 'max:20', Rule::unique('branches', 'code')->where('establishment_id', $estId)->ignore($model?->id)],
                'name' => ['required', 'string', 'max:255'],
                'phone' => ['nullable', 'string', 'max:20'],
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
                'map_url' => ['nullable', 'string', 'max:500', fn ($a, $v, $fail) => \App\Support\MapLink::normalize($v) === false
                    && $fail(__('الصق رابط الموقع من Google Maps أو Apple Maps (يبدأ بـ https)، أو اكتب الإحداثيات مثل 24.7136, 46.6753.'))],
            ],
            'location' => [
                'branch_id' => ['required', $branch],
                'type' => ['required', Rule::in(array_keys(Location::TYPES))],
                'service_kind' => ['nullable', 'required_if:type,service_center', Rule::in(array_keys(\App\Models\WorkOrder::KINDS))],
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
                'auto_print' => ['sometimes', 'boolean'],
            ],
            'terminal' => [
                'branch_id' => ['required', $branch],
                'cash_register_id' => ['nullable', Rule::exists('cash_registers', 'id')->where('branch_id', $branchId)],
                'settlement_account_id' => ['required', $account],
                'name' => ['required', 'string', 'max:255'],
                'terminal_id' => ['required', 'alpha_num', 'max:30', $uniqueInBranch('payment_terminals', 'terminal_id')],
                'merchant_id' => ['nullable', 'alpha_num', 'max:30'],
                'provider' => ['nullable', 'string', 'max:50'],
                'serial_number' => ['nullable', 'string', 'max:50'],
                'fee_percent' => ['nullable', 'numeric', 'min:0', 'max:10'],
                'integration' => ['required', Rule::in(['manual', 'integrated'])],
                'driver' => ['nullable', 'required_if:integration,integrated', Rule::in(array_keys(TerminalManager::available()))],
                'connection.host' => ['nullable', 'ip'],
                'connection.port' => ['nullable', 'integer', 'between:1,65535'],
                'connection.secure' => ['nullable', 'boolean'],
                'connection.api_key' => ['nullable', 'string', 'max:255'],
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
        ]);
        if ($type === 'account') {
            $data['all_branches'] = empty($data['branch_id']) || ($data['type'] !== 'cash' && $request->boolean('all_branches'));
            if ($data['type'] === 'cash') {
                $data['bank_name'] = $data['iban'] = $data['account_number'] = null;
            } elseif ($data['type'] !== 'bank') {
                $data['iban'] = null;
            }
            if ($request->has('req')) {
                $data['requirements'] = \App\Services\PaymentMethods::fromRequest(\App\Services\PaymentMethods::typeOfAccount(new FinancialAccount(['type' => $data['type']])), $data['req'] ?? null);
            }
            unset($data['req']);
        }
        if ($type === 'branch') {
            $address = array_filter($data['address'] ?? [], fn ($v) => filled($v));
            if (! empty($address['short_address'])) {
                $address['short_address'] = strtoupper($address['short_address']);
            }
            $data['address'] = $address ?: null;
        }

        // النماذج ترسل 0 مخفية قبل كل checkbox
        foreach (['is_active', 'is_sellable'] as $flag) {
            if (array_key_exists($flag, $rules)) {
                $data[$flag] = $request->boolean($flag);
            }
        }
        if ($type === 'terminal') {
            $data['connection'] = array_filter($data['connection'] ?? []) ?: null;
            $data['fee_percent'] ??= 0;
        }

        return $data;
    }
}
