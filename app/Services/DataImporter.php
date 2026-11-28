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
            'sku' => ['رمز الصنف', ['الرمز', 'sku', 'code', 'كود', 'رقم الصنف', 'item code'], false, 'CH-20W'],
            'barcode' => ['الباركود', ['barcode', 'باركود', 'ean', 'upc', 'gtin'], false, '6281234567890'],
            'category' => ['التصنيف', ['category', 'الفئة', 'القسم', 'المجموعة'], false, 'إكسسوارات'],
            'brand' => ['الماركة', ['brand', 'العلامة التجارية', 'الماركه', 'manufacturer', 'الشركة المصنعة'], false, 'Anker'],
            'type' => ['النوع', ['type', 'نوع الصنف'], false, 'مخزني'],
            'unit' => ['الوحدة', ['unit', 'وحدة القياس', 'uom'], false, 'حبة'],
            'price' => ['سعر البيع', ['السعر', 'price', 'sale price', 'selling price', 'retail price', 'سعر'], true, '79'],
            'cost' => ['التكلفة', ['cost', 'سعر الشراء', 'سعر التكلفة', 'cost price', 'purchase price'], false, '45'],
            'tax' => ['الضريبة', ['tax', 'vat', 'نوع الضريبة', 'نسبة الضريبة', 'tax code'], false, '15'],
            'supplier' => ['المورد', ['supplier', 'vendor', 'المورد المفضل'], false, ''],
            'reorder_level' => ['حد الطلب', ['reorder level', 'min stock', 'الحد الأدنى', 'حد إعادة الطلب'], false, '5'],
            'quantity' => ['الكمية الافتتاحية', ['الكمية', 'quantity', 'qty', 'stock', 'الرصيد', 'on hand'], false, '20'],
            'is_active' => ['مفعّل', ['active', 'status', 'الحالة', 'is active'], false, 'نعم'],
        ],
        'customers' => [
            'name' => ['الاسم', ['اسم العميل', 'العميل', 'name', 'customer', 'customer name', 'full name'], true, 'محمد أحمد'],
            'code' => ['الرمز', ['رمز العميل', 'code', 'customer code', 'كود'], false, ''],
            'kind' => ['النوع', ['kind', 'type', 'فرد/شركة'], false, 'فرد'],
            'phone' => ['الجوال', ['رقم الجوال', 'الهاتف', 'phone', 'mobile', 'phone number', 'جوال'], false, '0551234567'],
            'email' => ['البريد', ['البريد الإلكتروني', 'email', 'e-mail', 'الايميل'], false, ''],
            'vat_number' => ['الرقم الضريبي', ['vat', 'vat number', 'tax number', 'الرقم الضريبى'], false, ''],
            'cr_number' => ['السجل التجاري', ['cr', 'cr number', 'رقم السجل', 'commercial registration'], false, ''],
            'national_id' => ['رقم الهوية', ['الهوية', 'national id', 'id number', 'الإقامة'], false, ''],
            'birth_date' => ['تاريخ الميلاد', ['birth date', 'birthday', 'dob', 'الميلاد'], false, '1990-05-14'],
            'city' => ['المدينة', ['city'], false, 'الرياض'],
            'district' => ['الحي', ['district', 'neighborhood'], false, 'العليا'],
            'street' => ['الشارع', ['street'], false, ''],
            'building' => ['رقم المبنى', ['building', 'building number', 'المبنى'], false, ''],
            'postal_code' => ['الرمز البريدي', ['postal code', 'zip', 'الرمز البريدى'], false, ''],
            'credit_limit' => ['حد الائتمان', ['credit limit', 'حد الآجل'], false, '0'],
            'payment_terms_days' => ['مدة السداد (يوم)', ['payment terms', 'مدة السداد', 'terms'], false, ''],
            'opening_balance' => ['الرصيد الافتتاحي (عليه لنا)', ['الرصيد الافتتاحي', 'opening balance', 'الرصيد', 'balance', 'المستحق'], false, '0'],
            'notes' => ['ملاحظات', ['notes', 'ملاحظة', 'remarks'], false, ''],
        ],
        'suppliers' => [
            'name' => ['الاسم', ['اسم المورد', 'المورد', 'name', 'supplier', 'supplier name', 'vendor'], true, 'شركة التوريدات المتحدة'],
            'code' => ['الرمز', ['رمز المورد', 'code', 'supplier code', 'كود'], false, ''],
            'kind' => ['النوع', ['kind', 'type', 'فرد/شركة'], false, 'شركة'],
            'phone' => ['الجوال', ['رقم الجوال', 'الهاتف', 'phone', 'mobile', 'phone number', 'جوال'], false, '0501234567'],
            'email' => ['البريد', ['البريد الإلكتروني', 'email', 'e-mail', 'الايميل'], false, ''],
            'vat_number' => ['الرقم الضريبي', ['vat', 'vat number', 'tax number', 'الرقم الضريبى'], false, '300000000000003'],
            'cr_number' => ['السجل التجاري', ['cr', 'cr number', 'رقم السجل', 'commercial registration'], false, '1010101010'],
            'iban' => ['الآيبان', ['iban', 'رقم الآيبان', 'الحساب البنكي'], false, ''],
            'city' => ['المدينة', ['city'], false, 'جدة'],
            'district' => ['الحي', ['district', 'neighborhood'], false, ''],
            'street' => ['الشارع', ['street'], false, ''],
            'building' => ['رقم المبنى', ['building', 'building number', 'المبنى'], false, ''],
            'postal_code' => ['الرمز البريدي', ['postal code', 'zip', 'الرمز البريدى'], false, ''],
            'payment_terms_days' => ['مدة السداد (يوم)', ['payment terms', 'مدة السداد', 'terms'], false, '30'],
            'opening_balance' => ['الرصيد الافتتاحي (له علينا)', ['الرصيد الافتتاحي', 'opening balance', 'الرصيد', 'balance', 'المستحق'], false, '0'],
            'notes' => ['ملاحظات', ['notes', 'ملاحظة', 'remarks'], false, ''],
        ],
    ];

    public const ACTIONS = ['create' => 'جديد', 'update' => 'تحديث', 'skip' => 'تجاهل', 'error' => 'خطأ'];

    public function __construct(private StockService $stock, private PartyAddressService $addresses) {}

    public const ENTITY = ['products' => 'product', 'customers' => 'customer', 'suppliers' => 'supplier'];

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
        $estId = $user->establishment_id;
        $location = $type === 'products'
            ? Location::whereIn('branch_id', $user->branchIds())->orderBy('branch_id')->orderBy('id')->value('id') : null;

        return DataImport::create([
            'establishment_id' => $estId, 'user_id' => $user->id, 'type' => $type,
            'number' => 'IMP-'.str_pad((string) (DataImport::where('establishment_id', $estId)->count() + 1), 5, '0', STR_PAD_LEFT),
            'file_name' => mb_substr($file->getClientOriginalName(), 0, 190),
            'headers' => $sheet['headers'], 'rows' => $sheet['rows'], 'total_rows' => count($sheet['rows']),
            'options' => ['mapping' => self::autoMap($type, $sheet['headers'], $estId), 'location_id' => $location],
        ]);
    }

    /** يربط كل عمود بالحقل اللي عنوانه أو اسمه البديل يطابقه (بعد توحيد الهمزات والتاء المربوطة والمسافات) */
    public static function autoMap(string $type, array $headers, ?int $estId = null): array
    {
        $norm = fn (string $s) => preg_replace(['/[أإآ]/u', '/ة/u', '/ى/u', '/[\s_\-\.\(\)\/:*]+/u'], ['ا', 'ه', 'ي', ''], mb_strtolower(trim($s)));
        $lookup = [];
        foreach (self::fields($type, $estId) as $key => [$label, $aliases]) {
            foreach ([$label, $key, ...$aliases] as $name) {
                $lookup[$norm($name)] ??= $key;
            }
        }
        $map = [];
        $used = [];
        foreach ($headers as $i => $h) {
            $key = $lookup[$norm((string) $h)] ?? null;
            if ($key && ! isset($used[$key])) {
                $map[$i] = $key;
                $used[$key] = true;
            }
        }

        return $map;
    }

    /** @return list<array{row:int, action:string, messages:list<string>, warnings:list<string>, label:string, key:?string, id:?int, data:array}> */
    public function analyze(DataImport $import): array
    {
        $fields = self::fields($import->type, $import->establishment_id);
        $map = array_filter($import->mapping(), fn ($f) => isset($fields[$f]));
        $cf = \App\Models\CustomField::for($import->establishment_id, self::ENTITY[$import->type])->keyBy('id');
        $ctx = $this->context($import);
        $seen = [];
        $out = [];
        foreach ($import->rows as $i => $cells) {
            $raw = [];
            foreach ($map as $col => $field) {
                $raw[$field] = trim((string) ($cells[$col] ?? ''));
            }
            $r = $import->type === 'products' ? $this->analyzeProduct($raw, $ctx, $import) : $this->analyzeParty($raw, $ctx, $import);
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
                    $id = DB::transaction(fn () => $import->type === 'products' ? $this->saveProduct($r, $import, $user) : $this->saveParty($r, $import));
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

    /** الأعمدة المطلوبة غير المربوطة — في وضع التحديث مسموح (الصف الجديد بدونها يطلع خطأ لوحده) */
    public function missingRequired(DataImport $import): array
    {
        if ($import->mode === 'upsert') {
            return [];
        }
        $mapped = array_flip($import->mapping());

        return collect(self::fields($import->type))->filter(fn ($f, $k) => $f[2] && ! isset($mapped[$k]))->map(fn ($f) => $f[0])->values()->all();
    }

    // ───────────── مساعدات القيم ─────────────

    public static function number(string $v): ?float
    {
        $v = strtr($v, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٫' => '.', '٬' => '', '،' => '']);
        $v = preg_replace('/[^\d.\-]/', '', str_replace(',', '', $v));

        return $v === '' || ! is_numeric($v) ? null : (float) $v;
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
        foreach (['Y-m-d', 'Y/m/d', 'd/m/Y', 'd-m-Y', 'd.m.Y', 'j/n/Y', 'Y-n-j'] as $f) {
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
                'products' => Product::withTemplates()->where('establishment_id', $estId)->get(['id', 'sku', 'name', 'has_variants'])->keyBy(fn ($p) => mb_strtolower($p->sku)),
                'barcodes' => DB::table('product_barcodes')->where('establishment_id', $estId)->pluck('product_id', 'barcode')
                    ->union(DB::table('product_units')->join('products', 'products.id', '=', 'product_units.product_id')->where('products.establishment_id', $estId)->whereNotNull('product_units.barcode')->pluck('product_units.product_id', 'product_units.barcode')),
                'categories' => Category::where('establishment_id', $estId)->get(['id', 'name'])->keyBy(fn ($c) => mb_strtolower(trim($c->name))),
                'taxes' => TaxRate::where('establishment_id', $estId)->where('is_active', true)->orderByDesc('is_default')->get(),
                'suppliers' => Party::where('establishment_id', $estId)->where('is_supplier', true)->get(['id', 'code', 'name']),
            ];
        }

        return ['parties' => Party::where('establishment_id', $estId)->get(['id', 'code', 'name', 'phone', 'vat_number', 'is_customer', 'is_supplier', 'kind', 'opening_balance'])];
    }

    // ───────────── الأصناف ─────────────

    private function analyzeProduct(array $raw, array $ctx, DataImport $import): array
    {
        $msg = $warn = $data = [];
        $name = $raw['name'] ?? '';
        $sku = trim($raw['sku'] ?? '');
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
            if (! preg_match('/^[\pL\pN_\-]{1,50}$/u', $sku)) {
                $msg[] = 'الرمز «'.$sku.'» يحتوي على رموز غير مسموحة (حروف وأرقام و- و_ فقط).';
            }
            $data['sku'] = $sku;
        }
        foreach (['price' => 'سعر البيع', 'cost' => 'التكلفة', 'reorder_level' => 'حد الطلب', 'quantity' => 'الكمية'] as $f => $label) {
            if (($raw[$f] ?? '') === '') {
                continue;
            }
            $n = self::number($raw[$f]);
            if ($n === null || $n < 0 || $n > 9999999) {
                $msg[] = $label.' «'.$raw[$f].'» ليس رقمًا صحيحًا.';
            } else {
                $data[$f] = $n;
            }
        }
        if (! $isUpdate && ! isset($data['price']) && ! in_array('سعر البيع «'.($raw['price'] ?? '').'» ليس رقمًا صحيحًا.', $msg, true)) {
            $msg[] = 'سعر البيع مطلوب.';
        }
        if (($raw['type'] ?? '') !== '') {
            $t = mb_strtolower($raw['type']);
            $data['type'] = match (true) {
                in_array($t, ['خدمة', 'خدمه', 'service', 'خدمي'], true) => 'service',
                in_array($t, ['مخزني', 'مخزنى', 'stock', 'منتج', 'product', 'سلعة', 'inventory'], true) => 'stock',
                default => null,
            };
            if (! $data['type']) {
                $msg[] = 'النوع «'.$raw['type'].'» غير معروف (مخزني أو خدمة).';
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
        if (($raw['brand'] ?? '') !== '') {
            $data['brand'] = mb_substr(trim($raw['brand']), 0, 100);
        }
        if (($raw['tax'] ?? '') !== '') {
            $t = strtoupper(trim(str_replace('%', '', $raw['tax'])));
            $rate = $ctx['taxes']->first(fn ($r) => $r->category === $t)
                ?? (is_numeric($t) ? $ctx['taxes']->first(fn ($r) => (float) $r->rate === (float) $t && in_array($r->category, $t > 0 ? ['S'] : ['Z', 'E', 'O'], true)) : null)
                ?? $ctx['taxes']->first(fn ($r) => mb_strtolower($r->name) === mb_strtolower(trim($raw['tax'])));
            $rate ? $data['tax_rate_id'] = $rate->id : $msg[] = 'الضريبة «'.$raw['tax'].'» غير معرّفة (اكتب 15 أو 0 أو S/Z/E/O أو اسم النوع من إعدادات الضرائب).';
        }
        if (($raw['supplier'] ?? '') !== '') {
            $s = trim($raw['supplier']);
            $sup = $ctx['suppliers']->first(fn ($p) => $p->code === $s) ?? $ctx['suppliers']->first(fn ($p) => mb_strtolower($p->name) === mb_strtolower($s));
            $sup ? $data['preferred_supplier_id'] = $sup->id : $warn[] = 'المورد «'.$s.'» غير مسجل — سيُضاف الصنف بدون مورد.';
        }
        if (($b = self::bool($raw['is_active'] ?? '')) !== null) {
            $data['is_active'] = $b;
        }
        // الباركود: ما يكون لصنف ثاني
        $free = [];
        foreach ($codes as $b) {
            if (! preg_match('/^[A-Za-z0-9_\-]{1,64}$/', $b)) {
                $msg[] = 'الباركود «'.$b.'» غير صالح.';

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

        return $base + ['action' => $msg ? 'error' : ($isUpdate ? 'update' : 'create'), 'messages' => $msg, 'warnings' => $warn, 'data' => $data, 'unique' => $unique];
    }

    private function saveProduct(array $r, DataImport $import, User $user): int
    {
        $d = $r['data'];
        $estId = $import->establishment_id;
        if (isset($d['category']) && ! is_int($d['category'])) {
            $d['category'] = Category::firstOrCreate(['establishment_id' => $estId, 'name' => $d['category']])->id;
        }
        $attrs = collect($d)->only(['name', 'name_en', 'sku', 'type', 'unit', 'price', 'cost', 'tax_rate_id', 'preferred_supplier_id', 'is_active'])->all();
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
        if (! empty($d['custom'])) {
            $product->update(['custom_fields' => array_replace($product->custom_fields ?? [], $d['custom'])]);
        }
        foreach ($d['barcodes'] ?? [] as $b) {
            $product->barcodes()->create(['barcode' => $b, 'establishment_id' => $estId, 'quantity' => 1]);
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
        $phone = '';
        if (($raw['phone'] ?? '') !== '') {
            $phone = self::digits($raw['phone']);
            $phone = preg_replace('/^(00966|966)/', '0', $phone);
            if (preg_match('/^5\d{8}$/', $phone)) {
                $phone = '0'.$phone;
            }
            if (! preg_match('/^05\d{8}$/', $phone)) {
                $msg[] = 'الجوال «'.$raw['phone'].'» يجب أن يكون رقمًا سعوديًا (05xxxxxxxx).';
            }
            $data['phone'] = $phone;
        }
        $vat = ($raw['vat_number'] ?? '') !== '' ? self::digits($raw['vat_number']) : '';
        $parties = $ctx['parties'];
        $existing = ($code !== '' ? $parties->first(fn ($p) => $p->code === $code) : null)
            ?? ($phone !== '' ? $parties->first(fn ($p) => $p->phone === $phone) : null)
            ?? ($vat !== '' ? $parties->first(fn ($p) => $p->vat_number === $vat) : null);
        $sameRole = $existing && ($supplier ? $existing->is_supplier : $existing->is_customer);
        $base = ['label' => $name ?: ($existing->name ?? ''), 'key' => $code ?: ($phone ?: ($vat ?: null)), 'id' => $existing?->id];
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
        if ($code !== '') {
            mb_strlen($code) > 30 ? $msg[] = 'الرمز أطول من 30 حرفًا.' : $data['code'] = $code;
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
        $data['address'] = $addr;
        $unique = array_merge($code !== '' ? ['code:'.$code] : [], $phone !== '' ? ['phone:'.$phone] : [], isset($data['vat_number']) ? ['vat:'.$vat] : []);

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
            $prefix = $supplier ? 'S-' : 'C-';
            if (empty($d['code'])) {
                $n = Party::where('establishment_id', $estId)->where('code', 'like', $prefix.'%')->count() + 1;
                do {
                    $d['code'] = $prefix.str_pad((string) $n++, 4, '0', STR_PAD_LEFT);
                } while (Party::where('establishment_id', $estId)->where('code', $d['code'])->exists());
            }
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
