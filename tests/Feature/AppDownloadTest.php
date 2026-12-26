<?php

namespace Tests\Feature;

use Tests\TestCase;

class AppDownloadTest extends TestCase
{
    /** رابط قصير لتطبيق الموظف ونقطة البيع (طلب حسن 20/12): ‏/pos.apk يُنزّل lfeen-staff.apk باسم lfeen-pos.apk، وبلا ملف 404 */
    public function test_the_short_pos_apk_link_downloads_the_staff_app(): void
    {
        $this->assertSame(url('/pos.apk'), route('apps.pos.apk'));
        $file = public_path('downloads/lfeen-staff.apk');
        $made = ! is_file($file);
        if ($made) {
            @mkdir(dirname($file), 0777, true);
            file_put_contents($file, 'PK-test');
        }
        try {
            $r = $this->get('/pos.apk')->assertOk()->assertHeader('content-type', 'application/vnd.android.package-archive');
            $this->assertStringContainsString('lfeen-pos.apk', (string) $r->headers->get('content-disposition'));
        } finally {
            if ($made) {
                unlink($file);
            }
        }
        if ($made) {
            $this->get('/pos.apk')->assertNotFound();
        }
    }
}
