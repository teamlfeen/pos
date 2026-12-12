<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\User;
use App\Support\InvoiceTerms;
use App\Support\LogoBackground;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** شعار المنشأة ورسالة التذييل في الفاتورة، والفاتورة بلا ضريبة لمنشأة بلا رقم ضريبي، ومشاركة PDF */
class InvoiceBrandingTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private function sell(): TestResponse
    {
        $register = CashRegister::whereHas('openSession')->first();
        $product = Product::where('type', 'stock')->where('track_batches', false)->where('track_serials', false)->first();
        DB::table('stock_levels')->where(['location_id' => $register->location_id, 'product_id' => $product->id])->update(['quantity' => 50]);

        return $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $register->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 1000]],
        ])->assertCreated();
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
    }

    public function test_owner_uploads_logo_and_footer_printed_on_thermal_and_a4(): void
    {
        $this->actingAs($this->owner)->put(route('manage.establishment'), [
            'name' => $this->owner->establishment->name, 'logo' => UploadedFile::fake()->image('logo.png', 300, 120),
        ])->assertRedirect();
        $this->put(route('manage.invoice-settings'), ['position' => 'front', 'thermal' => 1, 'footer' => 'تضامنًا مع أهلنا — عرض الجمعة 20%'])->assertRedirect();
        $path = $this->owner->establishment->fresh()->settings['invoice']['logo'];
        Storage::disk('local')->assertExists($path);

        $invoice = Invoice::findOrFail($this->sell()->json('id'));
        foreach (['thermal', 'a4'] as $format) {
            $this->get(route('invoices.print', [$invoice, 'format' => $format]))->assertOk()
                ->assertSee('data:image/png;base64,', false)->assertSee('تضامنًا مع أهلنا — عرض الجمعة 20%');
        }
        $this->assertStringStartsWith('%PDF', $this->get(route('invoices.pdf', [$invoice, 'format' => '80']))->getContent());

        // حفظ بيانات المنشأة بلا ملف يُبقي الشعار وإعدادات الفاتورة، وخيار الحذف يزيله
        $name = $this->owner->establishment->name;
        $this->put(route('manage.establishment'), ['name' => $name])->assertRedirect();
        Storage::disk('local')->assertExists($path);
        $this->assertSame('تضامنًا مع أهلنا — عرض الجمعة 20%', $this->owner->establishment->fresh()->settings['invoice']['footer']);
        $this->get(route('structure'))->assertOk()->assertSee('name="logo"', false)->assertSee('enctype="multipart/form-data"', false);
        $this->put(route('manage.establishment'), ['name' => $name, 'remove_logo' => 1])->assertRedirect();
        Storage::disk('local')->assertMissing($path);
        $this->assertNull($this->owner->establishment->fresh()->settings['invoice']['logo']);
    }

    public function test_logo_size_is_set_per_print_format(): void
    {
        $this->actingAs($this->owner);
        // حجم الشعار من القالب القياسي لكل نوع (الطباعة والقوالب)، والقيمة خارج الحدود تُقصر عليها
        $this->put(route('print-templates.standard', 'a4'), ['logo_size' => 99])->assertSessionHasErrors('logo_size');
        foreach (['a4' => 40, '80' => 25, '58' => 12] as $f => $mm) {
            $this->put(route('print-templates.standard', $f), ['logo_size' => $mm])->assertRedirect();
        }
        $this->assertSame(['a4' => 40, '80' => 25, '58' => 12], InvoiceTerms::for($this->owner->establishment->fresh())['logo_size']);

        $invoice = Invoice::findOrFail($this->sell()->json('id'));
        $this->get(route('invoices.print', [$invoice, 'format' => 'a4']))->assertSee('max-height: 40mm', false);
        $this->get(route('invoices.print', [$invoice, 'format' => 'thermal', 'width' => 80]))->assertSee('max-height: 25mm', false);
        $this->get(route('invoices.print', [$invoice, 'format' => 'thermal', 'width' => 58]))->assertSee('max-height: 12mm', false);
        $this->get(route('print-templates.index'))->assertOk()->assertSee('name="logo_size"', false);
    }

    public function test_print_pages_offer_formats_and_pdf_download(): void
    {
        $this->actingAs($this->owner);
        $invoice = Invoice::findOrFail($this->sell()->json('id'));
        $this->get(route('invoices.print', [$invoice, 'format' => 'a4']))->assertOk()
            ->assertSee('data-pd-toolbar', false)->assertSee('حراري 58 ملم')
            ->assertSee(route('invoices.print', [$invoice, 'format' => 'thermal', 'width' => 80]))
            ->assertSee(route('invoices.pdf', [$invoice, 'download' => 1]), false);
        $this->get(route('invoices.print', [$invoice, 'format' => 'thermal', 'width' => 58]))->assertOk()
            ->assertSee(route('invoices.print', [$invoice, 'format' => 'a4']), false)
            ->assertSee(route('invoices.pdf', [$invoice, 'format' => '58', 'download' => 1]));
        $this->assertStringStartsWith('attachment;', $this->get(route('invoices.pdf', [$invoice, 'download' => 1]))->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('inline;', $this->get(route('invoices.pdf', $invoice))->headers->get('Content-Disposition'));
    }

    public function test_establishment_without_vat_number_prints_plain_invoice_without_tax(): void
    {
        $this->owner->establishment->update(['vat_number' => null]);
        $invoice = Invoice::findOrFail($this->sell()->json('id'));
        $this->assertSame(0.0, (float) $invoice->vat);

        foreach (['thermal', 'a4'] as $format) {
            $this->get(route('invoices.print', [$invoice, 'format' => $format]))->assertOk()
                ->assertSee($invoice->number)->assertDontSee('ضريبية')->assertDontSee('ضريبة القيمة المضافة')
                ->assertDontSee('قبل الضريبة')->assertDontSee('غير مسجلة')->assertDontSee('المادة 53');
        }
        $this->get(route('invoices.show', $invoice))->assertOk()->assertDontSee('السعر قبل الضريبة');
        $this->get(route('pos', ['register' => CashRegister::whereHas('openSession')->value('id')]))->assertOk()->assertSee('TAX_FREE = true', false);
    }

    public function test_registered_establishment_keeps_tax_invoice(): void
    {
        $invoice = Invoice::findOrFail($this->sell()->json('id'));
        $this->get(route('invoices.print', [$invoice, 'format' => 'thermal']))->assertOk()
            ->assertSee('فاتورة ضريبية مبسطة')->assertSee('ضريبة القيمة المضافة')->assertSee($invoice->establishment->vat_number);
        $this->get(route('pos', ['register' => CashRegister::whereHas('openSession')->value('id')]))->assertOk()->assertSee('TAX_FREE = false', false);
    }

    public function test_pos_shares_invoice_as_pdf(): void
    {
        $res = $this->sell();
        $invoice = Invoice::findOrFail($res->json('id'));
        $this->assertStringEndsWith(route('invoices.public.pdf', $invoice->public_token), $res->json('share_text'));
        $pdf = $this->get($res->json('share_pdf_url'))->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        auth()->logout();
        $this->assertStringStartsWith('%PDF', $this->get(route('invoices.public.pdf', $invoice->public_token))->assertOk()->getContent());
    }

    public function test_logo_background_and_inner_holes_become_transparent(): void
    {
        // شعار: خلفية بيضاء، ومربع أسود في الوسط بداخله فتحة بيضاء (تصير شفافة مثل الخلفية، طلب حسن 30/11)
        $img = imagecreatetruecolor(40, 40);
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
        imagefilledrectangle($img, 10, 10, 29, 29, imagecolorallocate($img, 0, 0, 0));
        imagefilledrectangle($img, 18, 18, 21, 21, imagecolorallocate($img, 255, 255, 255));
        ob_start();
        imagepng($img);
        $png = LogoBackground::clear((string) ob_get_clean());

        $out = imagecreatefromstring($png);
        $alpha = fn ($x, $y) => imagecolorat($out, $x, $y) >> 24 & 127;
        $this->assertSame(127, $alpha(0, 0));
        $this->assertSame(0, $alpha(12, 12));
        $this->assertSame(127, $alpha(19, 19));
        // خلفية شفافة أصلًا: لا تغيير
        $this->assertNull(LogoBackground::clear($png));
    }

    public function test_invoice_header_has_no_payment_status_pill_and_thermal_no_duplicate_number(): void
    {
        $invoice = Invoice::findOrFail($this->sell()->json('id'));
        $a4 = $this->actingAs($this->owner)->get(route('invoices.print', [$invoice, 'format' => 'a4']))->assertOk()->getContent();
        $this->assertStringNotContainsString('مدفوعة · Paid', $a4);
        $this->assertMatchesRegularExpression('/ريال سعودي|<img[^>]+alt="ر.س"[^>]*> [0-9]/u', $a4);
        $thermal = $this->actingAs($this->owner)->get(route('invoices.print', [$invoice, 'format' => 'thermal', 'width' => 80]))->assertOk()->getContent();
        $this->assertSame(1, substr_count($thermal, '>'.$invoice->number.'<') - substr_count($thermal, '<title>'.$invoice->number.'<'));
    }

    public function test_logo_and_footer_place_per_print_format(): void
    {
        $this->actingAs($this->owner);
        $this->put(route('manage.invoice-settings'), ['position' => 'front', 'footer' => 'رسالة التذييل للاختبار'])->assertRedirect();
        $places = ['a4' => ['start', 'top'], '80' => ['none', 'none'], '58' => ['bottom', 'bottom']];
        foreach ($places as $f => [$logo, $footer]) {
            $this->put(route('print-templates.standard', $f), ['logo_place' => $logo, 'footer_place' => $footer])->assertRedirect();
        }
        $terms = InvoiceTerms::for($this->owner->establishment->fresh());
        $this->assertSame(['a4' => 'start', '80' => 'none', '58' => 'bottom'], $terms['logo_place']);
        $this->assertSame(['a4' => 'top', '80' => 'none', '58' => 'bottom'], $terms['footer_place']);
        $this->assertSame('رسالة التذييل للاختبار', $terms['footer'], 'حفظ المحتوى لا يمسح شكل القوالب ولا العكس');

        $invoice = Invoice::findOrFail($this->sell()->json('id'));
        // A4: التذييل أعلى الفاتورة قبل شريط البيانات
        $a4 = $this->get(route('invoices.print', [$invoice, 'format' => 'a4']))->assertOk()->getContent();
        $this->assertLessThan(strpos($a4, 'رقم الفاتورة <span'), strpos($a4, 'رسالة التذييل للاختبار'));
        // حراري 80: بلا تذييل، و58: التذييل بعد الرسالة الختامية
        $this->get(route('invoices.print', [$invoice, 'format' => 'thermal', 'width' => 80]))->assertOk()->assertDontSee('رسالة التذييل للاختبار');
        $t58 = $this->get(route('invoices.print', [$invoice, 'format' => 'thermal', 'width' => 58]))->assertOk()->getContent();
        $this->assertGreaterThan(strpos($t58, 'الرقم الضريبي'), strpos($t58, 'رسالة التذييل للاختبار'));
    }
}
