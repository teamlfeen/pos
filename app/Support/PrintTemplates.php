<?php

namespace App\Support;

use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\PrintTemplate;
use Illuminate\Support\Collection;

/**
 * قوالب الطباعة لكل نوع (A4، حراري 80، حراري 58).
 * «القياسي» قالب النظام لكل نوع، وخياراته من إعدادات المنشأة (settings.invoice)، والعميل يصنع قوالبه (print_templates).
 * الترتيب عند الطباعة: القالب المطلوب (?tpl للمعاينة) ← قالب الجهاز إن كان لنوع طابعته ← افتراضي المنشأة للنوع ← القياسي.
 * المحتوى (الرسالة الختامية والتذييل والشروط) مشترك من InvoiceTerms، والقالب يحدد الشكل وما يظهر.
 */
class PrintTemplates
{
    public const STANDARD = 'standard';

    public const FORMATS = InvoiceTerms::FORMATS;

    public const FONTS = ['sm' => 'صغير', 'md' => 'عادي', 'lg' => 'كبير'];

    /** معامل حجم الخط في الحراري */
    public const FONT_SCALE = ['sm' => 0.9, 'md' => 1.0, 'lg' => 1.15];

    /** خيارات القالب وما يخص كل نوع: show_sku في A4 فقط، وfont في الحراري فقط */
    public const FLAGS = ['show_terms' => 'الشروط والأحكام', 'show_sku' => 'رمز الصنف تحت اسمه', 'show_barcode' => 'باركود رقم الفاتورة'];

    public static function isThermal(string $format): bool
    {
        return $format !== 'a4';
    }

    /** خيارات القالب القياسي للنوع من إعدادات المنشأة */
    public static function standard(?Establishment $est, string $format): array
    {
        $terms = InvoiceTerms::for($est);
        $saved = $est?->settings['invoice']['standard'][$format] ?? [];

        return self::normalize([
            'logo_place' => $terms['logo_place'][$format],
            'logo_size' => $terms['logo_size'][$format],
            'footer_place' => $terms['footer_place'][$format],
            'show_terms' => $saved['show_terms'] ?? (self::isThermal($format) ? $terms['thermal'] : true),
        ] + $saved, $format);
    }

    /** الخيارات بعد التحقق والقيم الافتراضية (القيم غير المعروفة ترجع للافتراضي) */
    public static function normalize(array $o, string $format): array
    {
        $places = InvoiceTerms::LOGO_PLACES[$format === 'a4' ? 'a4' : 'thermal'];
        [$def, $min, $max] = InvoiceTerms::LOGO_SIZES[$format];
        $bool = fn ($k) => filter_var($o[$k] ?? true, FILTER_VALIDATE_BOOL);

        return [
            'logo_place' => isset($places[$o['logo_place'] ?? '']) ? $o['logo_place'] : array_key_first($places),
            'logo_size' => max($min, min($max, (int) ($o['logo_size'] ?? $def))),
            'footer_place' => isset(InvoiceTerms::FOOTER_PLACES[$o['footer_place'] ?? '']) ? $o['footer_place'] : array_key_first(InvoiceTerms::FOOTER_PLACES),
            'show_terms' => $bool('show_terms'),
            'show_sku' => $bool('show_sku'),
            'show_barcode' => $bool('show_barcode'),
            'font' => isset(self::FONTS[$o['font'] ?? '']) ? $o['font'] : 'md',
            'closing' => mb_substr(trim((string) ($o['closing'] ?? '')), 0, 300) ?: null,
        ];
    }

    /** قوالب المنشأة مع القياسي أولًا لكل نوع: [format => [['key', 'name', 'options', 'model'], …]] */
    public static function catalog(Establishment $est): array
    {
        $custom = PrintTemplate::where('establishment_id', $est->id)->withCount('registers')->orderBy('name')->get()->groupBy('format');

        return collect(self::FORMATS)->map(fn ($label, $f) => collect([[
            'key' => self::STANDARD, 'name' => __('القياسي'), 'options' => self::standard($est, (string) $f), 'model' => null,
        ]])->merge(($custom[$f] ?? collect())->map(fn (PrintTemplate $t) => [
            'key' => $t->public_id, 'name' => $t->name, 'options' => self::normalize($t->options ?? [], (string) $f), 'model' => $t,
        ]))->all())->all();
    }

    /** القالب الافتراضي للمنشأة لنوع (مفتاحه، أو القياسي) */
    public static function defaultKey(?Establishment $est, string $format): string
    {
        return $est?->settings['invoice']['defaults'][$format] ?? self::STANDARD;
    }

    /** القالب الذي تُطبع به فاتورة بنوع معيّن: ['key', 'name', 'options'] */
    public static function resolve(?Establishment $est, string $format, ?CashRegister $register = null, ?string $key = null): array
    {
        $find = fn (?string $k) => $k && $k !== self::STANDARD && $est
            ? PrintTemplate::where(['establishment_id' => $est->id, 'format' => $format, 'public_id' => $k])->first() : null;

        $tpl = $find($key);
        if (! $tpl && $key !== self::STANDARD) {
            $own = $register?->print_template_id ? $register->printTemplate : null;
            $tpl = $own && $own->format === $format ? $own : $find(self::defaultKey($est, $format));
        }

        return $tpl
            ? ['key' => $tpl->public_id, 'name' => $tpl->name, 'options' => self::normalize($tpl->options ?? [], $format)]
            : ['key' => self::STANDARD, 'name' => __('القياسي'), 'options' => self::standard($est, $format)];
    }

    /**
     * يطبّق خيارات القالب على بيانات الطباعة (InvoiceView::data): الشعار والتذييل والرسالة الختامية والشروط،
     * و$tpl للقوالب (show_sku وshow_barcode وfont).
     */
    public static function apply(array $data, string $format, array $options): array
    {
        $t = $data['terms'];
        $t['logo_place'][$format] = $options['logo_place'];
        $t['logo_size'][$format] = $options['logo_size'];
        $t['footer_place'][$format] = $options['footer_place'];
        if ($options['closing']) {
            $t['closing'] = $options['closing'];
        }
        if (self::isThermal($format)) {
            $t['thermal'] = $options['show_terms'];
        } elseif (! $options['show_terms']) {
            $t['terms'] = [];
        }

        return ['terms' => $t, 'tpl' => $options + ['scale' => self::FONT_SCALE[$options['font']]]] + $data;
    }

    /** أنواع الطباعة مع أسماء القوالب لقائمة اختيار (للأجهزة) */
    public static function choices(array $catalog, string $format): Collection
    {
        return collect($catalog[$format] ?? [])->mapWithKeys(fn ($t) => [$t['key'] => $t['name']]);
    }
}
