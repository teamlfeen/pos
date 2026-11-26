<?php

namespace App\Support;

use App\Models\Invoice;
use Mpdf\Mpdf;

/** PDF بخط عربي سليم (mPDF يشبك الحروف ويدعم RTL) */
class InvoicePdf
{
    public static function render(Invoice $invoice, string $format = 'a4'): string
    {
        $data = InvoiceView::data($invoice, true);
        $width = in_array($format, ['58', '80'], true) ? (int) $format : null;

        $config = [
            'mode' => 'utf-8',
            'tempDir' => storage_path('framework/cache/mpdf'),
            'default_font' => 'xbriyaz',
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
            'directionality' => 'rtl',
        ];
        if ($width) {
            // طول الإيصال حسب عدد الأصناف
            $config += ['format' => [$width, 150 + $invoice->items->count() * 12], 'margin_left' => 2, 'margin_right' => 2, 'margin_top' => 2, 'margin_bottom' => 2];
            $html = view('invoices.thermal', $data + ['width' => $width])->render();
        } else {
            $config += ['format' => 'A4', 'margin_left' => 12, 'margin_right' => 12, 'margin_top' => 12, 'margin_bottom' => 12];
            $html = view('invoices.a4', $data)->render();
        }

        if (! is_dir($config['tempDir'])) {
            mkdir($config['tempDir'], 0775, true);
        }
        // mPDF يطلع تحذيرات داخلية مع PHP 8 (مفاتيح مصفوفات) بدون أثر على الناتج
        $level = error_reporting(E_ALL & ~E_WARNING & ~E_NOTICE & ~E_DEPRECATED);
        try {
            $mpdf = new Mpdf($config);
            $mpdf->SetTitle($data['title'].' '.$invoice->number);
            $mpdf->WriteHTML($html);

            return $mpdf->Output('', 'S');
        } finally {
            error_reporting($level);
        }
    }
}
