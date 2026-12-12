<?php

namespace App\Support;

use App\Models\Invoice;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;

/** PDF بخط عربي سليم (mPDF يشبك الحروف ويدعم RTL) */
class InvoicePdf
{
    public static function render(Invoice $invoice, string $format = 'a4', ?string $template = null): string
    {
        $data = InvoiceView::printable($invoice, in_array($format, ['58', '80'], true) ? $format : 'a4', true, $template);
        $width = in_array($format, ['58', '80'], true) ? (int) $format : null;

        $config = self::config();
        if ($width) {
            // طول الإيصال حسب عدد الأصناف
            $termsH = $data['terms']['thermal'] ? array_sum(array_map(fn ($t) => 6 + (int) ceil(mb_strlen($t['text']) / ($width === 58 ? 32 : 46)) * 4, $data['terms']['terms'])) : 0;
            $config += ['format' => [$width, 150 + $invoice->items->count() * 12 + $termsH + ($data['terms']['logo'] ? ($data['terms']['logo_size'][(string) $width] ?? 18) + 4 : 0) + count($data['coupons']) * 85 + ($data['terms']['footer'] ? 6 + (int) ceil(mb_strlen($data['terms']['footer']) / ($width === 58 ? 32 : 46)) * 4 : 0)], 'margin_left' => 2, 'margin_right' => 2, 'margin_top' => 2, 'margin_bottom' => 2];
            $html = view('invoices.thermal', $data + ['width' => $width])->render();
        } else {
            $config += ['format' => 'A4', 'margin_left' => 12, 'margin_right' => 12, 'margin_top' => 12, 'margin_bottom' => 12];
            $html = view('invoices.a4', $data)->render();
        }

        // ختم «مرتجعة» المائل الشفاف كما في الطباعة (طلب حسن 03/12)
        // علامة mPDF المائية لا تشكّل العربية (تعكس الاتجاه فقط)، فالنص بأشكال الحروف المتصلة: «مرتجعة» و«مرتجعة جزئيا»
        $mark = ['full' => "\u{FEE3}\u{FEAE}\u{FE97}\u{FEA0}\u{FECC}\u{FE94}", 'partial' => "\u{FEE3}\u{FEAE}\u{FE97}\u{FEA0}\u{FECC}\u{FE94} \u{FE9F}\u{FEB0}\u{FE8B}\u{FEF4}\u{FE8E}"][$invoice->returnState()] ?? null;

        return self::output($config, $html, $data['title'].' '.$invoice->number, $mark);
    }

    /** مستند HTML جاهز (عرض سعر، أمر بيع…) إلى PDF A4 بنفس الخط والإعدادات */
    /** A4، أو ورق حراري بعرض $width ملم وطول $height */
    public static function fromHtml(string $html, string $title, ?int $width = null, int $height = 260): string
    {
        return self::output(self::config() + ($width
            ? ['format' => [$width, $height], 'margin_left' => 2, 'margin_right' => 2, 'margin_top' => 2, 'margin_bottom' => 2]
            : ['format' => 'A4', 'margin_left' => 12, 'margin_right' => 12, 'margin_top' => 12, 'margin_bottom' => 12]), $html, $title);
    }

    /**
     * إعدادات mPDF المشتركة: خط Cairo (خط lfeen.com) من resources/fonts/cairo بوزنين ثابتين
     * (mPDF لا يدعم الخط المتغير)، وتشكيل الحروف العربية بجداول OpenType.
     * autoLangToFont مطفأ حتى لا يستبدل mPDF الخط بخطه العربي الافتراضي.
     */
    public static function config(): array
    {
        $defaults = (new ConfigVariables)->getDefaults();
        $fonts = (new FontVariables)->getDefaults();

        return [
            'mode' => 'utf-8',
            'tempDir' => storage_path('framework/cache/mpdf'),
            'fontDir' => array_merge($defaults['fontDir'], [resource_path('fonts/cairo')]),
            'fontdata' => $fonts['fontdata'] + [
                'cairo' => ['R' => 'Cairo-Regular.ttf', 'B' => 'Cairo-Bold.ttf', 'useOTL' => 0xFF, 'useKashida' => 75],
            ],
            'default_font' => 'cairo',
            'autoScriptToLang' => true,
            'autoLangToFont' => false,
            'directionality' => 'rtl',
        ];
    }

    private static function output(array $config, string $html, string $title, ?string $watermark = null): string
    {
        if (! is_dir($config['tempDir'])) {
            mkdir($config['tempDir'], 0775, true);
        }
        // mPDF يطلع تحذيرات داخلية مع PHP 8 (مفاتيح مصفوفات) بدون أثر على الناتج
        $level = error_reporting(E_ALL & ~E_WARNING & ~E_NOTICE & ~E_DEPRECATED);
        try {
            $mpdf = new Mpdf($config);
            $mpdf->SetTitle($title);
            if ($watermark) {
                $mpdf->SetWatermarkText($watermark, 0.12);
                $mpdf->showWatermarkText = true;
                $mpdf->watermark_font = 'dejavusans';
            }
            $mpdf->WriteHTML($html);

            return $mpdf->Output('', 'S');
        } finally {
            error_reporting($level);
        }
    }
}
