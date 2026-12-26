<?php

namespace App\Services;

use App\Accounting\Ledger;
use App\Models\Category;
use App\Models\DataImport;
use App\Models\Location;
use App\Models\Party;
use App\Models\Product;
use App\Models\TaxRate;
use App\Models\User;
use App\Support\Spreadsheet;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * استيراد الأصناف والعملاء والموردين من ملف: رفع ← ربط الأعمدة تلقائيًا (بالعربي أو الإنجليزي) ← معاينة كل صف
 * (جديد/تحديث/تجاهل/خطأ) ← تنفيذ. الصف الغلط ما يوقف الباقي، والنتيجة محفوظة في سجل الاستيراد.
 * التحديث يغيّر الأعمدة المعبّاة فقط (الخلية الفاضية ما تمسح قيمة موجودة).
 */
class DataImporter
{
    /** الحقول: [العنوان، أسماء بديلة للأعمدة، مطلوب، مثال للقالب] */
    public const FIELDS = [
        'products' => [
            'name' => ['اسم الصنف', ['الاسم', 'اسم المنتج', 'المنتج', 'الصنف', 'name', 'product', 'product name', 'item'], true, 'شاحن سريع 20 واط'],
            'name_en' => ['الاسم بالإنجليزي', ['name en', 'english name', 'الاسم الانجليزي'], false, 'Fast Charger 20W'],
            'sku' => ['رمز الصنف', ['الرمز', 'sku', 'product sku', 'code', 'كود', 'رقم الصنف', 'item code'], false, 'CH-20W'],
            'barcode' => ['الباركود', ['barcode', 'باركود', 'ean', 'upc', 'gtin'], false, '6281234567890'],
            'category' => ['التصنيف', ['category', 'الفئة', 'القسم', 'المجموعة'], false, 'إكسسوارات'],
            // تصنيفات إضافية مفصولة بـ | (TAS-3751): يظهر الصنف فيها أيضًا
            'extra_categories' => ['تصنيفات إضافية', ['additional categories', 'extra categories', 'التصنيفات الإضافية'], false, ''],
            'brand' => ['الماركة', ['brand', 'العلامة التجارية', 'الماركه', 'manufacturer', 'الشركة المصنعة'], false, 'Anker'],
            'description' => ['الوصف', ['description', 'وصف', 'وصف الصنف', 'details'], false, ''],
            // روابط الصور مفصولة بـ | (TAS-3771): الأولى صورة الصنف والباقي المعرض، تُنزَّل في الخلفية
            'images' => ['روابط الصور', ['image', 'images', 'image url', 'image urls', 'image src', 'product images', 'صورة', 'الصورة', 'الصور', 'صور المنتج', 'رابط الصورة', 'روابط الصور'], false, 'https://example.com/1.jpg | https://example.com/2.jpg'],
            'type' => ['النوع', ['type', 'نوع الصنف'], false, 'مخزني'],
            'unit' => ['الوحدة', ['unit', 'وحدة القياس', 'uom'], false, 'حبة'],
            'price' => ['سعر البيع', ['السعر', 'price', 'sale price', 'selling price', 'retail price', 'سعر'], true, '79'],
            'wholesale_price' => ['سعر الجملة', ['wholesale price', 'wholesale', 'سعر الجمله'], false, '70'],
            // السعر قبل الخصم (TAS-3771): مشطوب في المتجر حين يكون أكبر من سعر البيع
            'compare_price' => ['السعر قبل الخصم', ['compare price', 'compare at price', 'compare-at price', 'regular price', 'original price', 'price before discount', 'السعر الأصلي', 'السعر الاصلي', 'السعر قبل التخفيض', 'السعر قبل الخصم'], false, '99'],
            'online_price' => ['سعر الأونلاين', ['online price', 'online', 'سعر الاونلاين', 'سعر المتجر الإلكتروني', 'سعر المتجر الالكتروني'], false, '85'],
            'cost' => ['التكلفة', ['cost', 'سعر الشراء', 'سعر التكلفة', 'cost price', 'purchase price'], false, '45'],
            'tax' => ['الضريبة', ['tax', 'vat', 'نوع الضريبة', 'نسبة الضريبة', 'tax code'], false, '15'],
            'supplier' => ['المورد', ['supplier', 'vendor', 'المورد المفضل'], false, ''],
            'weight' => ['الوزن (كجم)', ['weight', 'weight (kg)', 'الوزن', 'وزن المنتج', 'الوزن بالكيلو'], false, '0.5'], // وزن الشحن (TAS-3774)
            // الشحن الدولي (TAS-3759): رمز التنسيق من 6 إلى 12 رقمًا، وبلد المنشأ برمزه أو باسمه بالعربية أو الإنجليزية
            'hs_code' => ['رمز التنسيق الجمركي', ['hs code', 'hs_code', 'hscode', 'customs code', 'tariff code', 'رمز جمركي', 'الرمز الجمركي', 'البند الجمركي'], false, '851762'],
            'origin_country' => ['بلد المنشأ', ['origin', 'country of origin', 'origin country', 'origin_country', 'بلد الصنع', 'المنشأ'], false, 'CN'],
            'reorder_level' => ['حد الطلب', ['reorder level', 'min stock', 'الحد الأدنى', 'حد إعادة الطلب'], false, '5'],
            'quantity' => ['الكمية الافتتاحية', ['الكمية', 'quantity', 'qty', 'stock', 'الرصيد', 'on hand'], false, '20'],
            'is_active' => ['مفعّل', ['active', 'status', 'الحالة', 'is active'], false, 'نعم'],
            'is_sellable' => ['يُباع', ['sellable', 'يباع', 'قابل للبيع'], false, 'نعم'],
            'is_purchasable' => ['يُشترى', ['purchasable', 'يشترى', 'قابل للشراء'], false, 'نعم'],
            'is_weighed' => ['موزون', ['weighted', 'weighed', 'منتج موزون', 'بالوزن'], false, 'لا'],
            'track_batches' => ['الدفعات والصلاحية', ['tracked by batch', 'batches', 'دفعات'], false, 'لا'],
            'track_serials' => ['الرقم التسلسلي', ['tracked by serial', 'serials', 'imei', 'تسلسلي'], false, 'لا'],
            'stock_managed' => ['إدارة المخزون في النظام السابق', ['enable stock management', 'stock management', 'track stock'], false, 'نعم'],
        ],
        'customers' => [
            'name' => ['الاسم', ['اسم العميل', 'العميل', 'name', 'customer', 'customer name', 'full name'], true, 'محمد أحمد'],
            'code' => ['الرمز', ['code', 'كود'], false, ''],
            'legacy_code' => ['الرمز في النظام السابق', ['رمز العميل', 'customer code', 'الرمز السابق', 'old code', 'legacy code'], false, ''],
            'kind' => ['النوع', ['kind', 'type', 'فرد/شركة'], false, 'فرد'],
            'phone' => ['الجوال', ['رقم الجوال', 'الهاتف', 'phone', 'mobile', 'phone number', 'جوال', 'customer phone'], false, '0551234567'],
            'email' => ['البريد', ['البريد الإلكتروني', 'email', 'e-mail', 'الايميل', 'customer email'], false, ''],
            'gender' => ['الجنس', ['gender', 'sex', 'النوع الاجتماعي'], false, ''],
            'vat_number' => ['الرقم الضريبي', ['vat', 'vat number', 'tax number', 'الرقم الضريبى'], false, ''],
            'cr_number' => ['السجل التجاري', ['cr', 'cr number', 'رقم السجل', 'commercial registration', 'commercial register number'], false, ''],
            'national_id' => ['رقم الهوية', ['الهوية', 'national id', 'id number', 'الإقامة'], false, ''],
            'birth_date' => ['تاريخ الميلاد', ['birth date', 'birthday', 'dob', 'الميلاد'], false, '1990-05-14'],
            'city' => ['المدينة', ['city'], false, 'الرياض'],
            'district' => ['الحي', ['district', 'district name', 'neighborhood'], false, 'العليا'],
            'street' => ['الشارع', ['street', 'street name'], false, ''],
            'building' => ['رقم المبنى', ['building', 'building number', 'building no', 'المبنى'], false, ''],
            'postal_code' => ['الرمز البريدي', ['postal code', 'zip', 'zip code', 'الرمز البريدى'], false, ''],
            'additional_number' => ['الرقم الإضافي', ['additional number', 'additional no', 'الرقم الاضافي'], false, ''],
            'country' => ['الدولة', ['country', 'البلد'], false, 'SA'],
            'credit_limit' => ['حد الائتمان', ['credit limit', 'حد الآجل'], false, '0'],
            'payment_terms_days' => ['مدة السداد (يوم)', ['payment terms', 'مدة السداد', 'terms'], false, ''],
            'opening_balance' => ['الرصيد الافتتاحي (عليه لنا)', ['الرصيد الافتتاحي', 'opening balance', 'الرصيد', 'balance', 'المستحق', 'debit amount'], false, '0'],
            'notes' => ['ملاحظات', ['notes', 'note', 'ملاحظة', 'remarks'], false, ''],
        ],
        'suppliers' => [
            'name' => ['الاسم', ['اسم المورد', 'المورد', 'name', 'supplier', 'supplier name', 'vendor'], true, 'شركة التوريدات المتحدة'],
            'code' => ['الرمز', ['code', 'كود'], false, ''],
            'legacy_code' => ['الرمز في النظام السابق', ['رمز المورد', 'supplier code', 'الرمز السابق', 'old code', 'legacy code'], false, ''],
            'kind' => ['النوع', ['kind', 'type', 'فرد/شركة'], false, 'شركة'],
            'phone' => ['الجوال', ['رقم الجوال', 'الهاتف', 'phone', 'mobile', 'phone number', 'جوال', 'supplier phone'], false, '0501234567'],
            'email' => ['البريد', ['البريد الإلكتروني', 'email', 'e-mail', 'الايميل', 'supplier email'], false, ''],
            'vat_number' => ['الرقم الضريبي', ['vat', 'vat number', 'tax number', 'الرقم الضريبى'], false, '300000000000003'],
            'cr_number' => ['السجل التجاري', ['cr', 'cr number', 'رقم السجل', 'commercial registration', 'commercial register number'], false, '1010101010'],
            'iban' => ['الآيبان', ['iban', 'رقم الآيبان', 'الحساب البنكي'], false, ''],
            'city' => ['المدينة', ['city'], false, 'جدة'],
            'district' => ['الحي', ['district', 'district name', 'neighborhood'], false, ''],
            'street' => ['الشارع', ['street', 'street name'], false, ''],
            'building' => ['رقم المبنى', ['building', 'building number', 'building no', 'المبنى'], false, ''],
            'postal_code' => ['الرمز البريدي', ['postal code', 'zip', 'zip code', 'الرمز البريدى'], false, ''],
            'additional_number' => ['الرقم الإضافي', ['additional number', 'additional no', 'الرقم الاضافي'], false, ''],
            'country' => ['الدولة', ['country', 'البلد'], false, 'SA'],
            'payment_terms_days' => ['مدة السداد (يوم)', ['payment terms', 'مدة السداد', 'terms'], false, '30'],
            'opening_balance' => ['الرصيد الافتتاحي (له علينا)', ['الرصيد الافتتاحي', 'opening balance', 'الرصيد', 'balance', 'المستحق', 'credit amount'], false, '0'],
            'notes' => ['ملاحظات', ['notes', 'note', 'ملاحظة', 'remarks'], false, ''],
        ],
        'employees' => EmployeeImport::FIELDS,
    ];

    /** حقول تميّز كل صف ولا معنى لقيمة افتراضية لها */
    public const NO_DEFAULT = ['name', 'name_en', 'sku', 'barcode', 'code', 'legacy_code', 'phone', 'email', 'vat_number', 'cr_number', 'national_id', 'id_number', 'iban', 'passport_number', 'gosi_number', 'description', 'notes', 'birth_date', 'id_expiry', 'passport_expiry', 'work_permit_expiry', 'end_date'];

    private const YES_NO = ['نعم' => 'نعم', 'لا' => 'لا'];

    /**
     * الحقول التي يمكن إعطاؤها قيمة افتراضية: [الحقل => null (نص حر) أو خيارات [القيمة => العنوان]].
     * القيمة تملأ الخلايا الفارغة (أو العمود كله إن لم يُربط) قبل التحقق، فتمر بنفس قواعد الملف.
     */
    public static function defaultable(string $type, ?int $estId = null): array
    {
        $choices = [
            'type' => ['مخزني' => 'مخزني', 'يُحضَّر عندنا بمخزون' => 'يُحضَّر عندنا بمخزون', 'خدمة' => 'خدمة', 'يُحضَّر عند البيع' => 'يُحضَّر عند البيع'],
            'kind' => ['فرد' => 'فرد', 'شركة' => 'شركة'],
            'gender' => \App\Models\Employee::GENDERS,
            'nationality' => \App\Models\Employee::NATIONALITIES,
            'id_type' => \App\Models\Employee::ID_TYPES,
            'employment_type' => \App\Models\Employee::EMPLOYMENT_TYPES,
            'status' => \App\Models\Employee::STATUSES,
        ] + array_fill_keys(['is_active', 'is_sellable', 'is_purchasable', 'is_weighed', 'track_batches', 'track_serials', 'stock_managed'], self::YES_NO);
        $out = [];
        foreach (self::fields($type, $estId) as $key => $f) {
            if (! in_array($key, self::NO_DEFAULT, true)) {
                $out[$key] = $choices[$key] ?? null;
            }
        }

        return $out;
    }

    public const ACTIONS = ['create' => 'جديد', 'update' => 'تحديث', 'skip' => 'تجاهل', 'error' => 'خطأ'];

    public function __construct(private StockService $stock, private PartyAddressService $addresses) {}

    public const ENTITY = ['products' => 'product', 'customers' => 'customer', 'suppliers' => 'supplier', 'employees' => 'employee'];

    /** أعمدة المواقع في ملفات الأنظمة الأخرى: «4 Quantity» و«4 Retail Price»… (رقم الموقع ثم الحقل) */
    public const GROUP_FIELDS = [
        'quantity' => ['الكمية', ['quantity', 'qty']],
        'buy' => ['سعر الشراء', ['buy price', 'purchase price']],
        'retail' => ['سعر البيع', ['retail price', 'sale price']],
        'wholesale' => ['سعر الجملة', ['wholesale price']],
        'online' => ['سعر الأونلاين', ['online price']],
        'tax' => ['الضريبة', ['tax code']],
    ];

    /**
     * مجموعات أعمدة المواقع في الملف (للأصناف): [رمز الموقع في الملف => [الحقل => رقم العمود]].
     * المجموعة تحتاج عمودين على الأقل حتى لا يُفهم عمود عادي («Sale Price») على أنه موقع.
     *
     * @return array<string, array<string, int>>
     */
    public static function locationGroups(array $headers): array
    {
        $suffix = [];
        foreach (self::GROUP_FIELDS as $k => [, $names]) {
            foreach ($names as $n) {
                $suffix[$n] = $k;
            }
        }
        $pattern = '/^(.+?)[\s_\-]+('.implode('|', array_map('preg_quote', array_keys($suffix))).')$/iu';
        $groups = [];
        foreach ($headers as $i => $h) {
            if (preg_match($pattern, trim(preg_replace('/\s+/u', ' ', (string) $h)), $m)) {
                $groups[trim($m[1])][$suffix[mb_strtolower($m[2])]] ??= $i;
            }
        }

        return array_filter($groups, fn ($g) => count($g) >= 2);
    }

    /** الربط المبدئي لمجموعات المواقع: موقع رمزه أو اسمه مثل رمز الملف، وإلا بلا ربط */
    public static function autoGroupLocations(array $groups, $locations): array
    {
        $out = [];
        foreach (array_keys($groups) as $key) {
            $k = mb_strtolower((string) $key);
            $out[$key] = $locations->first(fn ($l) => mb_strtolower((string) $l->code) === $k || mb_strtolower($l->name) === $k)?->id;
        }

        return $out;
    }

    /** حقول النوع + الحقول الإضافية للمنشأة (المفتاح cf<رقم الحقل>) */
    public static function fields(string $type, ?int $estId = null): array
    {
        $base = self::FIELDS[$type] ?? throw new RuntimeException(__('نوع استيراد غير معروف.'));
        if (! $estId) {
            return $base;
        }

        return $base + \App\Models\CustomField::for($estId, self::ENTITY[$type])
            ->mapWithKeys(fn ($f) => ['cf'.$f->id => [$f->label, [], false, $f->type === 'select' ? ($f->options[0] ?? '') : '']])->all();
    }

    /** قالب فاضي بالعناوين وصف مثال */
    public static function template(string $type, ?int $estId = null): array
    {
        $fields = self::fields($type, $estId);

        return [array_column($fields, 0), [array_column($fields, 3)]];
    }

    public function upload(User $user, string $type, UploadedFile $file): DataImport
    {
        self::fields($type);
        $sheet = Spreadsheet::read($file->getRealPath(), $file->getClientOriginalName());

        return $this->fromRows($user, $type, $file->getClientOriginalName(), $sheet['headers'], $sheet['rows']);
    }

    /** استيراد من صفوف جاهزة (ملف، أو منتجات متجر خارجي مثل سلة، TAS-3771) بالمعاينة والتنفيذ نفسيهما */
    public function fromRows(User $user, string $type, string $name, array $headers, array $rows, string $mode = 'create'): DataImport
    {
        $estId = $user->establishment_id;
        $locations = $type === 'products' ? Location::whereIn('branch_id', $user->branchIds())->orderBy('branch_id')->orderBy('id')->get() : collect();
        $location = $locations->first()?->id;
        $groups = $type === 'products' ? self::locationGroups($headers) : [];

        return DataImport::create([
            'establishment_id' => $estId, 'user_id' => $user->id, 'type' => $type, 'mode' => $mode,
            'number' => 'IMP-'.str_pad((string) (DataImport::where('establishment_id', $estId)->count() + 1), 5, '0', STR_PAD_LEFT),
            'file_name' => mb_substr($name, 0, 190),
            'headers' => $headers, 'rows' => $rows, 'total_rows' => count($rows),
            'options' => ['mapping' => self::autoMap($type, $headers, $estId, $rows), 'location_id' => $location]
                + ($groups ? ['locations' => self::autoGroupLocations($groups, $locations)] : []),
        ]);
    }

    /** ربط خاص: العمود يُحفظ في ملاحظات السجل بصيغة «العمود: القيمة» */
    public const NOTE = '_note';

    /** أعمدة الترقيم التي لا معنى لحفظها */
    private const SERIAL_HEADERS = ['م', '#', 'no', 'n', 'ت', 'مسلسل', 'تسلسل', 'sn', 'serial'];

    /** توحيد العنوان للمقارنة: الهمزات والتاء المربوطة والألف المقصورة والمسافات و«ال» في أوله */
    public static function norm(string $s): string
    {
        $s = preg_replace(['/[أإآ]/u', '/ة/u', '/ى/u', '/[\s_\-\.\(\)\/:*\x{200E}\x{200F}\x{202A}-\x{202E}]+/u'], ['ا', 'ه', 'ي', ''], mb_strtolower(trim($s)));

        return preg_replace('/^ال(?=..)/u', '', $s);
    }

    /** هل تناسب قيم العمود الحقل؟ (نسبة القيم الصالحة، أو null إذا لم يكن للحقل فحص) */
    private static function fit(string $field, array $values): ?float
    {
        $test = match (true) {
            in_array($field, ['id_number', 'national_id'], true) => fn ($v) => (bool) preg_match('/^\d{10}$/', self::digits($v)),
            $field === 'iban' => fn ($v) => (bool) preg_match('/^SA\d{22}$/', strtoupper(preg_replace('/\s+/', '', $v))),
            $field === 'phone' => fn ($v) => (bool) preg_match('/^\d{9,14}$/', self::digits($v)),
            $field === 'email' => fn ($v) => (bool) filter_var(trim($v), FILTER_VALIDATE_EMAIL),
            str_ends_with($field, '_date') || str_ends_with($field, '_expiry') => fn ($v) => self::date($v) !== 'invalid',
            default => null,
        };
        if (! $test || ! $values) {
            return null;
        }

        return count(array_filter($values, $test)) / count($values);
    }

    /**
     * يربط كل عمود بالحقل الذي يطابق عنوانه أو اسمه البديل. إذا طابق أكثر من عمود حقلًا واحدًا يُختار
     * الأنسب محتوًى (هوية من 10 أرقام، آيبان صحيح، تواريخ)، والعمود الذي لا تناسب قيمه الحقل لا يُربط.
     * والأعمدة الباقية التي فيها بيانات تُحفظ في الملاحظات (إن كان للنوع ملاحظات).
     */
    public static function autoMap(string $type, array $headers, ?int $estId = null, array $rows = []): array
    {
        $fields = self::fields($type, $estId);
        $lookup = [];
        foreach ($fields as $key => [$label, $aliases]) {
            foreach ([$label, $key, ...$aliases] as $name) {
                $lookup[self::norm($name)] ??= $key;
            }
        }
        $grouped = $type === 'products' ? collect(self::locationGroups($headers))->flatten()->flip()->all() : [];
        $values = fn ($i) => array_values(array_filter(array_map(fn ($r) => trim((string) ($r[$i] ?? '')), array_slice($rows, 0, 200)), fn ($v) => $v !== ''));
        $candidates = [];
        foreach ($headers as $i => $h) {
            if (! isset($grouped[$i]) && ($key = $lookup[self::norm((string) $h)] ?? null)) {
                $candidates[$key][] = $i;
            }
        }
        $map = [];
        foreach ($candidates as $key => $cols) {
            $best = null;
            $bestScore = -1.0;
            foreach ($cols as $i) {
                $score = $rows ? self::fit($key, $values($i)) : null;
                if ($score !== null && $score < 0.5) {
                    continue; // عنوان مطابق لكن قيمه لا تناسب الحقل
                }
                // التعادل: العنوان الأطول أدق («حالة الموظف» قبل «الحالة»)
                $score = ($score ?? 1.0) + mb_strlen((string) $headers[$i]) / 1000;
                if ($score > $bestScore) {
                    [$best, $bestScore] = [$i, $score];
                }
            }
            if ($best !== null) {
                $map[$best] = $key;
            }
        }
        // حقول بلا عمود مطابق: عمود عنوانه عام («الرقم») وقيمه تناسب الحقل تمامًا
        foreach (['id_number' => ['رقم', 'هويه', 'اقامه']] as $key => $hints) {
            if (! isset($fields[$key]) || in_array($key, $map, true) || ! $rows) {
                continue;
            }
            foreach ($headers as $i => $h) {
                if (! isset($map[$i]) && ! isset($grouped[$i]) && in_array(self::norm((string) $h), $hints, true) && (self::fit($key, $values($i)) ?? 0) >= 0.8) {
                    $map[$i] = $key;
                    break;
                }
            }
        }
        if (isset($fields['notes']) && $rows) {
            foreach ($headers as $i => $h) {
                if (! isset($map[$i]) && ! isset($grouped[$i]) && ! in_array(self::norm((string) $h), self::SERIAL_HEADERS, true) && $values($i)) {
                    $map[$i] = self::NOTE;
                }
            }
        }
        ksort($map);

        return $map;
    }

    /** @return list<array{row:int, action:string, messages:list<string>, warnings:list<string>, label:string, key:?string, id:?int, data:array}> */
    public function analyze(DataImport $import): array
    {
        $fields = self::fields($import->type, $import->establishment_id);
        $map = array_filter($import->mapping(), fn ($f) => isset($fields[$f]));
        $noteCols = isset($fields['notes']) ? array_keys($import->mapping(), self::NOTE, true) : [];
        $cf = \App\Models\CustomField::for($import->establishment_id, self::ENTITY[$import->type])->keyBy('id');
        $ctx = $this->context($import);
        $defaults = array_intersect_key(array_filter($import->options['defaults'] ?? [], fn ($v) => trim((string) $v) !== ''), $fields);
        $seen = [];
        $out = [];
        foreach ($import->rows as $i => $cells) {
            $raw = [];
            foreach ($map as $col => $field) {
                $raw[$field] = trim((string) ($cells[$col] ?? ''));
            }
            foreach ($defaults as $field => $value) {
                if (($raw[$field] ?? '') === '') {
                    $raw[$field] = $value;
                }
            }
            // الأعمدة غير المربوطة بحقل: تُضاف إلى الملاحظات «العمود: القيمة»
            $extra = [];
            foreach ($noteCols as $col) {
                $v = trim(preg_replace('/\s+/u', ' ', (string) ($cells[$col] ?? '')));
                if ($v !== '') {
                    $extra[] = (trim((string) $import->headers[$col]) ?: __('عمود :n', ['n' => $col + 1])).': '.$v;
                }
            }
            if ($extra) {
                $raw['notes'] = trim(($raw['notes'] ?? '')."\n".implode("\n", $extra));
            }
            foreach ($ctx['groups'] ?? [] as $key => $cols) {
                foreach ($cols as $f => $col) {
                    $raw['_groups'][$key][$f] = trim((string) ($cells[$col] ?? ''));
                }
            }
            $r = match ($import->type) {
                'products' => $this->analyzeProduct($raw, $ctx, $import),
                'employees' => app(EmployeeImport::class)->analyze($raw, $ctx, $import),
                default => $this->analyzeParty($raw, $ctx, $import),
            };
            $r['row'] = $i + 2; // رقم الصف في الملف (بعد العناوين)
            if (in_array($r['action'], ['create', 'update'], true)) {
                $this->customValues($r, $raw, $cf);
            }
            // التكرار داخل نفس الملف
            foreach ($r['unique'] ?? [] as $u) {
                if (isset($seen[$u]) && $r['action'] !== 'error') {
                    $r['action'] = 'error';
                    $r['messages'][] = 'مكرر في الملف مع الصف '.$seen[$u].'.';
                }
                $seen[$u] ??= $r['row'];
            }
            unset($r['unique']);
            $out[] = $r;
        }

        return $out;
    }

    /** قيم الحقول الإضافية (الأعمدة cf<id>) بعد التحقق من نوعها */
    private function customValues(array &$r, array $raw, $cf): void
    {
        foreach ($raw as $key => $v) {
            if (! str_starts_with($key, 'cf') || $v === '' || ! ($f = $cf->get((int) substr($key, 2)))) {
                continue;
            }
            $value = match ($f->type) {
                'number' => self::number($v),
                'date' => ($d = self::date($v)) === 'invalid' ? null : $d,
                'checkbox' => self::bool($v) ?: null,
                'select' => collect($f->options ?? [])->first(fn ($o) => mb_strtolower($o) === mb_strtolower($v)),
                default => mb_substr($v, 0, 255),
            };
            if ($value === null && $f->type !== 'checkbox') {
                $r['messages'][] = 'قيمة «'.$f->label.'» غير صحيحة: «'.$v.'»'.($f->type === 'select' ? ' (الخيارات: '.implode('، ', $f->options ?? []).')' : '').'.';
                $r['action'] = 'error';
            } elseif ($value !== null) {
                $r['data']['custom'][$f->id] = $value;
            }
        }
    }

    public static function counts(array $rows): array
    {
        return array_merge(array_fill_keys(array_keys(self::ACTIONS), 0), array_count_values(array_column($rows, 'action')));
    }

    /** ينفّذ الصفوف السليمة (كل صف في معاملته) ويحفظ النتيجة في السجل */
    public function run(DataImport $import, User $user): DataImport
    {
        abort_if($import->status !== 'draft', 422, __('هذا الاستيراد منفّذ.'));
        $missing = $this->missingRequired($import);
        if ($missing) {
            throw ValidationException::withMessages(['mapping' => __('اربط الأعمدة المطلوبة: :fields.', ['fields' => implode('، ', $missing)])]);
        }
        $rows = $this->analyze($import);
        $results = [];
        $created = $updated = 0;
        foreach ($rows as $r) {
            if (in_array($r['action'], ['create', 'update'], true)) {
                try {
                    $id = DB::transaction(fn () => match ($import->type) {
                        'products' => $this->saveProduct($r, $import, $user),
                        'employees' => app(EmployeeImport::class)->save($r, $import),
                        default => $this->saveParty($r, $import),
                    });
                    $r['id'] = $id;
                    $r['action'] === 'create' ? $created++ : $updated++;
                } catch (\Throwable $e) {
                    $r['action'] = 'error';
                    $r['messages'][] = $e instanceof ValidationException ? collect($e->errors())->flatten()->first() : 'تعذّر الحفظ: '.mb_substr($e->getMessage(), 0, 150);
                    report($e);
                }
            }
            $results[] = collect($r)->only(['row', 'action', 'messages', 'warnings', 'label', 'key', 'id'])->all();
        }
        $import->forceFill([
            'status' => 'completed', 'results' => $results, 'completed_at' => now(),
            'created_count' => $created, 'updated_count' => $updated, 'skipped_count' => count($rows) - $created - $updated,
        ])->save();

        return $import;
    }

    /** القيم المجهولة في حقول الخيارات (الموظفون الآن) لشاشة «ربط القيم» */
    public function unknownValues(DataImport $import): array
    {
        return $import->type === 'employees' ? EmployeeImport::unknownValues($import, EmployeeImport::context($import)) : [];
    }

    /** الأعمدة المطلوبة غير المربوطة — في وضع التحديث مسموح (الصف الجديد بدونها يطلع خطأ لوحده) */
    public function missingRequired(DataImport $import): array
    {
        if ($import->mode === 'upsert') {
            return [];
        }
        $mapped = array_flip($import->mapping()) + array_filter($import->options['defaults'] ?? [], fn ($v) => trim((string) $v) !== '');
        // سعر البيع يُقرأ من أعمدة المواقع إن وُجدت
        if ($import->type === 'products' && collect(self::locationGroups($import->headers))->contains(fn ($g) => isset($g['retail']))) {
            $mapped['price'] = true;
        }

        return collect(self::fields($import->type))->filter(fn ($f, $k) => $f[2] && ! isset($mapped[$k]))->map(fn ($f) => $f[0])->values()->all();
    }

    /** ملاحظات عامة على الملف تظهر فوق المعاينة */
    public function notices(DataImport $import): array
    {
        $out = [];
        if ($import->type !== 'products') {
            return $out;
        }
        $col = array_search('stock_managed', $import->mapping(), true);
        $unmanaged = $col === false ? 0 : collect($import->rows)->filter(fn ($r) => self::bool((string) ($r[$col] ?? '')) === false)->count();
        if ($unmanaged) {
            $out[] = __(':n صنفًا بلا إدارة مخزون في النظام السابق تُضاف بـ«كمية غير محدودة»: تُباع في نقطة البيع والمتجر دون رصيد. لمتابعة رصيد أي منها ألغِ الخيار من نافذة الصنف ثم أدخل رصيده بالجرد أو المشتريات.', ['n' => $unmanaged]);
        }

        return $out;
    }

    // ───────────── مساعدات القيم ─────────────

    public static function number(string $v): ?float
    {
        $v = strtr($v, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٫' => '.', '٬' => '', '،' => '']);
        $v = preg_replace('/[^\d.\-]/', '', str_replace(',', '', $v));

        return $v === '' || ! is_numeric($v) ? null : (float) $v;
    }

    public static function digitsOf(string $v): string
    {
        return self::digits($v);
    }

    private static function digits(string $v): string
    {
        return preg_replace('/\D/', '', strtr($v, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']));
    }

    private static function bool(string $v): ?bool
    {
        $v = mb_strtolower(trim($v));
        if ($v === '') {
            return null;
        }

        return ! in_array($v, ['0', 'لا', 'no', 'false', 'غير مفعل', 'غير مفعّل', 'موقوف', 'inactive', 'n'], true);
    }

    /** تاريخ بصيغة 2024-05-14 أو 14/05/2024 أو رقم تاريخ إكسل */
    public static function date(string $v): ?string
    {
        $v = trim($v);
        if ($v === '') {
            return null;
        }
        if (is_numeric($v) && (float) $v > 1000 && (float) $v < 80000) {
            return Carbon::create(1899, 12, 30)->addDays((int) $v)->toDateString();
        }
        $v = preg_replace('/\s+00:00(:00)?$/', '', $v);
        foreach (['Y-m-d', 'Y/m/d', 'd/m/Y', 'd-m-Y', 'd.m.Y', 'j/n/Y', 'Y-n-j', 'Y/n/j'] as $f) {
            $d = rescue(fn () => Carbon::createFromFormat('!'.$f, $v), null, false);
            if ($d && $d->format($f) === $v) {
                return $d->toDateString();
            }
        }

        return 'invalid';
    }

    private function context(DataImport $import): array
    {
        $estId = $import->establishment_id;
        if ($import->type === 'products') {
            return [
                'products' => $all = Product::withTemplates()->where('establishment_id', $estId)->get(['id', 'public_id', 'sku', 'name', 'has_variants'])->keyBy(fn ($p) => mb_strtolower($p->sku)),
                // المطابقة بالاسم حين لا رمز في الملف (TAS-3771، منتجات سلة بلا SKU): الاسم الفريد فقط، والمكرر لا يُخمَّن
                'names' => $all->groupBy(fn ($p) => self::norm($p->name))->filter(fn ($g) => $g->count() === 1)->map->first(),
                'barcodes' => DB::table('product_barcodes')->where('establishment_id', $estId)->pluck('product_id', 'barcode')
                    ->union(DB::table('product_units')->join('products', 'products.id', '=', 'product_units.product_id')->where('products.establishment_id', $estId)->whereNotNull('product_units.barcode')->pluck('product_units.product_id', 'product_units.barcode')),
                'categories' => Category::where('establishment_id', $estId)->get(['id', 'public_id', 'name'])->keyBy(fn ($c) => mb_strtolower(trim($c->name))),
                'taxes' => TaxRate::where('establishment_id', $estId)->where('is_active', true)->orderByDesc('is_default')->get(),
                'suppliers' => Party::where('establishment_id', $estId)->where('is_supplier', true)->get(['id', 'public_id', 'code', 'name']),
                'groups' => self::locationGroups($import->headers),
                'group_locations' => $groupLocations = $this->groupLocations($import),
                // مواقع تحركت فيها كمية الصنف: لا تُستورد لها كمية عند التحديث (رصيدها يُعدَّل بالجرد)
                'moved' => $groupLocations ? DB::table('stock_movements')->whereIn('location_id', array_column($groupLocations, 'id'))
                    ->select('product_id', 'location_id')->distinct()->get()->map(fn ($m) => $m->product_id.':'.$m->location_id)->flip()->all() : [],
            ];
        }

        if ($import->type === 'employees') {
            return EmployeeImport::context($import);
        }

        return ['parties' => Party::where('establishment_id', $estId)->get(['id', 'public_id', 'code', 'legacy_code', 'name', 'phone', 'vat_number', 'is_customer', 'is_supplier', 'kind', 'opening_balance'])];
    }

    /** موقع كل مجموعة مربوطة وفرعه: [رمز الملف => [id, branch_id]] (مواقع المنشأة فقط) */
    private function groupLocations(DataImport $import): array
    {
        $ids = array_filter($import->options['locations'] ?? []);
        $branches = Location::whereIn('id', $ids)->whereHas('branch', fn ($b) => $b->where('establishment_id', $import->establishment_id))->pluck('branch_id', 'id');

        return collect($ids)->filter(fn ($id) => isset($branches[$id]))->map(fn ($id) => ['id' => (int) $id, 'branch_id' => (int) $branches[$id]])->all();
    }

    // ───────────── الأصناف ─────────────

    private function analyzeProduct(array $raw, array $ctx, DataImport $import): array
    {
        $msg = $warn = $data = [];
        $name = $raw['name'] ?? '';
        $sku = trim($raw['sku'] ?? '');
        // رموز الأنظمة الأخرى قد تحوي مسافات أو رموزًا: تُستبدل بشرطة بدل رفض الصنف
        $rawSku = $sku;
        if ($sku !== '' && ! preg_match('/^[\pL\pM\pN_\-]{1,50}$/u', $sku)) {
            $sku = mb_substr(trim(preg_replace('/[^\pL\pM\pN_\-]+/u', '-', $sku), '-'), 0, 50);
        }
        $codes = collect(preg_split('/[,|،;\s]+/u', $raw['barcode'] ?? '', -1, PREG_SPLIT_NO_EMPTY))->map(fn ($b) => trim($b))->unique()->values();
        // الصنف الموجود: بالرمز ثم بالباركود
        $existing = $sku !== '' ? $ctx['products']->get(mb_strtolower($sku)) : null;
        if (! $existing) {
            foreach ($codes as $b) {
                if ($pid = $ctx['barcodes'][$b] ?? null) {
                    $existing = $ctx['products']->first(fn ($p) => $p->id === (int) $pid);
                    break;
                }
            }
        }
        $byName = false;
        if (! $existing && $sku === '' && $name !== '' && ($existing = $ctx['names'][self::norm($name)] ?? null)) {
            $byName = true;
        }
        $isUpdate = (bool) $existing;
        $base = ['label' => $name ?: ($existing->name ?? ''), 'key' => $sku ?: ($codes->first() ?? null), 'id' => $existing?->id];
        if ($isUpdate && $import->mode !== 'upsert') {
            return $base + ['action' => 'skip', 'messages' => ['موجود مسبقًا ('.$existing->sku.') — اختر «تحديث الموجود» لتعديله.'], 'warnings' => [], 'data' => []];
        }
        if ($isUpdate && $existing->has_variants) {
            return $base + ['action' => 'skip', 'messages' => ['صنف بمتغيرات — عدّله من شاشة المتغيرات.'], 'warnings' => [], 'data' => []];
        }

        if ($name !== '') {
            $data['name'] = mb_substr($name, 0, 255);
        } elseif (! $isUpdate) {
            $msg[] = 'اسم الصنف مطلوب.';
        }
        if (($raw['name_en'] ?? '') !== '') {
            $data['name_en'] = mb_substr($raw['name_en'], 0, 255);
        }
        if ($sku !== '') {
            if ($sku !== $rawSku) {
                $warn[] = 'الرمز «'.$rawSku.'» فيه مسافات أو رموز غير مسموحة — يُحفظ «'.$sku.'».';
            }
            $data['sku'] = $sku;
        } elseif ($rawSku !== '') {
            $warn[] = 'الرمز «'.$rawSku.'» غير صالح — يُعطى الصنف رمزًا تلقائيًا.';
        }
        if (($raw['description'] ?? '') !== '') {
            $data['description'] = mb_substr($raw['description'], 0, 5000);
        }
        foreach (['price' => 'سعر البيع', 'wholesale_price' => 'سعر الجملة', 'online_price' => 'سعر الأونلاين', 'compare_price' => 'السعر قبل الخصم', 'cost' => 'التكلفة', 'weight' => 'الوزن', 'reorder_level' => 'حد الطلب', 'quantity' => 'الكمية'] as $f => $label) {
            if (($raw[$f] ?? '') === '') {
                continue;
            }
            $n = self::number($raw[$f]);
            if (($n === null || $n < 0 || $n > 9999999) && in_array($f, ['cost', 'wholesale_price', 'online_price', 'compare_price', 'weight', 'reorder_level'], true)) {
                $warn[] = $label.' «'.$raw[$f].'» ليس رقمًا صحيحًا — لم يُستورد.'; // حقل ثانوي: يُضاف الصنف بدونه
            } elseif ($n === null || $n < 0 || $n > 9999999) {
                $msg[] = $label.' «'.$raw[$f].'» ليس رقمًا صحيحًا.';
            } elseif ($f === 'weight' && ($n <= 0 || $n > 1000)) {
                $warn[] = $label.' «'.$raw[$f].'» خارج المدى (أكبر من 0 وحتى 1000 كجم) — لم يُستورد.';
            } else {
                $data[$f] = $f === 'weight' ? round($n, 3) : $n;
            }
        }
        if (($raw['hs_code'] ?? '') !== '') {
            if (\App\Shipping\HsCodes::valid($raw['hs_code'])) {
                $data['hs_code'] = \App\Shipping\HsCodes::normalize($raw['hs_code']);
            } else {
                $warn[] = 'رمز التنسيق الجمركي «'.$raw['hs_code'].'» ليس من 6 إلى 12 رقمًا — لم يُستورد.';
            }
        }
        if (($raw['origin_country'] ?? '') !== '') {
            if ($c = \App\Support\WorldCountries::resolve($raw['origin_country'])) {
                $data['origin_country'] = $c;
            } else {
                $warn[] = 'بلد المنشأ «'.$raw['origin_country'].'» غير معروف — لم يُستورد.';
            }
        }
        $groups = $raw['_groups'] ?? [];
        if ($groups) {
            $this->groupPrices($groups, $raw, $ctx, $data, $warn);
        }
        if (isset($data['compare_price'], $data['price']) && $data['compare_price'] > 0 && $data['compare_price'] <= $data['price']) {
            $warn[] = 'السعر قبل الخصم «'.$raw['compare_price'].'» ليس أكبر من سعر البيع — لن يظهر مشطوبًا.';
        }
        if (($raw['images'] ?? '') !== '') {
            $urls = collect(preg_split('/\s*[|\n]\s*|\s+(?=https?:)|,\s*(?=https?:)/u', trim($raw['images']), -1, PREG_SPLIT_NO_EMPTY))->map(fn ($u) => trim($u))->unique()->values();
            $bad = $urls->reject(fn ($u) => preg_match('~^https://[^\s]+$~i', $u));
            if ($bad->isNotEmpty()) {
                $warn[] = 'روابط صور غير صالحة (المقبول https فقط) لم تُستورد: '.$bad->take(2)->join('، ').($bad->count() > 2 ? '…' : '');
            }
            $urls = $urls->diff($bad)->take(1 + \App\Support\ProductImage::MAX_GALLERY)->values();
            if ($urls->isNotEmpty() && $existing?->image_path) {
                $warn[] = 'للصنف صورة — تُضاف الروابط إلى معرضه ولا تستبدلها.';
            }
            if ($urls->isNotEmpty()) {
                $data['images'] = $urls->all();
            }
        }
        if (! $isUpdate && ! isset($data['price']) && ! in_array('سعر البيع «'.($raw['price'] ?? '').'» ليس رقمًا صحيحًا.', $msg, true)) {
            $msg[] = 'سعر البيع مطلوب.';
        }
        if (($raw['type'] ?? '') !== '') {
            $t = mb_strtolower($raw['type']);
            $data['type'] = match (true) {
                in_array($t, ['خدمة', 'خدمه', 'service', 'خدمي'], true) => 'service',
                in_array(preg_replace('/[\x{064B}-\x{0652}]/u', '', $t), ['يحضر عند البيع', 'يحضر عندنا', 'محضر', 'made', 'prepared', 'made to order', 'made in-house'], true) => 'made',
                // «يُحضَّر عندنا بمخزون» (TAS-3602): مخزني in_house، وهو قبل «يُحضَّر عندنا» بلا مخزون
                in_array(preg_replace('/[\x{064B}-\x{0652}]/u', '', $t), ['يحضر عندنا بمخزون', 'يحضر عندنا · بمخزون', 'نحضره ونخزنه', 'انتاج', 'إنتاج', 'produced', 'made in-house · stocked', 'in-house', 'in house'], true) => 'produced',
                in_array($t, ['مخزني', 'مخزنى', 'stock', 'منتج', 'product', 'سلعة', 'inventory', 'simple', 'standard', 'بسيط'], true) => 'stock',
                default => null,
            };
            if (! $data['type']) {
                $msg[] = 'النوع «'.$raw['type'].'» غير معروف (مخزني أو خدمة).';
            }
            $data['in_house'] = $data['type'] === 'produced';
            if ($data['type'] === 'produced') {
                $data['type'] = 'stock';
            }
        }
        if (($raw['unit'] ?? '') !== '') {
            $data['unit'] = mb_substr(Product::UNIT_CODES[mb_strtolower($raw['unit'])] ?? $raw['unit'], 0, 20);
        }
        if (($raw['category'] ?? '') !== '') {
            $c = $ctx['categories']->get(mb_strtolower(trim($raw['category'])));
            $data['category'] = $c?->id ?? mb_substr(trim($raw['category']), 0, 100);
            if (! $c) {
                $warn[] = 'تصنيف جديد «'.trim($raw['category']).'» بينضاف.';
            }
        }
        if (($raw['extra_categories'] ?? '') !== '') {
            $data['extra_categories'] = collect(preg_split('/\s*[|،,]\s*/u', trim($raw['extra_categories'])))->filter()->take(20)
                ->map(fn ($n) => $ctx['categories']->get(mb_strtolower($n))?->id ?? mb_substr($n, 0, 100))->unique()->values()->all();
        }
        if (($raw['brand'] ?? '') !== '') {
            $data['brand'] = mb_substr(trim($raw['brand']), 0, 100);
        }
        if (($raw['tax'] ?? '') !== '') {
            $rate = $this->taxRate($raw['tax'], $ctx);
            $rate ? $data['tax_rate_id'] = $rate->id : $msg[] = 'الضريبة «'.$raw['tax'].'» غير معرّفة (اكتب 15 أو 0 أو S/Z/E/O أو رمز الإعفاء أو اسم النوع من إعدادات الضرائب).';
        } elseif ($groups && ($code = $this->mostCommon(collect($groups)->pluck('tax')->map(fn ($v) => trim((string) $v))->filter()))) {
            // ضريبة المواقع: الأكثر تكرارًا (الملف يكررها لكل موقع)
            ($rate = $this->taxRate($code, $ctx)) ? $data['tax_rate_id'] = $rate->id : $warn[] = 'رمز الضريبة «'.$code.'» غير معرّف — يُستخدم النوع الافتراضي.';
        }
        if (($raw['supplier'] ?? '') !== '') {
            $s = trim($raw['supplier']);
            $sup = $ctx['suppliers']->first(fn ($p) => $p->code === $s) ?? $ctx['suppliers']->first(fn ($p) => mb_strtolower($p->name) === mb_strtolower($s));
            $sup ? $data['preferred_supplier_id'] = $sup->id : $warn[] = 'المورد «'.$s.'» غير مسجل — سيُضاف الصنف بدون مورد.';
        }
        foreach (['is_active', 'is_sellable', 'is_purchasable', 'is_weighed', 'track_batches', 'track_serials'] as $f) {
            if (($b = self::bool($raw[$f] ?? '')) !== null) {
                $data[$f] = $b;
            }
        }
        // بلا إدارة مخزون في النظام السابق = «كمية غير محدودة» للجاهز (TAS-3771): يُباع دون رصيد
        if (($managed = self::bool($raw['stock_managed'] ?? '')) !== null) {
            $data['unlimited_stock'] = ! $managed;
        }
        // ما تصنعه المنشأة لا مورّد له ولا يُشترى (TAS-3602)
        if (($data['in_house'] ?? false) || ($data['type'] ?? null) === 'made') {
            if (isset($data['preferred_supplier_id'])) {
                $warn[] = 'الصنف يُحضَّر عندك فلا مورّد له — تُرك المورّد.';
            }
            unset($data['preferred_supplier_id']);
            $data['is_purchasable'] = false;
        }
        // الموزون يُباع بالكيلو
        if (($data['is_weighed'] ?? false) && ($raw['unit'] ?? '') === '' && ! $isUpdate) {
            $data['unit'] = 'كجم';
        }
        if (($data['type'] ?? 'stock') !== 'stock') {
            foreach (['is_weighed', 'track_batches', 'track_serials'] as $f) {
                unset($data[$f]);
            }
        }
        // الباركود: ما يكون لصنف ثاني
        $free = [];
        foreach ($codes as $b) {
            if (! preg_match('/^[A-Za-z0-9_\-]{1,64}$/', $b)) {
                $warn[] = 'الباركود «'.$b.'» غير صالح — لم يُستورد.';

                continue;
            }
            $owner = $ctx['barcodes'][$b] ?? null;
            $skuOwner = $ctx['products']->get(mb_strtolower($b));
            if (($owner && (int) $owner !== $existing?->id) || ($skuOwner && $skuOwner->id !== $existing?->id)) {
                $msg[] = 'الباركود «'.$b.'» مستخدم لصنف آخر.';
            } elseif (! $owner) {
                $free[] = $b;
            }
        }
        $data['barcodes'] = $free;
        // كميات المواقع المربوطة رصيدًا افتتاحيًا: للصنف الجديد، أو الموجود الذي لم تتحرك كميته في ذلك الموقع بعد
        foreach ($ctx['group_locations'] as $key => $loc) {
            $q = self::number($groups[$key]['quantity'] ?? '');
            if (! $q) {
                continue;
            }
            if ($q < 0 || $q > 9999999) {
                $warn[] = 'كمية الموقع «'.$key.'» ('.$groups[$key]['quantity'].') غير صالحة — لم تُستورد.';
            } elseif ($isUpdate && isset($ctx['moved'][$existing->id.':'.$loc['id']])) {
                $warn[] = 'للصنف حركات في الموقع المربوط بـ«'.$key.'» — رصيده يُعدَّل بالجرد لا بالاستيراد.';
            } elseif (($data['type'] ?? 'stock') === 'stock') {
                $data['stock'][$loc['id']] = ($data['stock'][$loc['id']] ?? 0) + $q;
            }
        }
        $warn = array_values(array_unique($warn));
        if (isset($data['quantity'])) {
            if ($isUpdate) {
                $warn[] = 'الكمية تنطبق على الأصناف الجديدة فقط — رصيد الأصناف الموجودة يُعدَّل بالجرد.';
                unset($data['quantity']);
            } elseif (($data['type'] ?? 'stock') === 'service') {
                unset($data['quantity']);
            } elseif (! ($import->options['location_id'] ?? null)) {
                $msg[] = 'حدد موقع المخزون للكمية الافتتاحية.';
            }
        }
        $unique = array_merge($sku !== '' ? ['sku:'.mb_strtolower($sku)] : [], $codes->map(fn ($b) => 'bc:'.$b)->all());

        if ($byName) {
            $warn[] = 'طوبق بالاسم مع الصنف الموجود ('.$existing->sku.') لأن الصف بلا رمز.';
        }

        return $base + ['action' => $msg ? 'error' : ($isUpdate ? 'update' : 'create'), 'messages' => $msg, 'warnings' => $warn, 'data' => $data, 'unique' => $unique];
    }

    /**
     * أسعار أعمدة المواقع: سعر البيع = الأكثر تكرارًا بين المواقع (ما لم يُربط عمود سعر عام)، وسعر الموقع المربوط
     * الذي يختلف عنه يصير سعرًا لفرعه. ومثله سعر الجملة وسعر الأونلاين، والتكلفة من سعر الشراء إذا لم تُذكر.
     */
    private function groupPrices(array $groups, array $raw, array $ctx, array &$data, array &$warn): void
    {
        $values = fn (string $f) => collect($groups)->map(fn ($g) => self::number((string) ($g[$f] ?? '')))->filter(fn ($n) => $n !== null && $n > 0 && $n <= 9999999);
        $has = fn (string $f) => collect($groups)->contains(fn ($g) => array_key_exists($f, $g));
        if (($raw['price'] ?? '') === '' && $has('retail')) {
            $data['price'] = (float) ($this->mostCommon($values('retail')) ?? 0);
            if (! $data['price']) {
                $warn[] = 'سعر البيع صفر في كل المواقع.';
            }
            $branch = [];
            foreach ($ctx['group_locations'] as $key => $loc) {
                $p = $values('retail')->get($key);
                if ($p && abs($p - $data['price']) > 0.004) {
                    $branch[$loc['branch_id']] ??= $p;
                }
            }
            if ($branch) {
                $data['branch_prices'] = $branch;
            }
        }
        if (($raw['wholesale_price'] ?? '') === '' && ($w = $this->mostCommon($values('wholesale')))) {
            $data['wholesale_price'] = (float) $w;
        }
        if (empty($data['cost']) && ($c = $this->mostCommon($values('buy')))) {
            $data['cost'] = (float) $c;
        }
        if (($raw['online_price'] ?? '') === '' && ($o = $this->mostCommon($values('online')))) {
            $data['online_price'] = (float) $o;
        }
    }

    /** القيمة الأكثر تكرارًا (عند التساوي: الأولى في الملف) */
    private function mostCommon($values): string|float|null
    {
        if ($values->isEmpty()) {
            return null;
        }
        $counts = $values->countBy(fn ($v) => (string) $v);
        $max = $counts->max();

        return $values->first(fn ($v) => $counts[(string) $v] === $max);
    }

    /** نوع الضريبة من: الفئة (S/Z/E/O)، أو النسبة، أو رمز الإعفاء (VATEX-SA-…)، أو اسم النوع */
    private function taxRate(string $value, array $ctx): ?TaxRate
    {
        $t = strtoupper(trim(str_replace('%', '', $value)));

        return $ctx['taxes']->first(fn ($r) => $r->category === $t)
            ?? (is_numeric($t) ? $ctx['taxes']->first(fn ($r) => (float) $r->rate === (float) $t && in_array($r->category, $t > 0 ? ['S'] : ['Z', 'E', 'O'], true)) : null)
            ?? $ctx['taxes']->first(fn ($r) => $r->exemption_code && strtoupper($r->exemption_code) === $t)
            ?? $ctx['taxes']->first(fn ($r) => mb_strtolower($r->name) === mb_strtolower(trim($value)));
    }

    private function saveProduct(array $r, DataImport $import, User $user): int
    {
        $d = $r['data'];
        $estId = $import->establishment_id;
        if (isset($d['category']) && ! is_int($d['category'])) {
            $d['category'] = Category::firstOrCreate(['establishment_id' => $estId, 'name' => $d['category']])->id;
        }
        $attrs = collect($d)->only(['name', 'name_en', 'description', 'sku', 'type', 'unit', 'price', 'compare_price', 'cost', 'weight', 'hs_code', 'origin_country', 'tax_rate_id', 'preferred_supplier_id', 'in_house', 'is_active', 'is_sellable', 'is_purchasable', 'is_weighed', 'track_batches', 'track_serials'])->all();
        if (! empty($d['branch_prices'])) {
            $attrs['branch_pricing'] = true;
        }
        if (isset($d['unlimited_stock'])) {
            $attrs['unlimited_stock'] = $d['unlimited_stock'] && ($d['type'] ?? 'stock') === 'stock' && empty($d['in_house']);
        }
        if (isset($d['brand'])) {
            $attrs['brand_id'] = \App\Models\Brand::resolve($estId, $d['brand']);
        }
        if (array_key_exists('category', $d)) {
            $attrs['category_id'] = $d['category'];
        }
        if ($r['action'] === 'update') {
            $product = Product::where('establishment_id', $estId)->findOrFail($r['id']);
            $product->update($attrs);
        } else {
            $attrs['sku'] ??= $this->nextSku($estId);
            $product = Product::create($attrs + ['establishment_id' => $estId, 'type' => 'stock', 'unit' => 'حبة', 'cost' => 0, 'is_active' => true]);
        }
        if (! empty($d['extra_categories'])) {
            $ids = array_map(fn ($c) => is_int($c) ? $c : Category::firstOrCreate(['establishment_id' => $estId, 'name' => $c])->id, $d['extra_categories']);
            $product->extraCategories()->sync(array_values(array_diff(array_unique($ids), [(int) $product->category_id])));
        }
        if (! empty($d['custom'])) {
            $product->update(['custom_fields' => array_replace($product->custom_fields ?? [], $d['custom'])]);
        }
        foreach ($d['barcodes'] ?? [] as $b) {
            $product->barcodes()->create(['barcode' => $b, 'establishment_id' => $estId, 'quantity' => 1]);
        }
        foreach ($d['branch_prices'] ?? [] as $branchId => $price) {
            $product->branchPrices()->updateOrCreate(['branch_id' => $branchId, 'product_unit_id' => null], ['price' => $price]);
        }
        if (isset($d['wholesale_price'])) {
            PriceLists::setWholesale($product, (float) $d['wholesale_price'] ?: null);
        }
        if (isset($d['online_price'])) {
            PriceLists::setOnline($product, (float) $d['online_price'] ?: null);
        }
        if (! empty($d['images'])) {
            \App\Jobs\ImportProductImages::dispatch($product->id, $d['images'])->afterCommit(); // بعد حفظ الصنف، فلا يبطئ الاستيراد
        }
        if ($product->type === 'stock') {
            foreach ($d['stock'] ?? [] as $locId => $qty) {
                $this->stock->move((int) $locId, $product, (float) $qty, 'manual_fill', $import, $user, (float) $product->cost);
            }
        }
        $loc = $import->options['location_id'] ?? null;
        if ($loc && $product->type === 'stock') {
            if (isset($d['reorder_level'])) {
                DB::table('stock_levels')->updateOrInsert(['location_id' => $loc, 'product_id' => $product->id], ['reorder_level' => $d['reorder_level'], 'updated_at' => now()]);
            }
            if ((float) ($d['quantity'] ?? 0) > 0) {
                $this->stock->move((int) $loc, $product, (float) $d['quantity'], 'manual_fill', $import, $user, (float) $product->cost);
            }
        }

        return $product->id;
    }

    private function nextSku(int $estId): string
    {
        $n = Product::withTemplates()->where('establishment_id', $estId)->count() + 1;
        do {
            $sku = 'P'.str_pad((string) $n++, 5, '0', STR_PAD_LEFT);
        } while (Product::withTemplates()->where('establishment_id', $estId)->where('sku', $sku)->exists());

        return $sku;
    }

    // ───────────── العملاء والموردين ─────────────

    private function analyzeParty(array $raw, array $ctx, DataImport $import): array
    {
        $supplier = $import->type === 'suppliers';
        $msg = $warn = $data = [];
        $name = $raw['name'] ?? '';
        $code = trim($raw['code'] ?? '');
        $legacy = mb_substr(trim($raw['legacy_code'] ?? ''), 0, 50);
        $phone = '';
        if (($raw['phone'] ?? '') !== '') {
            $phone = self::digits($raw['phone']);
            $phone = preg_replace('/^(00966|966)/', '0', $phone);
            if (preg_match('/^5\d{8}$/', $phone)) {
                $phone = '0'.$phone;
            }
            if (preg_match('/^05\d{8}$/', $phone)) {
                $data['phone'] = $phone;
            } else {
                $warn[] = 'الجوال «'.$raw['phone'].'» ليس رقمًا سعوديًا (05xxxxxxxx) — يُضاف بدون جوال.';
                $phone = '';
            }
        }
        $vat = ($raw['vat_number'] ?? '') !== '' ? self::digits($raw['vat_number']) : '';
        $parties = $ctx['parties'];
        $existing = ($code !== '' ? $parties->first(fn ($p) => $p->code === $code) : null)
            ?? ($legacy !== '' ? $parties->first(fn ($p) => $p->legacy_code === $legacy) : null)
            ?? ($phone !== '' ? $parties->first(fn ($p) => $p->phone === $phone) : null)
            ?? ($vat !== '' ? $parties->first(fn ($p) => $p->vat_number === $vat) : null);
        $sameRole = $existing && ($supplier ? $existing->is_supplier : $existing->is_customer);
        $base = ['label' => $name ?: ($existing->name ?? ''), 'key' => $code ?: ($legacy ?: ($phone ?: ($vat ?: null))), 'id' => $existing?->id];
        if ($sameRole && $import->mode !== 'upsert') {
            return $base + ['action' => 'skip', 'messages' => ['موجود مسبقًا ('.$existing->code.' · '.$existing->name.') — اختر «تحديث الموجود» لتعديله.'], 'warnings' => [], 'data' => []];
        }
        if ($existing && ! $sameRole) {
            $warn[] = '«'.$existing->name.'» مسجل '.($supplier ? 'كعميل' : 'كمورد').' — سيصبح '.($supplier ? 'موردًا' : 'عميلًا').' أيضًا.';
        }

        if ($name !== '') {
            $data['name'] = mb_substr($name, 0, 255);
        } elseif (! $existing) {
            $msg[] = 'الاسم مطلوب.';
        }
        // الرمز يولّده النظام: عمود «الرمز» للمطابقة مع الموجود فقط، ورمز النظام السابق يُحفظ للبحث
        if ($code !== '' && ! $existing) {
            $warn[] = 'الرمز «'.$code.'» لا يطابق طرفًا مسجلًا — يُولَّد رمز جديد تلقائيًا.';
        }
        if ($legacy !== '') {
            $data['legacy_code'] = $legacy;
        }
        if (($raw['kind'] ?? '') !== '') {
            $k = mb_strtolower($raw['kind']);
            $data['kind'] = match (true) {
                in_array($k, ['فرد', 'individual', 'person', 'شخص', 'افراد', 'أفراد'], true) => 'individual',
                in_array($k, ['شركة', 'شركه', 'company', 'مؤسسة', 'مؤسسه', 'business', 'منشأة', 'منشاة'], true) => 'company',
                default => null,
            };
            if (! $data['kind']) {
                $msg[] = 'النوع «'.$raw['kind'].'» غير معروف (فرد أو شركة).';
            }
        }
        $kind = $data['kind'] ?? ($existing?->kind ?? ($vat !== '' || ($raw['cr_number'] ?? '') !== '' || $supplier ? 'company' : 'individual'));
        $data['kind'] = $kind;
        if ($vat !== '') {
            if ($kind === 'individual') {
                $warn[] = 'الفرد ليس له رقم ضريبي — تم تجاهله.';
            } elseif (! preg_match('/^3\d{13}3$/', $vat)) {
                $msg[] = 'الرقم الضريبي «'.$raw['vat_number'].'» يجب أن يتكون من 15 رقمًا يبدأ وينتهي بـ 3.';
            } else {
                $data['vat_number'] = $vat;
            }
        } elseif ($kind === 'company' && ! $existing && ! $supplier) {
            $warn[] = 'شركة بدون رقم ضريبي — ستصدر فاتورتها مبسطة حتى تضيف الرقم.';
        }
        if (($raw['cr_number'] ?? '') !== '' && $kind === 'company') {
            $data['cr_number'] = mb_substr(self::digits($raw['cr_number']) ?: $raw['cr_number'], 0, 20);
        }
        if (($raw['email'] ?? '') !== '') {
            filter_var($raw['email'], FILTER_VALIDATE_EMAIL) ? $data['email'] = $raw['email'] : $msg[] = 'البريد «'.$raw['email'].'» غير صحيح.';
        }
        if (($raw['iban'] ?? '') !== '') {
            $iban = strtoupper(preg_replace('/\s+/', '', $raw['iban']));
            preg_match('/^SA\d{22}$/', $iban) ? $data['iban'] = $iban : $msg[] = 'يجب أن يبدأ الآيبان بـ SA ويليه 22 رقمًا.';
        }
        if (! $supplier && ($raw['gender'] ?? '') !== '' && $kind === 'individual') {
            $g = mb_strtolower(trim($raw['gender']));
            $data['gender'] = match (true) {
                in_array($g, ['male', 'm', 'ذكر', 'رجل'], true) => 'male',
                in_array($g, ['female', 'f', 'أنثى', 'انثى', 'امرأة'], true) => 'female',
                default => null,
            };
            if (! $data['gender']) {
                unset($data['gender']);
                $warn[] = 'الجنس «'.$raw['gender'].'» غير معروف (ذكر أو أنثى) — لم يُستورد.';
            }
        }
        // أنظمة أخرى تصدّر الخانة الفارغة أصفارًا (0 أو 0000000000)
        foreach (['national_id', 'postal_code', 'additional_number'] as $f) {
            if (isset($raw[$f]) && preg_match('/^0+$/', self::digits($raw[$f])) && trim($raw[$f], " 0\t") === '') {
                $raw[$f] = '';
            }
        }
        if (($raw['national_id'] ?? '') !== '' && $kind === 'individual') {
            $id = self::digits($raw['national_id']);
            preg_match('/^[12]\d{9}$/', $id) ? $data['national_id'] = $id : $msg[] = 'رقم الهوية «'.$raw['national_id'].'» 10 أرقام يبدأ بـ 1 أو 2.';
        }
        if (($raw['birth_date'] ?? '') !== '' && $kind === 'individual') {
            $d = self::date($raw['birth_date']);
            $d === 'invalid' || $d >= now()->toDateString() ? $msg[] = 'تاريخ الميلاد «'.$raw['birth_date'].'» غير صحيح (مثال 1990-05-14).' : $data['birth_date'] = $d;
        }
        foreach (['credit_limit' => 'حد الائتمان', 'payment_terms_days' => 'مدة السداد', 'opening_balance' => 'الرصيد الافتتاحي'] as $f => $label) {
            if (($raw[$f] ?? '') === '') {
                continue;
            }
            $n = self::number($raw[$f]);
            $ok = $n !== null && ($f === 'opening_balance' ? abs($n) <= 99999999 : $n >= 0) && ($f !== 'payment_terms_days' || $n <= 365);
            $ok ? $data[$f] = $f === 'payment_terms_days' ? (int) $n : round($n, 2) : $msg[] = $label.' «'.$raw[$f].'» ليس رقمًا صحيحًا.';
        }
        if (isset($data['opening_balance'])) {
            // العميل: موجب = عليه لنا. المورد: موجب = له علينا (رصيده سالب)
            $data['opening_balance'] = $supplier ? -$data['opening_balance'] : $data['opening_balance'];
        }
        if (($raw['notes'] ?? '') !== '') {
            $data['notes'] = mb_substr($raw['notes'], 0, 1000);
        }
        $addr = [];
        foreach (['city' => 100, 'district' => 100, 'street' => 150, 'building' => 20] as $f => $max) {
            if (($raw[$f] ?? '') !== '') {
                $addr[$f] = mb_substr($raw[$f], 0, $max);
            }
        }
        if (($raw['postal_code'] ?? '') !== '') {
            preg_match('/^\d{5}$/', $pc = self::digits($raw['postal_code'])) ? $addr['postal_code'] = $pc : $msg[] = 'الرمز البريدي 5 أرقام.';
        }
        if (($raw['additional_number'] ?? '') !== '') {
            preg_match('/^\d{4}$/', $an = self::digits($raw['additional_number'])) ? $addr['additional_number'] = $an : $warn[] = 'الرقم الإضافي «'.$raw['additional_number'].'» 4 أرقام — لم يُستورد.';
        }
        if (($raw['country'] ?? '') !== '' && ! in_array(mb_strtolower(trim($raw['country'])), ['sa', 'ksa', 'sau', 'saudi arabia', 'السعودية', 'المملكة العربية السعودية'], true)) {
            $warn[] = 'الدولة «'.$raw['country'].'» — العناوين تُحفظ على أنها داخل السعودية.';
        }
        $data['address'] = $addr;
        $unique = array_merge($code !== '' ? ['code:'.$code] : [], $legacy !== '' ? ['legacy:'.$legacy] : [], $phone !== '' ? ['phone:'.$phone] : [], isset($data['vat_number']) ? ['vat:'.$vat] : []);

        return $base + ['action' => $msg ? 'error' : ($existing ? 'update' : 'create'), 'messages' => $msg, 'warnings' => $warn, 'data' => $data, 'unique' => $unique];
    }

    private function saveParty(array $r, DataImport $import): int
    {
        $supplier = $import->type === 'suppliers';
        $d = $r['data'];
        $addr = $d['address'] ?? [];
        $custom = $d['custom'] ?? [];
        unset($d['address'], $d['custom']);
        $estId = $import->establishment_id;
        $role = $supplier ? 'is_supplier' : 'is_customer';
        if ($d['kind'] === 'individual') {
            $d['vat_number'] = $d['cr_number'] = null;
        } else {
            unset($d['birth_date'], $d['national_id']);
        }
        if ($r['action'] === 'update') {
            $party = Party::where('establishment_id', $estId)->findOrFail($r['id']);
            if ($d['kind'] === 'individual' && ! array_key_exists('vat_number', $r['data'])) {
                unset($d['vat_number'], $d['cr_number']);
            }
            $delta = array_key_exists('opening_balance', $d) ? round($d['opening_balance'] - (float) $party->opening_balance, 2) : 0;
            if (array_key_exists('opening_balance', $d)) {
                $d['opening_balance_on'] = $d['opening_balance'] ? ($party->opening_balance_on?->toDateString() ?? now(config('app.display_timezone'))->toDateString()) : null;
            }
            $party->update($d + [$role => true]);
            if ($delta) {
                $party->increment('balance', $delta);
            }
        } else {
            $opening = (float) ($d['opening_balance'] ?? 0);
            $party = Party::create($d + [
                'establishment_id' => $estId, 'is_customer' => ! $supplier, 'is_supplier' => $supplier, 'credit_limit' => 0,
                'balance' => $opening, 'opening_balance_on' => $opening ? now(config('app.display_timezone'))->toDateString() : null,
            ]);
            $delta = $opening;
        }
        if ($custom) {
            $party->update(['custom_fields' => array_replace($party->custom_fields ?? [], $custom)]);
        }
        if ($addr) {
            if ($party->kind === 'company') {
                $party->update(['address' => array_merge($party->address ?? [], $addr)]);
            }
            $this->addresses->savePrimary($party, $supplier ? 'branch' : 'address', $addr);
        }
        if ($delta) {
            Ledger::queue($party);
        }

        return $party->id;
    }
}
