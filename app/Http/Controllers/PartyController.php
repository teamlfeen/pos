<?php

namespace App\Http\Controllers;

use App\Accounting\Ledger;
use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\CustomField;
use App\Models\Employee;
use App\Models\FinancialAccount;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\Purchase;
use App\Models\PurchaseOrder;
use App\Models\Quotation;
use App\Reports\Purchases\SupplierPerformance;
use App\Reports\ReportContext;
use App\Services\Aging;
use App\Services\Birthdays;
use App\Services\GymMemberships;
use App\Services\PartyAddressService;
use App\Services\PartyPhones;
use App\Services\PartyStatement;
use App\Services\PartyVoucherService;
use App\Support\Alerts;
use App\Support\DateRange;
use App\Support\InvoicePdf;
use App\Support\NationalAddress;
use App\Support\ProductImage;
use App\Support\Spreadsheet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PartyController extends Controller
{
    /** الرابط القديم: يحوّل لصفحة العملاء أو الموردين */
    public function index(Request $request): RedirectResponse
    {
        return redirect()->route($request->query('type') === 'suppliers' ? 'suppliers' : 'customers', $request->only('q'));
    }

    /** العملاء (تحت المبيعات): المديونيات وحد الائتمان والمبيعات */
    public function customers(Request $request): View|\Symfony\Component\HttpFoundation\Response
    {
        $this->authorizePage($request);
        $estId = $request->user()->establishment_id;
        $tab = $request->query('tab');
        $sales = fn ($q) => $q->where('kind', 'sale')->where('status', 'issued');
        // أعياد الميلاد خلال 7 أيام (شارة في كل التابات)، وتابها يعرض 30 يوم مرتبة بالأقرب
        $birthdays = Birthdays::upcoming($estId, $tab === 'birthdays' ? 30 : 7)->keyBy(fn ($r) => $r['party']->id);
        $cf = CustomField::filters($estId, 'customer', Party::where('establishment_id', $estId)->where('is_customer', true));
        $parties = $this->search($request, Party::with('priceList:id,public_id,name', 'group.priceList:id,public_id,name', 'addresses')->where('establishment_id', $estId)->where('is_customer', true))
            ->when($request->query('group'), fn ($q, $g) => $q->where('customer_group_id', (int) $g))
            ->tap(fn ($q) => CustomField::applyFilters($q, $cf, $request->query('cf')))
            ->when($tab === 'individuals', fn ($q) => $q->where('kind', 'individual'))
            ->when($tab === 'companies', fn ($q) => $q->where('kind', 'company'))
            ->when($tab === 'debtors', fn ($q) => $q->where('balance', '>', 0))
            ->when($tab === 'over-limit', fn ($q) => $q->where('credit_limit', '>', 0)->whereColumn('balance', '>', 'credit_limit'))
            ->when($tab === 'birthdays', fn ($q) => $q->whereIn('id', $birthdays->keys()->all() ?: [0])
                ->when($birthdays->isNotEmpty(), fn ($q) => $q->orderByRaw('CASE id '.$birthdays->keys()->map(fn ($id, $i) => 'WHEN '.(int) $id.' THEN '.$i)->implode(' ').' END')))
            ->withCount(['invoices as sales_count' => $sales])->withSum(['invoices as sales_total' => $sales], 'total')
            ->withMax(['invoices as last_sale_at' => $sales], 'issued_at')
            ->orderBy('code');
        if ($format = Spreadsheet::format($request->query('export'))) {
            $fields = CustomField::for($estId, 'customer');

            return $this->export($format, 'customers', __('العملاء'), [__('الرمز'), __('الاسم'), __('النوع'), __('الجوال'), __('البريد'), __('الرقم الضريبي'), __('المدينة'), __('الفواتير'), __('إجمالي المبيعات'), __('آخر شراء'), __('حد الائتمان'), __('الرصيد (مستحق لنا +)'), ...$fields->pluck('label')],
                $parties->get()->map(fn ($p) => [$p->code, $p->name, Party::KINDS[$p->kind], $p->phone, $p->email, $p->vat_number, $p->addresses->firstWhere('is_default', true)?->city ?? ($p->address['city'] ?? null),
                    $p->sales_count, round((float) $p->sales_total, 2), $p->last_sale_at ? substr((string) $p->last_sale_at, 0, 10) : null, (float) $p->credit_limit, (float) $p->balance,
                    ...$fields->map(fn ($f) => $f->display($p->custom_fields[$f->id] ?? null))]));
        }
        $parties = $parties->paginate(20)->withQueryString();

        $all = Party::where('establishment_id', $estId)->where('is_customer', true);
        $monthSales = Invoice::where('establishment_id', $estId)->whereNotNull('party_id')->where('kind', 'sale')->where('status', 'issued')
            ->where('issued_at', '>=', now()->timezone(config('app.display_timezone'))->startOfMonth()->tz(config('app.timezone')));

        return view('parties', ['role' => 'customer', 'parties' => $parties, 'tab' => $tab, 'q' => $request->query('q'), 'cfFilters' => $cf, 'cf' => CustomField::selected($request->query('cf')),
            'birthdays' => $birthdays, 'birthdaysWeek' => $tab === 'birthdays' ? $birthdays->where('days', '<=', 7)->count() : $birthdays->count(),
            'birthdayTemplate' => Birthdays::template($request->user()->establishment), 'summary' => [
                'count' => (clone $all)->count(),
                'companies' => (clone $all)->where('kind', 'company')->count(),
                'receivable' => (float) (clone $all)->where('balance', '>', 0)->sum('balance'),
                'debtors' => (clone $all)->where('balance', '>', 0)->count(),
                'over_limit' => (clone $all)->where('credit_limit', '>', 0)->whereColumn('balance', '>', 'credit_limit')->count(),
                'month' => (float) (clone $monthSales)->sum('total'),
                'month_count' => (clone $monthSales)->count(),
            ]]);
    }

    /** فتح واتساب التهنئة يسجّل إنها انرسلت هالسنة (تختفي من التنبيه) */
    public function birthdayGreeted(Request $request, Party $party): Response
    {
        abort_unless($party->establishment_id === $request->user()->establishment_id && $party->is_customer, 404);
        $party->forceFill(['birthday_greeted_on' => now(config('app.display_timezone'))->toDateString()])->save();
        Alerts::forget($request->user());

        return response()->noContent();
    }

    /** نص رسالة التهنئة ({name} الاسم الأول، {full_name} الاسم الكامل، {store} اسم المنشأة) */
    public function birthdayMessage(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('settings'), 403);
        $data = $request->validate(['birthday_message' => ['nullable', 'string', 'max:500']]);
        $est = $request->user()->establishment;
        $est->update(['settings' => array_merge($est->settings ?? [], ['birthday_message' => trim((string) ($data['birthday_message'] ?? '')) ?: null])]);

        return back()->with('status', __('تم حفظ رسالة التهنئة.'));
    }

    /** الموردين (تحت المشتريات): المستحقات والمشتريات */
    public function suppliers(Request $request): View|\Symfony\Component\HttpFoundation\Response
    {
        $this->authorizePage($request);
        $estId = $request->user()->establishment_id;
        $tab = $request->query('tab');
        $cf = CustomField::filters($estId, 'supplier', Party::where('establishment_id', $estId)->where('is_supplier', true));
        $parties = $this->search($request, Party::with('addresses')->where('establishment_id', $estId)->where('is_supplier', true))
            ->tap(fn ($q) => CustomField::applyFilters($q, $cf, $request->query('cf')))
            ->when($tab === 'companies', fn ($q) => $q->where('kind', 'company'))
            ->when($tab === 'individuals', fn ($q) => $q->where('kind', 'individual'))
            ->when($tab === 'payable', fn ($q) => $q->where('balance', '<', 0))
            ->withCount('purchases')->withSum('purchases', 'total')->withMax('purchases as last_purchase_at', 'created_at')
            ->orderBy('code');
        if ($format = Spreadsheet::format($request->query('export'))) {
            $fields = CustomField::for($estId, 'supplier');

            return $this->export($format, 'suppliers', __('الموردين'), [__('الرمز'), __('الاسم'), __('النوع'), __('الجوال'), __('البريد'), __('الرقم الضريبي'), __('السجل التجاري'), __('الآيبان'), __('مدة السداد'), __('الفواتير'), __('إجمالي المشتريات'), __('آخر توريد'), __('المستحق له'), ...$fields->pluck('label')],
                $parties->get()->map(fn ($p) => [$p->code, $p->name, Party::KINDS[$p->kind], $p->phone, $p->email, $p->vat_number, $p->cr_number, $p->iban, $p->payment_terms_days,
                    $p->purchases_count, round((float) $p->purchases_sum_total, 2), $p->last_purchase_at ? substr((string) $p->last_purchase_at, 0, 10) : null, max(0, -(float) $p->balance),
                    ...$fields->map(fn ($f) => $f->display($p->custom_fields[$f->id] ?? null))]));
        }
        $parties = $parties->paginate(20)->withQueryString();

        $all = Party::where('establishment_id', $estId)->where('is_supplier', true);
        $month = Purchase::where('establishment_id', $estId)->where('created_at', '>=', now()->timezone(config('app.display_timezone'))->startOfMonth()->tz(config('app.timezone')));

        return view('parties', ['role' => 'supplier', 'parties' => $parties, 'tab' => $tab, 'q' => $request->query('q'), 'cfFilters' => $cf, 'cf' => CustomField::selected($request->query('cf')), 'summary' => [
            'count' => (clone $all)->count(),
            'companies' => (clone $all)->where('kind', 'company')->count(),
            'payable' => (float) -(clone $all)->where('balance', '<', 0)->sum('balance'),
            'creditors' => (clone $all)->where('balance', '<', 0)->count(),
            'month' => (float) (clone $month)->sum('total'),
            'month_count' => (clone $month)->count(),
        ]]);
    }

    /** تصدير القائمة (بنفس الفلتر والبحث) Excel ‏(xlsx) أو CSV */
    private function export(string $format, string $name, string $sheet, array $head, $rows)
    {
        return Spreadsheet::download($name.'-'.now(config('app.display_timezone'))->format('Y-m-d'), $head, $rows, $format, $sheet);
    }

    private function search(Request $request, $query)
    {
        $q = trim((string) $request->query('q'));

        return $query->when($q !== '', fn ($w) => $w->where(fn ($w) => $w->where('name', 'like', "%{$q}%")
            ->orWhere('phone', 'like', "%{$q}%")->orWhere('code', $q)->orWhere('legacy_code', $q)->orWhere('vat_number', $q)->orWhere('cr_number', $q)));
    }

    public function show(Request $request, Party $party): View
    {
        abort_unless($party->establishment_id === $request->user()->establishment_id, 404);
        $user = $request->user();
        if ($request->header('X-Peek')) { // نافذة التفاصيل المنبثقة من القائمة
            return view('parties._peek', ['party' => $party->load('paymentMethods', 'addresses', 'group', 'priceList'), 'aging' => \App\Services\Aging::forParty($party),
                'recent' => \App\Models\Invoice::where('party_id', $party->id)->whereIn('branch_id', $user->branchIds())->latest('issued_at')->latest('id')->limit(5)->get()]);
        }

        $rows = PartyStatement::rows($party);

        // أداء المورد آخر 12 شهر (نفس حساب تقرير أداء الموردين)
        $perf = null;
        if ($party->is_supplier) {
            $range = new DateRange(now()->subYear()->startOfDay()->toImmutable(), now()->endOfDay()->toImmutable());
            $q = Request::create('/', 'GET', ['supplier' => $party->id]);
            $perf = (new SupplierPerformance)->rows(new ReportContext($q, $user, $range))->first() ?? [];
            $perf['open'] = PurchaseOrder::where('party_id', $party->id)->whereIn('status', ['sent', 'partial'])->count();
            $perf['range'] = $range;
        }

        return view('party', [
            'party' => $party,
            'perf' => $perf,
            'quotes' => $party->is_customer && $user->can('quote')
                ? Quotation::where('party_id', $party->id)->whereIn('branch_id', $user->branchIds())->latest('issued_on')->latest('id')->limit(30)->get()
                : collect(),
            'rows' => $rows,
            'registers' => CashRegister::with('branch', 'openSession', 'terminals')->forUser($user)->where('is_active', true)->get(),
            'accounts' => FinancialAccount::where('establishment_id', $user->establishment_id)->where('is_active', true)->whereIn('type', FinancialAccount::TRANSFER_TYPES)->get(),
            // محل الخياطة: مقاسات العميل وأوامر التفصيل
            'tailoring' => $tailoring = $party->is_customer && ($user->can('sell') || $user->can('request-invoice')) && \App\Support\Tailoring::on($user->establishment),
            'templates' => $tailoring ? \App\Support\Tailoring::templates($user->establishment) : [],
            'measurements' => $tailoring ? \App\Models\CustomerMeasurement::where('party_id', $party->id)->latest('updated_at')->latest('id')->get() : collect(),
            'tailorOrders' => $tailoring ? \App\Models\WorkOrder::where('party_id', $party->id)->where('kind', 'tailoring')->whereIn('branch_id', $user->branchIds())->latest('id')->limit(20)->get() : collect(),
        ]);
    }

    /** إنشاء رابط الكشف العام أو تبديله (الرابط القديم يبطل) */
    public function shareStatement(Request $request, Party $party): RedirectResponse
    {
        $this->authorizePage($request);
        abort_unless($party->establishment_id === $request->user()->establishment_id, 404);
        $renew = (bool) $party->statement_token;
        $party->issueStatementToken();

        return back()->with('status', $renew ? __('تم إنشاء رابط جديد، والرابط السابق لم يعد يعمل.') : __('تم إنشاء رابط كشف الحساب.'));
    }

    public function revokeStatement(Request $request, Party $party): RedirectResponse
    {
        abort_unless($party->establishment_id === $request->user()->establishment_id, 404);
        $party->forceFill(['statement_token' => null])->save();

        return back()->with('status', __('تم إيقاف رابط كشف الحساب.'));
    }

    /** كشف الحساب العام للعميل (/st/{token}): الرصيد وأعمار الفواتير والحركات، مع فلتر من تاريخ */
    public function publicStatement(Request $request, string $token): View
    {
        return view('parties.public-statement', $this->publicData($request, $token));
    }

    public function publicStatementPdf(Request $request, string $token): Response
    {
        $data = $this->publicData($request, $token);
        $html = view('parties.public-statement', ['forPdf' => true] + $data)->render();

        return response(InvoicePdf::fromHtml($html, __('كشف حساب :name', ['name' => $data['party']->name])), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="statement-'.$data['party']->code.'.pdf"',
        ]);
    }

    private function publicData(Request $request, string $token): array
    {
        $party = Party::with('establishment')->where('statement_token', $token)->firstOrFail();
        $tz = config('app.display_timezone');
        $from = rescue(fn () => $request->filled('from') ? Carbon::createFromFormat('Y-m-d', (string) $request->query('from'), $tz)->startOfDay() : null, null, false);

        return self::statementData($party, $from);
    }

    /** بيانات كشف الحساب العام (الصفحة وPDF ومرفق البريد) */
    public static function statementData(Party $party, ?Carbon $from = null): array
    {
        return [
            'party' => $party,
            'est' => $party->establishment,
            'rows' => PartyStatement::rows($party, true, $from?->copy()->tz(config('app.timezone'))),
            'from' => $from,
            'aging' => Aging::forParty($party),
            'token' => $party->statement_token,
            'contact' => Branch::where('establishment_id', $party->establishment_id)->whereNotNull('phone')->orderBy('id')->value('phone'),
            'forPdf' => false,
        ];
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizePage($request);
        $data = $this->validated($request);
        $owner = $this->phoneOwner($request, $data);
        $primary = $data['primary'] ?? [];
        unset($data['primary']);
        $party = DB::transaction(function () use ($request, $data, $owner) {
            $party = Party::create($data + ['establishment_id' => $request->user()->establishment_id, 'balance' => $data['opening_balance'] ?? 0]);
            if ($owner) {
                PartyPhones::release($owner, $party, $request->user());
            }

            return $party;
        });
        app(PartyAddressService::class)->savePrimary($party, $this->primaryKind($request, $party), $primary);
        $this->savePhoto($request, $party);
        if ((float) $party->opening_balance) {
            Ledger::queue($party);
        }

        return back()->with('status', __('تمت إضافة «:name».', ['name' => $data['name']]));
    }

    /**
     * عميل المنشأة بالرقم الضريبي فقط: ملفه عندنا، أو يُنشأ من دليل المنصة بالاسم والسجل والعنوان الوطني (CompanyDirectory).
     * 404 = غير موجود في الدليل، فتكمل الواجهة بياناته يدويًا مرة واحدة.
     */
    public function byVat(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('sell') || $request->user()->can('customers'), 403);
        $vat = preg_replace('/\D/', '', strtr((string) $request->input('vat'), ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']));
        if (! \App\Services\CompanyDirectory::valid($vat)) {
            return response()->json(['message' => __('الرقم الضريبي 15 رقمًا يبدأ وينتهي بـ 3.')], 422);
        }
        $estId = $request->user()->establishment_id;
        $party = \App\Services\CompanyDirectory::local($estId, $vat);
        $source = 'local';
        if (! $party) {
            $company = \App\Services\CompanyDirectory::find($vat, $estId);
            if (! $company) {
                return response()->json(['message' => __('لم نجد بيانات هذه المنشأة. أكمل اسمها وعنوانها الوطني مرة واحدة، وتُستخدم بعدها بالرقم الضريبي فقط.'), 'vat' => $vat], 404);
            }
            $party = \App\Services\CompanyDirectory::import($estId, $vat, $company);
            $source = 'directory';
        }

        return response()->json(['source' => $source, 'party' => $party->only(['id', 'kind', 'name', 'phone', 'vat_number', 'cr_number']) + [
            'label' => $party->name.($party->kind === 'company' ? ' ('.__('شركة').')' : ''), 'gaps' => \App\Services\Tax::buyerGaps($party),
        ]]);
    }

    /**
     * إضافة سريعة من نافذة «ابحث عن عميل/مورد» داخل أي شاشة: يرجّع الطرف الجديد JSON ليُختار مباشرة.
     * الجوال المسجل مسبقًا يرجّع 422 مع الطرف الموجود عشان الواجهة تعرض «اختره بدلًا من التكرار».
     */
    public function quick(Request $request): JsonResponse
    {
        $this->authorizeQuick($request);
        $estId = $request->user()->establishment_id;
        $type = $request->input('type') === 'supplier' ? 'supplier' : 'customer';
        $request->merge(['is_customer' => $type === 'customer', 'is_supplier' => $type === 'supplier']);
        $data = $this->validated($request);
        if (! $request->user()->canAction('parties.create')) {
            unset($data['opening_balance'], $data['opening_balance_on']); // الرصيد الافتتاحي قيد محاسبي: لمن يملك إدارة العملاء والموردين فقط
        }
        $owner = PartyPhones::owner($estId, $data['phone'] ?? null);
        if ($owner && ! $request->boolean('move_phone')) {
            return $this->phoneTaken($owner);
        }
        $primary = array_filter($data['primary'] ?? [], fn ($v) => filled($v));
        unset($data['primary']);
        $party = DB::transaction(function () use ($request, $data, $estId, $owner) {
            $party = Party::create($data + ['establishment_id' => $estId, 'balance' => $data['opening_balance'] ?? 0]);
            if ($owner) {
                PartyPhones::release($owner, $party, $request->user());
            }

            return $party;
        });
        // العنوان من «البيانات المتقدمة» في الإضافة السريعة: يصير عنوانه الافتراضي
        if ($primary) {
            app(PartyAddressService::class)->savePrimary($party, $this->primaryKind($request, $party), $primary);
        }

        return response()->json(['party' => $this->pickerRow($party)], 201);
    }

    /** بيانات الطرف لنافذة التعديل السريع (من نافذة الاختيار) */
    /** العنوان الوطني لموقع مختار في نافذة الخريطة (العنوان المختصر والرقم الإضافي لا تعرفهما خرائط Google) — TAS-2791 */
    public function addressLookup(Request $request): JsonResponse
    {
        $data = $request->validate(['lat' => ['required', 'numeric', 'between:16,33'], 'lng' => ['required', 'numeric', 'between:34,56']]);

        return response()->json(['address' => \App\Support\SplAddress::lookup((float) $data['lat'], (float) $data['lng'], app()->getLocale())]);
    }

    public function quickShow(Request $request, Party $party): JsonResponse
    {
        $this->authorizeQuick($request);
        abort_unless($party->establishment_id === $request->user()->establishment_id, 404);

        return response()->json(['party' => $party->only(['id', 'kind', 'name', 'phone', 'email', 'national_id', 'vat_number', 'cr_number', 'notes']) + ['address' => (object) ($party->address ?? [])]]);
    }

    /**
     * تعديل سريع من نافذة الاختيار: البيانات الأساسية والعنوان الوطني للشركة (الباقي من صفحة الطرف).
     * العنوان الوطني (parties.address) هو العنوان الضريبي في الفاتورة، ولا يُخلط بعناوين التوصيل (TAS-3405).
     * الجوال المسجل لطرف آخر يرجّع 422، ومع move_phone يُنقل إليه ويُسجَّل النقل في ملاحظات الطرف الآخر.
     */
    public function quickUpdate(Request $request, Party $party): JsonResponse
    {
        $this->authorizeQuick($request);
        abort_unless($party->establishment_id === $request->user()->establishment_id, 404);
        $request->merge(['phone' => PartyPhones::normalize($request->input('phone'))]);
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(Party::KINDS))],
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'regex:/^05\d{8}$/'],
            'email' => ['nullable', 'email', 'max:255'],
            'national_id' => ['nullable', 'regex:/^[12]\d{9}$/'],
            'vat_number' => ['nullable', 'digits:15'],
            'cr_number' => ['nullable', 'string', 'max:20'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ] + NationalAddress::rules(), NationalAddress::messages() + [
            'phone.regex' => __('يجب أن يكون رقم الجوال سعوديًا (05xxxxxxxx).'),
            'national_id.regex' => __('رقم الهوية/الإقامة 10 أرقام يبدأ بـ 1 أو 2.'),
        ]);
        if ($data['kind'] === 'individual') {
            $data['vat_number'] = $data['cr_number'] = $data['address'] = null;
        } else {
            $data['national_id'] = null;
            if ($request->has('address')) {
                $data['address'] = NationalAddress::clean($data['address'] ?? null);
            }
        }
        $owner = PartyPhones::owner($party->establishment_id, $data['phone'], $party->id);
        if ($owner && ! $request->boolean('move_phone')) {
            return $this->phoneTaken($owner);
        }
        DB::transaction(function () use ($request, $party, $data, $owner) {
            $party->update($data);
            if ($owner) {
                PartyPhones::release($owner, $party, $request->user());
            }
        });

        return response()->json(['party' => $this->pickerRow($party->fresh())]);
    }

    private function phoneTaken(Party $owner): JsonResponse
    {
        return response()->json([
            'message' => PartyPhones::taken($owner),
            'errors' => ['phone' => [PartyPhones::taken($owner)]],
            'existing' => $this->pickerRow($owner),
        ], 422);
    }

    /** الجوال المسجل لطرف آخر في النوافذ: خطأ في حقل الجوال، إلا إذا اختار الموظف نقله إليه (move_phone) */
    private function phoneOwner(Request $request, array $data, ?Party $party = null): ?Party
    {
        $owner = PartyPhones::owner($request->user()->establishment_id, $data['phone'] ?? null, $party?->id);
        if ($owner && ! $request->boolean('move_phone')) {
            session()->flash('phone_owner', $owner->name.' ('.$owner->code.')');
            throw ValidationException::withMessages(['phone' => PartyPhones::taken($owner)]);
        }

        return $owner;
    }

    /** صف الطرف كما تعرضه نافذة الاختيار (النص + بيانات الخيار) */
    private function pickerRow(Party $p): array
    {
        return [
            'id' => $p->id, 'name' => $p->name, 'phone' => $p->phone, 'code' => $p->code, 'vat_number' => $p->vat_number, 'kind' => $p->kind,
            'is_customer' => (bool) $p->is_customer, 'is_supplier' => (bool) $p->is_supplier,
            'label' => $p->name.($p->phone ? ' · '.$p->phone : ''),
            // نواقص الفاتورة الضريبية للشركة (data-gaps في نقطة البيع) تتحدث بعد الإضافة أو التعديل
            'gaps_text' => $p->kind === 'company' ? implode(__('، و'), \App\Services\Tax::buyerGaps($p)) : '',
        ];
    }

    public function update(Request $request, Party $party): RedirectResponse
    {
        $this->authorizePage($request);
        abort_unless($party->establishment_id === $request->user()->establishment_id, 404);
        $data = $this->validated($request, $party);
        $owner = $this->phoneOwner($request, $data, $party);
        $primary = $data['primary'] ?? [];
        unset($data['primary']);
        DB::transaction(function () use ($request, $party, $data, $owner) {
            $delta = array_key_exists('opening_balance', $data) ? round($data['opening_balance'] - (float) $party->opening_balance, 2) : 0;
            $changed = $delta || (array_key_exists('opening_balance_on', $data) && $data['opening_balance_on'] !== $party->opening_balance_on?->toDateString());
            $party->update($data);
            if ($delta) {
                $party->increment('balance', $delta); // الرصيد الجارٍ يتعدل بفرق الافتتاحي فقط
            }
            if ($changed) {
                Ledger::queue($party);
            }
            if ($owner) {
                PartyPhones::release($owner, $party, $request->user());
            }
        });
        app(PartyAddressService::class)->savePrimary($party, $this->primaryKind($request, $party), $primary);
        $this->savePhoto($request, $party);

        return back()->with('status', __('تم تحديث «:name».', ['name' => $party->name]));
    }

    /** سند قبض من عميل (يخفّض رصيده) أو سند صرف لمورد (يخفّض المستحق له) */
    public function payment(Request $request, Party $party, PartyVoucherService $vouchers): RedirectResponse
    {
        $user = $request->user();
        abort_unless($party->establishment_id === $user->establishment_id && $user->can('manage-cash'), 403);
        $data = $request->validate([
            'direction' => ['required', Rule::in(['in', 'out'])],
            'cash_register_id' => ['required', Rule::in($user->branchIds()->isEmpty() ? [] : CashRegister::forUser($user)->pluck('id')->all())],
        ] + PartyVoucherService::paymentRules(), PartyVoucherService::PAYMENT_MESSAGES);

        $register = CashRegister::with('branch', 'openSession')->findOrFail($data['cash_register_id']);
        $voucher = $vouchers->create($party, $register, $data['direction'], $data, $user, $data['description'] ?? null);

        return back()->with('status', __('تم تسجيل :title :number بمبلغ :amount.', ['title' => $voucher->voucherTitle(), 'number' => $voucher->voucher_number, 'amount' => number_format((float) $data['amount'], 2)]))
            ->with('print_voucher', $voucher->id);
    }

    /** النافذة اللي انحفظ منها الطرف تحدد: عنوان توصيل (عميل) أو فرع (مورد) */
    private function primaryKind(Request $request, Party $party): string
    {
        return match ($request->input('role')) {
            'supplier' => 'branch',
            'customer' => 'address',
            default => $party->is_supplier && ! $party->is_customer ? 'branch' : 'address',
        };
    }

    /** صورة وجه العضو (TAS-3620): ملف خاص مربع 600px، والقديمة تُحذف */
    private function savePhoto(Request $request, Party $party): void
    {
        if (! $request->boolean('member') || ! GymMemberships::club($request->user()->establishment) || (! $request->hasFile('photo') && ! $request->boolean('remove_photo'))) {
            return;
        }
        if ($party->photo) {
            Storage::disk('local')->delete($party->photo);
        }
        $path = null;
        if ($request->hasFile('photo')) {
            $path = 'members/'.$party->establishment_id.'/'.Str::lower(Str::random(16)).'.webp';
            Storage::disk('local')->put($path, ProductImage::encode($request->file('photo'), 600));
        }
        $party->forceFill(['photo' => $path])->save();
    }

    /** الصورة لموظفي المنشأة فقط (الاستقبال والملف) */
    public function photo(Request $request, Party $party)
    {
        abort_unless($party->establishment_id === $request->user()->establishment_id && $party->photo && Storage::disk('local')->exists($party->photo), 404);

        return response()->file(Storage::disk('local')->path($party->photo), ['Content-Type' => 'image/webp', 'Cache-Control' => 'private, max-age=86400']);
    }

    private function validated(Request $request, ?Party $party = null): array
    {
        $estId = $request->user()->establishment_id;
        if ($request->input('kind') === 'individual') {
            $request->merge(['vat_number' => null, 'cr_number' => null, 'address' => null]);
        } elseif ($request->has('gender')) {
            $request->merge(['gender' => null]);
        }
        if ($request->has('phone')) {
            $request->merge(['phone' => PartyPhones::normalize($request->input('phone'))]);
        }
        if ($request->filled('iban')) {
            $request->merge(['iban' => strtoupper(preg_replace('/\s+/', '', (string) $request->input('iban')))]);
        }
        // عضو النادي (TAS-3620): فرد دائمًا، بلا عنوان، وله الجنسية والصورة والفرع والحالة
        $member = $request->boolean('member') && GymMemberships::club($request->user()->establishment);
        if ($member) {
            $request->merge(['kind' => 'individual']);
        }
        $custom = $request->has('custom') ? CustomField::for($estId, $request->input('role') === 'supplier' ? 'supplier' : 'customer') : collect();
        $data = $request->validate([
            'custom' => ['nullable', 'array'],
            'kind' => ['required', Rule::in(array_keys(Party::KINDS))],
            // الرمز يولّده النظام (Party::booted) ولا يُعدَّل من النافذة
            'gender' => ['nullable', Rule::in(array_keys(Party::GENDERS))],
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'regex:/^(\+?966|0)?5\d{8}$/'],
            'email' => ['nullable', 'email', 'max:255'],
            'vat_number' => ['nullable', 'digits:15'], // اختياري حتى للشركة؛ الفاتورة الضريبية (B2B) تشترطه عند البيع
            'cr_number' => ['nullable', 'string', 'max:20'],
            'iban' => ['nullable', 'regex:/^SA\d{22}$/'],
            'birth_date' => ['nullable', 'date', 'before:today'],
            'national_id' => ['nullable', 'regex:/^[12]\d{9}$/'],
            'opening_amount' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'opening_side' => ['nullable', Rule::in(['debit', 'credit'])],
            'opening_balance_on' => ['nullable', 'date', 'before_or_equal:today'],
            'credit_limit' => ['nullable', 'numeric', 'min:0'],
            'payment_terms_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'customer_group_id' => ['nullable', 'integer', Rule::exists('customer_groups', 'id')->where('establishment_id', $estId)],
            'price_list_id' => ['nullable', 'integer', Rule::exists('price_lists', 'id')->where('establishment_id', $estId)],
            'notes' => ['nullable', 'string', 'max:5000'], // يزيد بسجل نقل الجوال
        ] + ($member ? [
            'nationality' => ['nullable', Rule::in(array_keys(Employee::NATIONALITIES))],
            'branch_id' => ['nullable', 'integer', Rule::in($request->user()->branchIds()->all())],
            'is_lead' => ['nullable', 'boolean'],
            'photo' => ['nullable', 'image', 'max:8192'],
            'remove_photo' => ['nullable', 'boolean'],
        ] : []) + NationalAddress::rules() + CustomField::rules($custom) + collect(PartyAddressService::rules())->except('is_default')->mapWithKeys(fn ($r, $k) => ["primary.$k" => array_map(fn ($x) => $x === 'required' ? 'nullable' : (is_string($x) && str_starts_with($x, 'required_with:') ? 'required_with:primary.'.substr($x, 14) : $x), $r)])->all(), NationalAddress::messages() + CustomField::messages($custom) + [
            'primary.phone.regex' => __('يجب أن يكون جوال العنوان رقمًا سعوديًا (05xxxxxxxx).'),
            'primary.short_address.regex' => __('العنوان المختصر 4 حروف إنجليزية ثم 4 أرقام، مثل RRRD2929.'),
            'primary.lat.required_with' => __('حدّد الموقع على الخريطة من جديد.'), 'primary.lng.required_with' => __('حدّد الموقع على الخريطة من جديد.'),
            'phone.regex' => __('يجب أن يكون رقم الجوال سعوديًا (05xxxxxxxx).'),
            'national_id.regex' => __('رقم الهوية/الإقامة 10 أرقام يبدأ بـ 1 أو 2.'),
            'iban.regex' => __('الآيبان السعودي يبدأ بـ SA ويليه 22 رقمًا.'),
        ], PartyAddressService::attributes('primary'));
        $data['is_customer'] = $request->boolean('is_customer');
        $data['is_supplier'] = $request->boolean('is_supplier');
        if ($member) {
            $data['identity'] = array_filter(['nationality' => $data['nationality'] ?? null] + (array) ($party?->identity ?? []), fn ($v) => $v !== null) ?: null;
            $data['branch_id'] ??= null;
            $data['is_lead'] = $request->boolean('is_lead');
            unset($data['nationality'], $data['photo'], $data['remove_photo']);
        }
        if (! $party || $request->has('credit_limit')) {
            $data['credit_limit'] ??= 0; // نافذة المورد ما فيها حد ائتمان، فالتعديل منها ما يصفّره
        }
        // الفرد ما له رقم ضريبي ولا سجل تجارٍ ولا عنوان وطني (عناوينه في party_addresses)
        if ($data['kind'] === 'individual') {
            $data['vat_number'] = $data['cr_number'] = $data['address'] = null;
        } else {
            $data['birth_date'] = $data['national_id'] = null;
            if (array_key_exists('address', $data)) {
                $data['address'] = NationalAddress::clean($data['address']);
            }
        }
        // الرصيد الافتتاحي: المبلغ + الجهة (عليه لنا = موجب، له علينا = سالب)
        if ($request->has('opening_amount')) {
            $amount = round((float) ($data['opening_amount'] ?? 0), 2);
            $data['opening_balance'] = ($data['opening_side'] ?? 'debit') === 'credit' ? -$amount : $amount;
            $data['opening_balance_on'] = $amount ? ($data['opening_balance_on'] ?? $party?->opening_balance_on?->toDateString() ?? now(config('app.display_timezone'))->toDateString()) : null;
        }
        unset($data['opening_amount'], $data['opening_side'], $data['custom']);
        if ($request->has('custom')) {
            $data['custom_fields'] = CustomField::merge($custom, $request->input('custom'), $party?->custom_fields);
        }
        if (! $data['is_customer'] && ! $data['is_supplier']) {
            $data['is_customer'] = true;
        }

        return $data;
    }

    /** الإضافة السريعة من نوافذ البيع والطلبات (TAS-3072): مفتوحة لمن يبيع أو يطلب الفواتير أو يشتري، لا لكل الأدوار */
    private function authorizeQuick(Request $request): void
    {
        $user = $request->user();
        abort_unless($user->canAction('parties.create') || collect(['sell', 'quote', 'return', 'request-invoice', 'purchase', 'request-purchase', 'collect', 'deliver'])->contains(fn ($p) => $user->can($p)), 403);
    }

    /** صفحة العملاء والموردين وإجراءاتها حسب سجل الصلاحيات، في الكونترولر أيضًا لا في الوسيط وحده (TAS-3072) */
    private function authorizePage(Request $request): void
    {
        abort_unless($request->user()->canRoute((string) $request->route()?->getName(), $request->method()), 403);
    }
}
