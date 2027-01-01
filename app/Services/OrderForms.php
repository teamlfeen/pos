<?php

namespace App\Services;

use App\Models\Establishment;
use App\Models\Product;
use Carbon\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * نموذج الطلب لكل منتج (TAS-2924) في products.order_form:
 * - fields: حقول يملؤها العميل {key, type, label, label_en, required, placeholder(_en), help(_en), options[{key, label, label_en, price}], min, max, show_if{field, values[]}}
 * - addons: خدمات إضافية مسعّرة {key, name, name_en, description(_en), pricing fixed|unit|percent, price, max_qty, unit, unit_en}
 * - settings: {lead_days, rush{on, percent, days}, free_revisions, delivery, related[], button, button_en}
 * المفاتيح نصوص ثابتة (لا أرقام سجلات)، فتبقى شروط الإظهار والمرفقات صحيحة بعد التعديل أو التراجع.
 * الأسعار بأساس أسعار المنتج نفسه (شاملة الضريبة أو قبلها حسب المنشأة)، والسيرفر وحده يحسبها (resolve) ويضيفها إلى سعر الوحدة.
 */
class OrderForms
{
    public const TYPES = ['text' => 'نص قصير', 'textarea' => 'نص طويل', 'select' => 'قائمة اختيار', 'multi' => 'اختيار متعدد', 'datetime' => 'تاريخ ووقت', 'date' => 'تاريخ', 'number' => 'رقم', 'file' => 'رفع ملفات وصور'];

    public const CHOICE = ['select', 'multi'];

    public const PRICING = ['fixed' => 'سعر ثابت', 'unit' => 'سعر لكل وحدة', 'percent' => 'نسبة من سعر المنتج'];

    public const DELIVERY = ['digital' => 'تسليم رقمي (ملفات)', 'online' => 'جلسة عن بُعد', 'pickup' => 'استلام من المتجر', 'delivery' => 'توصيل', 'onsite' => 'في موقع العميل'];

    public const MAX_FIELDS = 30;

    public const MAX_OPTIONS = 30;

    public const MAX_ADDONS = 20;

    public const MAX_RELATED = 8;

    public const MAX_FILES = 10;

    public const FILE_KB = 10240;

    public const FILE_MIMES = 'jpg,jpeg,png,webp,gif,heic,pdf,doc,docx,xls,xlsx,ppt,pptx,txt,csv,zip';

    /** النموذج بشكله الكامل (المتغير يرث نموذج المنتج الأب) */
    public static function of(Product $product): array
    {
        $form = $product->order_form;
        if (! $form && $product->parent_id) {
            $form = ($product->relationLoaded('parent') ? $product->parent : $product->parent()->first())?->order_form;
        }

        return self::shape($form);
    }

    public static function shape(?array $form): array
    {
        $s = (array) ($form['settings'] ?? []);

        return ['fields' => array_values((array) ($form['fields'] ?? [])), 'addons' => array_values((array) ($form['addons'] ?? [])),
            'settings' => ['lead_days' => $s['lead_days'] ?? null, 'rush' => ['on' => (bool) ($s['rush']['on'] ?? false), 'percent' => (float) ($s['rush']['percent'] ?? 0), 'days' => $s['rush']['days'] ?? null],
                'free_revisions' => $s['free_revisions'] ?? null, 'delivery' => $s['delivery'] ?? null, 'related' => array_values((array) ($s['related'] ?? [])),
                'button' => $s['button'] ?? null, 'button_en' => $s['button_en'] ?? null]];
    }

    /** للنموذج ما يختاره العميل (حقول أو خدمات أو طلب مستعجل) */
    public static function active(array $form): bool
    {
        return $form['fields'] || $form['addons'] || $form['settings']['rush']['on'];
    }

    /** فيه حقل إلزامي ظاهر دائمًا: لا يُضاف من بطاقة القائمة مباشرة */
    public static function needsInput(array $form): bool
    {
        return collect($form['fields'])->contains(fn ($f) => ! empty($f['required']) && empty($f['show_if']));
    }

    /** لا شيء في النموذج إطلاقًا (فيُحفظ null) */
    public static function isEmpty(array $form): bool
    {
        $s = $form['settings'];

        return ! self::active($form) && $s['lead_days'] === null && $s['free_revisions'] === null && ! $s['delivery'] && ! $s['related'] && blank($s['button']) && blank($s['button_en']);
    }

    // ───────────── ما يكتبه التاجر ─────────────

    /**
     * يطبع النموذج الذي يرسله التاجر (لوحة التحكم أو المساعد الذكي) ويتحقق منه، ويولّد مفاتيح للجديد.
     * المنتجات المرتبطة تُقبل من منشأة التاجر فقط.
     */
    public static function normalize(array $raw, int $establishmentId, ?int $selfId = null): ?array
    {
        $err = fn (string $k, string $m) => throw ValidationException::withMessages([$k => $m]);
        $str = fn ($v, int $max) => mb_substr(trim(strip_tags((string) ($v ?? ''))), 0, $max) ?: null;
        $num = fn ($v) => $v === null || $v === '' ? null : (is_numeric($v) ? (float) $v : null);

        $fields = array_values(array_filter((array) ($raw['fields'] ?? []), 'is_array'));
        if (count($fields) > self::MAX_FIELDS) {
            $err('fields', __('الحد :n حقلًا في نموذج الطلب.', ['n' => self::MAX_FIELDS]));
        }
        $keys = [];
        $out = [];
        foreach ($fields as $i => $f) {
            $label = $str($f['label'] ?? null, 120) ?? $err("fields.$i.label", __('اكتب اسم الحقل رقم :n.', ['n' => $i + 1]));
            $type = (string) ($f['type'] ?? 'text');
            if (! isset(self::TYPES[$type])) {
                $err("fields.$i.type", __('نوع الحقل «:name» غير صحيح.', ['name' => $label]));
            }
            $key = self::key($f['key'] ?? null, $keys);
            $row = ['key' => $key, 'type' => $type, 'label' => $label, 'label_en' => $str($f['label_en'] ?? null, 120), 'required' => filter_var($f['required'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'placeholder' => $str($f['placeholder'] ?? null, 120), 'placeholder_en' => $str($f['placeholder_en'] ?? null, 120),
                'help' => $str($f['help'] ?? null, 300), 'help_en' => $str($f['help_en'] ?? null, 300)];
            if (in_array($type, self::CHOICE, true)) {
                $opts = array_values(array_filter((array) ($f['options'] ?? []), fn ($o) => is_array($o) && filled($o['label'] ?? null)));
                if (! $opts) {
                    $err("fields.$i.options", __('أضف خيارًا واحدًا على الأقل للحقل «:name».', ['name' => $label]));
                }
                if (count($opts) > self::MAX_OPTIONS) {
                    $err("fields.$i.options", __('الحد :n خيارًا في الحقل «:name».', ['n' => self::MAX_OPTIONS, 'name' => $label]));
                }
                $okeys = [];
                $row['options'] = array_map(function ($o) use ($str, $num, &$okeys, $err, $i, $label) {
                    $price = $num($o['price'] ?? 0) ?? 0.0;
                    if ($price < 0 || $price > 100000) {
                        $err("fields.$i.options", __('سعر خيار في «:name» غير صحيح.', ['name' => $label]));
                    }

                    return ['key' => self::key($o['key'] ?? null, $okeys), 'label' => $str($o['label'], 120), 'label_en' => $str($o['label_en'] ?? null, 120), 'price' => round($price, 2)];
                }, $opts);
            }
            if ($type === 'number' || $type === 'file') {
                $min = $num($f['min'] ?? null);
                $max = $num($f['max'] ?? null);
                if ($type === 'file') {
                    $max = (int) min(self::MAX_FILES, max(1, $max ?? 5));
                    $min = null;
                }
                if ($min !== null && $max !== null && $min > $max) {
                    $err("fields.$i.min", __('أقل قيمة في «:name» أكبر من أعلى قيمة.', ['name' => $label]));
                }
                $row += ['min' => $min, 'max' => $max];
            }
            $row['show_if'] = is_array($f['show_if'] ?? null) && filled($f['show_if']['field'] ?? null) ? ['field' => (string) $f['show_if']['field'], 'values' => array_values(array_map('strval', (array) ($f['show_if']['values'] ?? [])))] : null;
            $out[] = $row;
        }
        // شرط الإظهار: على حقل اختيار قبله وبخيارات موجودة فيه، وإلا يُحذف الشرط
        foreach ($out as $i => &$row) {
            if (! $row['show_if']) {
                continue;
            }
            $src = collect(array_slice($out, 0, $i))->firstWhere('key', $row['show_if']['field']);
            $values = $src && in_array($src['type'], self::CHOICE, true) ? array_values(array_intersect($row['show_if']['values'], array_column($src['options'], 'key'))) : [];
            $row['show_if'] = $values ? ['field' => $src['key'], 'values' => $values] : null;
        }
        unset($row);

        $addons = array_values(array_filter((array) ($raw['addons'] ?? []), 'is_array'));
        if (count($addons) > self::MAX_ADDONS) {
            $err('addons', __('الحد :n خدمة إضافية للمنتج.', ['n' => self::MAX_ADDONS]));
        }
        $akeys = [];
        $outAddons = [];
        foreach ($addons as $i => $a) {
            $name = $str($a['name'] ?? null, 120) ?? $err("addons.$i.name", __('اكتب اسم الخدمة الإضافية رقم :n.', ['n' => $i + 1]));
            $pricing = (string) ($a['pricing'] ?? 'fixed');
            if (! isset(self::PRICING[$pricing])) {
                $err("addons.$i.pricing", __('طريقة تسعير «:name» غير صحيحة.', ['name' => $name]));
            }
            $price = $num($a['price'] ?? 0) ?? -1;
            if ($price < 0 || $price > ($pricing === 'percent' ? 500 : 100000)) {
                $err("addons.$i.price", $pricing === 'percent' ? __('نسبة «:name» من 0 إلى 500٪.', ['name' => $name]) : __('سعر «:name» غير صحيح.', ['name' => $name]));
            }
            $outAddons[] = ['key' => self::key($a['key'] ?? null, $akeys), 'name' => $name, 'name_en' => $str($a['name_en'] ?? null, 120),
                'description' => $str($a['description'] ?? null, 300), 'description_en' => $str($a['description_en'] ?? null, 300),
                'pricing' => $pricing, 'price' => round($price, 2),
                'max_qty' => $pricing === 'unit' ? (int) min(999, max(1, (int) ($a['max_qty'] ?? 10))) : 1,
                'unit' => $pricing === 'unit' ? $str($a['unit'] ?? null, 30) : null, 'unit_en' => $pricing === 'unit' ? $str($a['unit_en'] ?? null, 30) : null];
        }

        $s = (array) ($raw['settings'] ?? []);
        $int = function ($v, int $max, string $k, string $label) use ($err) {
            if ($v === null || $v === '') {
                return null;
            }
            if (! is_numeric($v) || (int) $v < 0 || (int) $v > $max) {
                $err($k, __(':field من 0 إلى :max.', ['field' => $label, 'max' => $max]));
            }

            return (int) $v;
        };
        $rush = (array) ($s['rush'] ?? []);
        $rushOn = filter_var($rush['on'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $rushPct = $num($rush['percent'] ?? null) ?? 0.0;
        if ($rushOn && ($rushPct < 0 || $rushPct > 500)) {
            $err('settings.rush.percent', __('زيادة الطلب المستعجل من 0 إلى 500٪.'));
        }
        $delivery = filled($s['delivery'] ?? null) ? (string) $s['delivery'] : null;
        if ($delivery && ! isset(self::DELIVERY[$delivery])) {
            $err('settings.delivery', __('نوع التسليم غير صحيح.'));
        }
        $related = array_values(array_unique(array_filter(array_map('intval', (array) ($s['related'] ?? [])), fn ($id) => $id > 0 && $id !== $selfId)));
        $related = $related ? Product::where('establishment_id', $establishmentId)->whereIn('id', $related)->whereNull('parent_id')->pluck('id')->sortBy(fn ($id) => array_search($id, $related, true))->values()->take(self::MAX_RELATED)->all() : [];

        $form = ['fields' => $out, 'addons' => $outAddons, 'settings' => [
            'lead_days' => $int($s['lead_days'] ?? null, 365, 'settings.lead_days', __('مدة التنفيذ')),
            'rush' => ['on' => $rushOn, 'percent' => round($rushPct, 2), 'days' => $rushOn ? $int($rush['days'] ?? null, 365, 'settings.rush.days', __('مدة التنفيذ المستعجل')) : null],
            'free_revisions' => $int($s['free_revisions'] ?? null, 99, 'settings.free_revisions', __('عدد التعديلات المجانية')),
            'delivery' => $delivery, 'related' => $related,
            'button' => $str($s['button'] ?? null, 40), 'button_en' => $str($s['button_en'] ?? null, 40),
        ]];

        return self::isEmpty(self::shape($form)) ? null : $form;
    }

    /** مفتاح ثابت قصير: يبقى كما هو إن كان صالحًا وغير مكرر، وإلا يُولَّد */
    private static function key($key, array &$used): string
    {
        $key = is_string($key) && preg_match('/^[a-z0-9]{2,12}$/', $key) && ! in_array($key, $used, true) ? $key : null;
        while ($key === null || in_array($key, $used, true)) {
            $key = Str::lower(Str::random(6));
        }
        $used[] = $key;

        return $key;
    }

    // ───────────── الحساب على السيرفر ─────────────

    /**
     * يتحقق مما اختاره العميل ويسعّره: [أسطر الزيادة بشكل الإضافات {id: 0, group, name, price, form}، ونسخة النموذج للطلب أو null].
     * $in = {f: {key: قيمة}, a: {key: كمية}, rush: bool}. $base سعر الوحدة الرسمي قبل الزيادات (أساس النسب).
     * $strict يفرض الحقول الإلزامية (عند الطلب لا عند الحساب المبدئي)، و$files المرفقات المسموح بها لهذا العميل [token => {name, size}]،
     * وnull = الحساب المبدئي (المرفقات لا تؤثر في السعر).
     *
     * @return array{0: list<array<string, mixed>>, 1: ?array}
     */
    public static function resolve(Product $product, ?array $in, float $base, bool $strict = false, ?array $files = null): array
    {
        $form = self::of($product);
        if (! self::active($form)) {
            return [[], null];
        }
        $in = (array) ($in ?? []);
        $vals = (array) ($in['f'] ?? []);
        $qtys = (array) ($in['a'] ?? []);
        $bad = fn (string $m) => throw ValidationException::withMessages(['items' => $m]);
        $name = $product->name;
        $mods = [];
        $picked = [];
        $snap = [];
        foreach ($form['fields'] as $f) {
            if (! self::visible($f, $picked)) {
                continue;
            }
            $raw = $vals[$f['key']] ?? null;
            $text = null;
            $value = null;
            $fileRows = [];
            switch ($f['type']) {
                case 'text':
                case 'textarea':
                    $value = mb_substr(trim(strip_tags(is_scalar($raw) ? (string) $raw : '')), 0, $f['type'] === 'text' ? 200 : 2000) ?: null;
                    $text = $value;
                    break;
                case 'number':
                    if ($raw !== null && $raw !== '') {
                        if (! is_numeric($raw)) {
                            $bad(__('«:field» في «:name» يجب أن يكون رقمًا.', ['field' => $f['label'], 'name' => $name]));
                        }
                        $value = (float) $raw;
                        if ((isset($f['min']) && $f['min'] !== null && $value < $f['min']) || (isset($f['max']) && $f['max'] !== null && $value > $f['max'])) {
                            $bad(__('«:field» في «:name» خارج المسموح.', ['field' => $f['label'], 'name' => $name]));
                        }
                        $text = rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.');
                    }
                    break;
                case 'date':
                case 'datetime':
                    if (is_string($raw) && trim($raw) !== '') {
                        $fmt = $f['type'] === 'date' ? ['Y-m-d'] : ['Y-m-d\TH:i', 'Y-m-d H:i', 'Y-m-d\TH:i:s'];
                        $at = null;
                        foreach ($fmt as $x) {
                            $d = \DateTime::createFromFormat('!'.$x, trim($raw));
                            if ($d && $d->format($x) === trim($raw)) {
                                $at = Carbon::instance($d);
                                break;
                            }
                        }
                        if (! $at || $at->year < 2000 || $at->year > 2100) {
                            $bad(__('«:field» في «:name»: تاريخ غير صحيح.', ['field' => $f['label'], 'name' => $name]));
                        }
                        $value = $f['type'] === 'date' ? $at->format('Y-m-d') : $at->format('Y-m-d H:i');
                        $text = $value;
                    }
                    break;
                case 'select':
                    if (is_scalar($raw) && (string) $raw !== '') {
                        $o = collect($f['options'])->firstWhere('key', (string) $raw) ?? $bad(__('خيار غير متاح لـ«:name». حدّث الصفحة وأعد الاختيار.', ['name' => $name]));
                        $value = [$o['key']];
                        $text = $o['label'];
                        if ($o['price'] > 0) {
                            $mods[] = ['id' => 0, 'group' => $f['label'], 'name' => $o['label'], 'price' => round((float) $o['price'], 2), 'form' => 'field'];
                        }
                    }
                    break;
                case 'multi':
                    $keys = array_values(array_unique(array_map('strval', array_filter((array) $raw, 'is_scalar'))));
                    $opts = collect($f['options'])->whereIn('key', $keys);
                    if ($opts->count() !== count($keys)) {
                        $bad(__('خيار غير متاح لـ«:name». حدّث الصفحة وأعد الاختيار.', ['name' => $name]));
                    }
                    if ($keys) {
                        $value = $opts->pluck('key')->all();
                        $text = $opts->pluck('label')->implode(__('، '));
                        foreach ($opts as $o) {
                            if ($o['price'] > 0) {
                                $mods[] = ['id' => 0, 'group' => $f['label'], 'name' => $o['label'], 'price' => round((float) $o['price'], 2), 'form' => 'field'];
                            }
                        }
                    }
                    break;
                case 'file':
                    $tokens = array_values(array_unique(array_map('strval', array_filter((array) $raw, 'is_scalar'))));
                    if (count($tokens) > (int) ($f['max'] ?? self::MAX_FILES)) {
                        $bad(__('«:field» في «:name»: :n ملفات على الأكثر.', ['field' => $f['label'], 'name' => $name, 'n' => (int) ($f['max'] ?? self::MAX_FILES)]));
                    }
                    if ($files !== null) {
                        foreach ($tokens as $t) {
                            $up = $files[$t] ?? $bad(__('انتهت صلاحية أحد مرفقات «:name». ارفعه مرة أخرى.', ['name' => $name]));
                            $fileRows[] = ['token' => $t, 'name' => $up['name'], 'size' => (int) $up['size']];
                        }
                    }
                    $value = $tokens ?: null;
                    $text = $fileRows ? implode(__('، '), array_column($fileRows, 'name')) : null;
                    break;
            }
            $empty = $value === null || $value === [];
            if ($empty && ! empty($f['required']) && $strict) {
                $bad(__('أكمل «:field» في «:name».', ['field' => $f['label'], 'name' => $name]));
            }
            if (! $empty) {
                $picked[$f['key']] = $value;
                if ($f['type'] !== 'file' || $files !== null) {
                    $snap[] = array_filter(['key' => $f['key'], 'type' => $f['type'], 'label' => $f['label'], 'label_en' => $f['label_en'] ?? null, 'value' => $text, 'files' => $fileRows ?: null], fn ($v) => $v !== null);
                }
            }
        }

        $addons = [];
        foreach ($form['addons'] as $a) {
            $q = (int) ($qtys[$a['key']] ?? 0);
            if ($q <= 0) {
                continue;
            }
            if ($q > (int) $a['max_qty']) {
                $bad(__('«:addon» في «:name»: :n على الأكثر.', ['addon' => $a['name'], 'name' => $name, 'n' => (int) $a['max_qty']]));
            }
            $price = match ($a['pricing']) {
                'unit' => round((float) $a['price'] * $q, 2),
                'percent' => round($base * (float) $a['price'] / 100, 2),
                default => round((float) $a['price'], 2),
            };
            $label = $a['pricing'] === 'unit' && $q > 1 ? $a['name'].' × '.$q : $a['name'];
            $mods[] = ['id' => 0, 'group' => 'خدمات إضافية', 'name' => $label, 'price' => $price, 'form' => 'addon'];
            $addons[] = ['key' => $a['key'], 'name' => $a['name'], 'name_en' => $a['name_en'] ?? null, 'qty' => $q, 'price' => $price];
        }

        $s = $form['settings'];
        $rush = $s['rush']['on'] && ! empty($in['rush']) && filter_var($in['rush'], FILTER_VALIDATE_BOOLEAN);
        if ($rush) {
            $mods[] = ['id' => 0, 'group' => 'التنفيذ', 'name' => 'طلب مستعجل', 'price' => round($base * $s['rush']['percent'] / 100, 2), 'form' => 'rush'];
        }

        return [$mods, array_filter([
            'fields' => $snap ?: null, 'addons' => $addons ?: null, 'rush' => $rush ?: null,
            'lead_days' => $rush && $s['rush']['days'] !== null ? $s['rush']['days'] : $s['lead_days'],
            'free_revisions' => $s['free_revisions'], 'delivery' => $s['delivery'],
        ], fn ($v) => $v !== null) ?: null];
    }

    /** شرط الإظهار: الحقل المصدر اختير فيه أحد الخيارات المحددة */
    public static function visible(array $field, array $picked): bool
    {
        $if = $field['show_if'] ?? null;

        return ! $if || (bool) array_intersect((array) ($picked[$if['field']] ?? []), $if['values']);
    }

    /** مفاتيح المرفقات في ما أرسله العميل لكل الأسطر */
    public static function tokens(array $items): array
    {
        return collect($items)->flatMap(fn ($i) => collect((array) ($i['form']['f'] ?? []))->filter(fn ($v) => is_array($v))->flatten())->filter(fn ($t) => is_string($t) && preg_match('/^[A-Za-z0-9]{20,40}$/', $t))->unique()->values()->all();
    }

    // ───────────── العرض ─────────────

    /** النموذج لصفحة المنتج: النصوص بلغة العميل والأسعار بالسعر المعروض (شامل الضريبة) */
    public static function forStore(Product $product, Establishment $est): ?array
    {
        $form = self::of($product);
        if (self::isEmpty($form)) {
            return null;
        }
        $en = app()->getLocale() === 'en';
        $t = fn (array $r, string $k) => $en && filled($r[$k.'_en'] ?? null) ? $r[$k.'_en'] : ($r[$k] ?? null);
        $vat = Tax::forSale($product, $est)['vat_rate'];
        $shown = fn ($p) => (float) $p > 0 ? Pricing::line(1, (float) $p, 0, $vat, (bool) $est->prices_include_vat)['line_total'] : 0.0;
        $s = $form['settings'];

        return [
            'fields' => array_map(fn ($f) => ['key' => $f['key'], 'type' => $f['type'], 'label' => $t($f, 'label'), 'required' => (bool) $f['required'], 'placeholder' => $t($f, 'placeholder'), 'help' => $t($f, 'help'),
                'min' => $f['min'] ?? null, 'max' => $f['max'] ?? null, 'show_if' => $f['show_if'] ?? null,
                'options' => array_map(fn ($o) => ['key' => $o['key'], 'label' => $t($o, 'label'), 'price' => $shown($o['price'])], $f['options'] ?? [])], $form['fields']),
            'addons' => array_map(fn ($a) => ['key' => $a['key'], 'name' => $t($a, 'name'), 'description' => $t($a, 'description'), 'pricing' => $a['pricing'],
                'price' => $a['pricing'] === 'percent' ? (float) $a['price'] : $shown($a['price']), 'max' => (int) $a['max_qty'], 'unit' => $t($a, 'unit')], $form['addons']),
            'rush' => $s['rush']['on'] ? ['percent' => $s['rush']['percent'], 'days' => $s['rush']['days']] : null,
            'lead_days' => $s['lead_days'], 'free_revisions' => $s['free_revisions'],
            'delivery' => $s['delivery'] ? __(self::DELIVERY[$s['delivery']]) : null,
            'button' => $t($s, 'button'),
        ];
    }

    /** «3 أيام» / «يوم واحد» */
    public static function days(?int $n): ?string
    {
        if ($n === null) {
            return null;
        }
        if (app()->getLocale() === 'en') {
            return $n === 0 ? 'Same day' : ($n === 1 ? '1 day' : $n.' days');
        }

        return match (true) {
            $n === 0 => 'في اليوم نفسه', $n === 1 => 'يوم واحد', $n === 2 => 'يومان', $n <= 10 => $n.' أيام', default => $n.' يومًا',
        };
    }

    /** أسطر النسخة المحفوظة في الطلب للعرض: [[العنوان، النص، المرفقات]] */
    public static function rows(?array $snap, bool $en = false): array
    {
        if (! $snap) {
            return [];
        }
        $rows = array_map(fn ($f) => ['label' => $en && filled($f['label_en'] ?? null) ? $f['label_en'] : $f['label'], 'value' => $f['type'] === 'file' ? null : ($f['value'] ?? null), 'files' => $f['files'] ?? []], $snap['fields'] ?? []);
        foreach ($snap['addons'] ?? [] as $a) {
            $rows[] = ['label' => __('خدمة إضافية'), 'value' => ($en && filled($a['name_en'] ?? null) ? $a['name_en'] : $a['name']).((int) $a['qty'] > 1 ? ' × '.(int) $a['qty'] : ''), 'files' => []];
        }
        if (! empty($snap['rush'])) {
            $rows[] = ['label' => __('التنفيذ'), 'value' => __('طلب مستعجل'), 'files' => []];
        }
        if (isset($snap['lead_days'])) {
            $rows[] = ['label' => __('مدة التنفيذ'), 'value' => self::days((int) $snap['lead_days']), 'files' => []];
        }
        if (isset($snap['free_revisions'])) {
            $rows[] = ['label' => __('التعديلات المجانية'), 'value' => (string) (int) $snap['free_revisions'], 'files' => []];
        }
        if (! empty($snap['delivery'])) {
            $rows[] = ['label' => __('نوع التسليم'), 'value' => __(self::DELIVERY[$snap['delivery']] ?? $snap['delivery']), 'files' => []];
        }

        return $rows;
    }
}
