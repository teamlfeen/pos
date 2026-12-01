<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** TAS-2850: زر مسح الباركود بالكاميرا (resources/js/camera-scan.js) في حقول الباركود */
class CameraScanTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
    }

    public function test_pos_barcode_fields_have_the_camera_button(): void
    {
        $register = CashRegister::whereHas('openSession')->first();
        $html = $this->actingAs($this->owner)->get(route('pos', ['register' => $register->id]))->assertOk()->getContent();

        // حقل البحث: الرمز يُسلَّم كقارئ الباركود (Enter)، داخل أب relative ليظهر الزر في طرفه
        $this->assertMatchesRegularExpression('/<div class="relative"><input id="scan" [^>]*data-cam-scan /', $html);
        // فحص السعر وباركود الصنف الجديد: تعبئة فقط
        $this->assertMatchesRegularExpression('/<div class="relative"><input id="pcScan" [^>]*data-cam-scan="fill"/', $html);
        $this->assertMatchesRegularExpression('/<div class="relative"><input id="nBarcode" [^>]*data-cam-scan="fill"/', $html);
    }

    public function test_items_page_search_and_barcodes_have_the_camera_button(): void
    {
        $html = $this->actingAs($this->owner)->get(route('products'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<div class="relative w-full max-w-md"><input name="q" [^>]*data-cam-scan /', $html);
        $this->assertStringContainsString('data-cam-scan="lines"', $html);
        $this->assertStringContainsString('class="input" dir="ltr" data-cam-scan="fill"', $html);
    }

    public function test_script_wires_finder_and_ships_zxing_with_translations(): void
    {
        $js = file_get_contents(resource_path('js/camera-scan.js'));
        $this->assertStringContainsString('BarcodeDetector', $js);
        // ZXing C++ بـ WebAssembly (TAS-2868) من الموقع نفسه، وكل الصيغ، والتركيز والتكبير واختيار كاميرا الماكرو على iPhone
        $this->assertStringContainsString("import('zxing-wasm/reader')", $js);
        $this->assertStringContainsString("zxing_reader.wasm?url", $js);
        foreach (["'qr_code'", "'data_matrix'", "'pdf417'", "'ean_13'", "'code_128'", "focusMode: 'continuous'", 'pointsOfInterest', 'data-cam-zoom', 'data-cam-switch', '/triple|'] as $s) {
            $this->assertStringContainsString($s, $js, $s);
        }
        $this->assertStringContainsString("facingMode: { ideal: 'environment' }", $js);

        $app = file_get_contents(resource_path('js/app.js'));
        $this->assertStringContainsString("import './camera-scan.js';", $app);
        // نافذة اختيار الصنف (عروض الأسعار، وأوامر وطلبات الشراء، والتحويل)
        $this->assertStringContainsString('input.dataset.camScan = \'\'', $app);
        $this->assertStringContainsString('data-pf-q data-cam-scan="fill"', $app);

        $this->assertArrayHasKey('zxing-wasm', json_decode(file_get_contents(base_path('package.json')), true)['dependencies']);

        $en = json_decode(file_get_contents(lang_path('js/en.json')), true);
        preg_match_all("/__\\('([^']+)'\\)/u", $js, $m);
        $this->assertNotEmpty($m[1]);
        foreach (array_unique($m[1]) as $s) {
            $this->assertArrayHasKey($s, $en, $s);
        }
    }

    public function test_stock_count_scan_field_has_the_camera_button(): void
    {
        $view = file_get_contents(resource_path('views/stock-count.blade.php'));
        $this->assertStringContainsString('<input id="scan" class="input !ps-10" data-cam-scan ', $view);
        // الرمز غير الموجود يبقى محددًا (لا يُمسح) ليعرف مسح الكاميرا أنه لم يُعثر عليه
        $this->assertStringContainsString('if (!hit) { scan.select();', $view);
    }
}
