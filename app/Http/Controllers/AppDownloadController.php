<?php

namespace App\Http\Controllers;

use Symfony\Component\HttpFoundation\Response as BaseResponse;

/** روابط قصيرة لتنزيل تطبيقات أندرويد */
class AppDownloadController extends Controller
{
    /** تطبيق الموظف ونقطة البيع: ‏pos.lfeen.com/pos.apk (طلب حسن 20/12). الملف نفسه الذي تشير إليه الروابط القديمة downloads/lfeen-staff.apk */
    public function pos(): BaseResponse
    {
        $file = public_path('downloads/lfeen-staff.apk');
        abort_unless(is_file($file), 404);

        return response()->download($file, 'lfeen-pos.apk', ['Content-Type' => 'application/vnd.android.package-archive']);
    }
}
