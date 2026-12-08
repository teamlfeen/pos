<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\Establishment;

/**
 * ترويسة المستندات الرسمية A4 (TAS-3230)، وأولها عقد إيجار المعدات: الشعار بجانب الاسم أو وسط ترويسة ثنائية اللغة،
 * وسطر النشاط، وبيانات الفرع (الجوال والهاتف والواتساب والبريد والموقع والعنوان) والسجل والرقم الضريبي.
 * خياراتها lh_* في قالب المستند (PrintTemplates::normalize)، وبيانات الفرع في branches.contact_info.
 */
final class Letterhead
{
    /** المستندات التي تُطبع بهذه الترويسة */
    public const DOCS = ['rental_contract'];

    public const LAYOUTS = [
        'side' => 'الشعار بجانب الاسم، وعنوان المستند في الجهة المقابلة',
        'bilingual' => 'ثنائية اللغة: العربية يمينًا، والشعار وسطًا، والإنجليزية يسارًا',
        'stacked' => 'الشعار فوق الاسم',
    ];

    /** ما يُطبع في الترويسة، وكله ظاهر افتراضيًا (المخفي في lh_hide) */
    public const FIELDS = [
        'logo' => 'الشعار',
        'name_en' => 'الاسم بالإنجليزية',
        'branch' => 'اسم الفرع',
        'phone' => 'الجوال',
        'landline' => 'الهاتف الثابت',
        'whatsapp' => 'واتساب',
        'email' => 'البريد الإلكتروني',
        'website' => 'الموقع الإلكتروني',
        'address' => 'العنوان',
        'cr' => 'السجل التجاري',
        'vat' => 'الرقم الضريبي',
    ];

    public const CONTACTS = ['header' => 'في الترويسة', 'footer' => 'شريط في آخر المستند'];

    public const RULES = ['thick' => 'خط عريض', 'double' => 'خط مزدوج', 'thin' => 'خط رفيع', 'none' => 'بلا خط'];

    /** نصوص الترويسة بحدودها */
    public const TEXTS = ['lh_tagline' => 120, 'lh_tagline_en' => 120];

    /** بيانات الفرع الإضافية (branches.contact_info) بحدودها */
    public const BRANCH_KEYS = ['name_en' => 120, 'landline' => 20, 'email' => 120, 'website' => 120, 'cr_number' => 20];

    public static function supports(string $doc): bool
    {
        return in_array($doc, self::DOCS, true);
    }

    /** خيارات الترويسة بعد التحقق (القيم غير المعروفة ترجع للافتراضي) */
    public static function options(array $o): array
    {
        $pick = fn (array $opts, string $k) => isset($opts[$o[$k] ?? '']) ? $o[$k] : array_key_first($opts);
        $hide = $o['lh_hide'] ?? [];
        $out = [];
        foreach (self::TEXTS as $k => $max) {
            $out[$k] = mb_substr(trim((string) ($o[$k] ?? '')), 0, $max) ?: null;
        }

        return $out + [
            'lh_layout' => $pick(self::LAYOUTS, 'lh_layout'),
            'lh_contacts' => $pick(self::CONTACTS, 'lh_contacts'),
            'lh_rule' => $pick(self::RULES, 'lh_rule'),
            'lh_hide' => array_values(array_intersect(array_keys(self::FIELDS), is_string($hide) ? explode(',', $hide) : (array) $hide)),
        ];
    }

    /** من نموذج القالب: lh_show[] = الظاهر (بعلامة lh_form، وبدونها لا يتغير المخفي) */
    public static function fromForm(array $data): array
    {
        if (! empty($data['lh_form'])) {
            $data['lh_hide'] = array_values(array_diff(array_keys(self::FIELDS), (array) ($data['lh_show'] ?? [])));
        }

        return $data;
    }

    /** قيم بيانات الفرع الإضافية من النموذج: المكتوب فقط، وnull إن خلت */
    public static function branchInfo(?array $input): ?array
    {
        $out = [];
        foreach (self::BRANCH_KEYS as $k => $max) {
            $v = trim((string) ($input[$k] ?? ''));
            if ($v !== '') {
                $out[$k] = mb_substr($k === 'website' ? preg_replace('#^https?://#i', '', rtrim($v, '/')) : $v, 0, $max);
            }
        }

        return $out ?: null;
    }

    /**
     * ما تطبعه الترويسة: الاسمان وسطرا النشاط والفرع، والشعار، وبنود البيانات [key, label, label_en, value, ltr].
     * الشعار من هوية الفرع إن كان له شعاره (BranchBrand)، وإلا شعار المنشأة. السجل التجاري سجل الفرع الفرعي إن كُتب.
     */
    public static function data(?Establishment $est, ?Branch $branch, array $o, ?string $logo): array
    {
        $show = fn (string $k) => ! in_array($k, $o['lh_hide'] ?? [], true);
        $info = (array) ($branch?->contact_info ?? []);
        $cloud = $branch?->isCloud();
        $address = $branch && ! $cloud ? Branch::addressLine($branch->sellerAddress()) : Branch::addressLine((array) ($est?->address ?? []));
        $items = [
            ['phone', 'الجوال', 'Mobile', $branch?->phone, true],
            ['landline', 'الهاتف', 'Tel', $info['landline'] ?? null, true],
            ['whatsapp', 'واتساب', 'WhatsApp', $branch?->whatsapp, true],
            ['email', 'البريد', 'Email', $info['email'] ?? null, true],
            ['website', 'الموقع', 'Web', $info['website'] ?? null, true],
            ['address', 'العنوان', 'Address', $address ?: null, false],
        ];
        $legal = [
            ['cr', 'السجل التجاري', 'C.R.', ($info['cr_number'] ?? null) ?: $est?->cr_number, true],
            ['vat', 'الرقم الضريبي', 'VAT No.', $est?->vat_number, true],
        ];
        $keep = fn (array $rows) => array_values(array_filter($rows, fn ($r) => filled($r[3]) && $show($r[0])));

        return [
            'name' => (string) $est?->name,
            'name_en' => $show('name_en') ? $est?->name_en : null,
            'tagline' => $o['lh_tagline'] ?? null,
            'tagline_en' => $o['lh_tagline_en'] ?? null,
            'branch' => $show('branch') && $branch ? $branch->name : null,
            'branch_en' => $show('branch') && $show('name_en') ? ($info['name_en'] ?? null) : null,
            'logo' => $show('logo') ? (BranchBrand::ownLogo($branch) ? BranchBrand::logoUrl($branch) : $logo) : null,
            'contacts' => $keep($items),
            'legal' => $keep($legal),
        ];
    }
}
