<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Product;
use App\Models\User;
use App\Support\InvoiceTerms;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** TAS-3643: الإيصال جاهز مع رد إصدار الفاتورة فيُطبع فورًا بلا طلب ثانٍ، والشعار نسخة مصغّرة لا الأصل الكبير */
class PosInstantReceiptTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->register = CashRegister::whereHas('openSession')->first();
    }

    private function sell(array $extra = []): TestResponse
    {
        $product = Product::where('type', 'stock')->where('track_serials', false)->where('track_batches', false)->where('has_variants', false)->first();
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->register->location_id, 'product_id' => $product->id], ['quantity' => 50]);

        return $this->actingAs($this->owner)->withHeader('Accept-Language', 'en')->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 100000]],
        ] + $extra)->assertCreated();
    }

    public function test_sale_returns_ready_thermal_receipt_for_the_requested_width(): void
    {
        $res = $this->sell(['receipt' => '58']);
        $html = (string) $res->json('print_html');
        $this->assertSame('58', $res->json('print_format'));
        $this->assertStringContainsString($res->json('number'), $html);
        $this->assertStringContainsString('size: 48mm', $html); // ورق 58 يطبع 48 ملم
        $this->assertStringContainsString('alt="QR"', $html); // رمز QR الضريبي في الإيصال نفسه
        $this->assertStringNotContainsString('then(() => print())', $html); // الجهاز يطبعه بنفسه، لا يطبع نفسه عند التحميل

        // هو نفسه ما تعرضه صفحة الطباعة بالمقاس نفسه
        $page = $this->get(parse_url($res->json('print_url'), PHP_URL_PATH).'?format=thermal&width=58')->assertOk()->getContent();
        $this->assertSame(substr_count($page, '<tr'), substr_count($html, '<tr'));
    }

    public function test_static_receipt_head_ends_before_the_invoice_details(): void
    {
        // الطابعة الموصولة بالجهاز تطبع ما قبل العلامة لحظة «إصدار» (رأس محفوظ من آخر إيصال)، فلا يكون فيه شيء يتغير بين فاتورة وأخرى
        $res = $this->sell(['receipt' => '80']);
        $html = (string) $res->json('print_html');
        $this->assertSame(1, substr_count($html, 'data-print-head'));
        $head = strstr($html, 'data-print-head', true);
        $this->assertStringContainsString('الرقم الضريبي', $head);
        $this->assertStringNotContainsString($res->json('number'), strstr($head, '<body'));
        $this->assertStringNotContainsString('alt="QR"', $head);
    }

    public function test_a4_receipt_and_no_receipt_unless_requested(): void
    {
        $a4 = $this->sell(['receipt' => 'a4']);
        $this->assertSame('a4', $a4->json('print_format'));
        $this->assertStringContainsString($a4->json('number'), (string) $a4->json('print_html'));

        $plain = $this->sell();
        $this->assertArrayNotHasKey('print_html', $plain->json());
        $this->assertArrayNotHasKey('print_html', $this->sell(['receipt' => 'x'])->json());
    }

    public function test_large_logo_is_embedded_as_a_small_copy(): void
    {
        Storage::fake('local');
        $img = imagecreatetruecolor(2400, 1200);
        imagefill($img, 0, 0, imagecolorallocate($img, 200, 30, 30));
        ob_start();
        imagepng($img, null, 0);
        Storage::disk('local')->put('logos/big.png', (string) ob_get_clean());

        $uri = InvoiceTerms::printLogoUri('logos/big.png');
        $bytes = base64_decode(substr($uri, strlen('data:image/png;base64,')));
        [$w, $h] = getimagesizefromstring($bytes);
        $this->assertSame([600, 300], [$w, $h]);
        $this->assertLessThan(Storage::disk('local')->size('logos/big.png'), strlen($bytes));
        $this->assertSame($uri, InvoiceTerms::printLogoUri('logos/big.png')); // من النسخة المحفوظة
        $this->assertSame(Storage::disk('local')->size('logos/big.png'), strlen(base64_decode(substr(InvoiceTerms::logoUri('logos/big.png'), 22)))); // الشاشات على الأصل

        // ملف ثقيل بأبعاد صغيرة (PNG بلا ضغط بتدرجات): يُضغط لوحةً ويبقى بأبعاده
        $heavy = imagecreatetruecolor(500, 500);
        for ($x = 0; $x < 500; $x++) {
            for ($y = 0; $y < 500; $y++) {
                imagesetpixel($heavy, $x, $y, imagecolorallocate($heavy, $x % 256, $y % 256, ($x * $y) % 256));
            }
        }
        ob_start();
        imagepng($heavy, null, 0);
        Storage::disk('local')->put('logos/heavy.png', $raw = (string) ob_get_clean());
        $bytes = base64_decode(substr(InvoiceTerms::printLogoUri('logos/heavy.png'), strlen('data:image/png;base64,')));
        $this->assertSame([500, 500], array_slice(getimagesizefromstring($bytes), 0, 2));
        $this->assertLessThan(strlen($raw) / 3, strlen($bytes));

        // الشعار الصغير يبقى كما هو
        $small = imagecreatetruecolor(300, 120);
        ob_start();
        imagepng($small);
        Storage::disk('local')->put('logos/small.png', $raw = (string) ob_get_clean());
        $this->assertSame('data:image/png;base64,'.base64_encode($raw), InvoiceTerms::printLogoUri('logos/small.png'));
        $this->assertNull(InvoiceTerms::printLogoUri('logos/missing.png'));
    }
}
