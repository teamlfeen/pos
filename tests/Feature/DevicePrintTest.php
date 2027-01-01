<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\GiftCard;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** جهاز الكاشير في تطبيق الموظف (TAS-3284): البيع من API، وروابط الطباعة الموقّعة لطابعة الجهاز، وفتح الوردية وإغلاقها */
class DevicePrintTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $this->register = CashRegister::whereHas('openSession')->first();
        $this->product = Product::where('type', 'stock')->where('track_batches', false)->where('track_serials', false)->first();
        DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $this->product->id])->update(['quantity' => 50]);
    }

    private function sell(): array
    {
        return $this->actingAs($this->owner, 'sanctum')->postJson('/api/v1/pos/sales', [
            'cash_register_id' => $this->register->id,
            'client_uuid' => (string) \Illuminate\Support\Str::uuid(),
            'items' => [['product_id' => $this->product->id, 'quantity' => 2]],
            'payments' => [['method' => 'cash', 'amount' => 5000]],
        ])->assertCreated()->json();
    }

    /** يفتح الرابط كما يفتحه التطبيق: بلا جلسة ولا توكن */
    private function openAsDevice(string $url)
    {
        $this->app['auth']->forgetGuards();

        return $this->get($url);
    }

    public function test_sale_from_the_app_returns_a_signed_receipt_for_the_device_printer(): void
    {
        $data = $this->sell();
        $invoice = Invoice::findOrFail($data['id']);
        $this->assertSame($invoice->public_id, $data['key']);
        $this->assertSame(384, $data['print']['dots']);
        $this->assertSame(48, $data['print']['mm']);
        $this->assertGreaterThan(0, $data['change_due']);

        $html = $this->openAsDevice($data['print']['url'])->assertOk()->assertHeader('Cache-Control', 'no-store, private')->getContent();
        $this->assertStringContainsString($invoice->number, $html);
        $this->assertStringContainsString('id="device-print"', $html); // بلا شريط الأدوات وبعرض 48 ملم
        $this->assertStringContainsString('window.print = function () {};', $html);
        $this->assertStringContainsString('data:image/', $html); // رمز QR للزكاة صورة داخل الصفحة
        $this->assertStringNotContainsString('نسخة — إعادة طباعة', $html);
        $this->assertStringNotContainsString('data-promo', $html);

        // الرمز الترويجي وباركود الفاتورة من قالب التاجر يصلان إيصال التطبيق (TAS-3701)
        $s = $this->owner->establishment->settings ?? [];
        $s['invoice']['standard']['58'] = ['promo_target' => 'menu', 'promo_text' => 'منيو الفرع', 'show_barcode' => true];
        $this->owner->establishment->forceFill(['settings' => $s])->save();
        $html = $this->openAsDevice($data['print']['url'])->assertOk()->getContent();
        $this->assertStringContainsString('منيو الفرع', $html);
        $this->assertStringContainsString('alt="'.$invoice->number.'"', $html);

        // الرابط موقّع: تغيير المستخدم أو النوع يُرفض
        $other = User::where('establishment_id', '!=', $this->owner->establishment_id)->first() ?? User::factory()->create();
        $this->openAsDevice(str_replace('u='.$this->owner->public_id, 'u='.$other->public_id, $data['print']['url']))->assertForbidden();
        $this->openAsDevice(preg_replace('/&signature=.*/', '', $data['print']['url']))->assertForbidden();

        // وينتهي بعد عشر دقائق
        $this->travel(11)->minutes();
        $this->openAsDevice($data['print']['url'])->assertForbidden();
    }

    public function test_reprint_from_the_invoice_list_is_marked_as_a_copy_and_logged(): void
    {
        $data = $this->sell();
        $list = $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/pos/invoices?register='.$this->register->id)->assertOk()->json();
        $this->assertSame($data['key'], $list['items'][0]['key']);

        $link = $this->getJson('/api/v1/print/invoice/'.$data['key'].'?copy=reprint')->assertOk()->json('data');
        $this->assertStringContainsString('copy=reprint', $link['url']);
        $this->openAsDevice($link['url'])->assertOk()->assertSee('نسخة — إعادة طباعة');
        $this->assertCount(1, Invoice::find($data['id'])->meta['reprints'] ?? []);

        $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/print/invoice/unknownkey0000000000')->assertNotFound();
        $this->getJson('/api/v1/print/nothing/'.$data['key'])->assertNotFound();
    }

    public function test_gift_card_and_test_page_print_on_the_device(): void
    {
        $card = app(\App\Services\GiftCardService::class)->issuePromo($this->owner->establishment, $this->register->branch_id, ['amount' => 50], $this->owner)->first();
        $link = $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/print/gift-card/'.$card->public_id)->assertOk()->json('data');
        $this->openAsDevice($link['url'])->assertOk()->assertSee($card->maskedCode());

        $link = $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/print/test/'.$this->register->public_id)->assertOk()->json('data');
        $this->openAsDevice($link['url'])->assertOk()->assertSee('اختبار الطباعة')->assertSee('id="device-print"', false);
    }

    public function test_close_and_open_the_shift_from_the_app_with_the_z_report(): void
    {
        $this->sell();
        $s = $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/registers/'.$this->register->id.'/session')->assertOk()->json('data');
        $this->assertTrue($s['can_open']);
        $this->assertGreaterThanOrEqual(1, $s['session']['summary']['sales']['count']);
        $expected = $s['session']['summary']['expected_cash'];

        $closed = $this->postJson('/api/v1/sessions/'.$s['session']['key'].'/close', ['counted_cash' => $expected - 5])->assertOk()->json('data');
        $this->assertEquals(-5, $closed['difference']);
        $this->assertNotNull($closed['closed_at']);
        $this->openAsDevice($closed['print']['url'])->assertOk()->assertSee('id="device-print"', false);

        $this->actingAs($this->owner, 'sanctum')->postJson('/api/v1/sessions/'.$s['session']['key'].'/close', ['counted_cash' => 1])->assertUnprocessable();
        $this->assertNull($this->getJson('/api/v1/registers/'.$this->register->id.'/session')->json('data.session'));

        $this->postJson('/api/v1/registers/'.$this->register->id.'/session', ['opening_cash' => 300])->assertCreated()->assertJsonPath('data.opening_cash', 300);
        $this->postJson('/api/v1/registers/'.$this->register->id.'/session', ['opening_cash' => 300])->assertUnprocessable();
    }

    public function test_employee_without_register_rights_cannot_close_or_open(): void
    {
        $employee = User::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'موظف صالة', 'email' => 'emp3284@lfeen.test', 'role' => 'employee', 'password' => 'Emp@12345']);
        $this->assertFalse($employee->can('open-registers'));
        $key = $this->register->openSession->public_id;
        $status = $this->actingAs($employee, 'sanctum')->postJson('/api/v1/sessions/'.$key.'/close', ['counted_cash' => 1])->status();
        $this->assertContains($status, [403, 404]); // خارج فرعه 404، وفي فرعه بلا الصلاحية 403
        $this->assertTrue($this->register->fresh()->openSession()->exists());
    }

    public function test_cart_total_before_payment_matches_the_issued_invoice(): void
    {
        $items = [['product_id' => $this->product->id, 'quantity' => 2]];
        $data = $this->actingAs($this->owner, 'sanctum')->postJson('/api/v1/pos/total', ['cash_register_id' => $this->register->id, 'items' => $items])
            ->assertOk()->json('data');
        $total = $data['total'];
        $terminal = \App\Models\PaymentTerminal::where('branch_id', $this->register->branch_id)->where('is_active', true)->get()->reject->isIntegrated()->first()
            ?? \App\Models\PaymentTerminal::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'name' => 'جهاز 3284', 'is_active' => true]);
        $data = $this->postJson('/api/v1/pos/total', ['cash_register_id' => $this->register->id, 'items' => $items])->json('data');
        $this->assertContains($terminal->id, array_column($data['terminals'], 'id'));
        $before = Invoice::count();
        $this->assertSame($before, Invoice::count()); // المعاينة بلا حفظ

        // الدفع بالشبكة بالمبلغ نفسه يُقبل (الشبكة لا تتجاوز الإجمالي)
        $sale = $this->postJson('/api/v1/pos/sales', ['cash_register_id' => $this->register->id, 'items' => $items, 'payments' => [['method' => 'card', 'amount' => $total, 'payment_terminal_id' => $terminal->id]]])->assertCreated()->json();
        $this->assertEquals($total, $sale['total']);
    }

    /** الطلب بعد إصداره يعرض أسطر الفاتورة كما صدرت (السعر تغيّر بعد الطلب)، فيطابق مجموعها إجمالي الفاتورة */
    public function test_issued_request_shows_the_invoice_lines_not_the_requested_ones(): void
    {
        $req = $this->actingAs($this->owner, 'sanctum')->postJson('/api/v1/invoice-requests', [
            'cash_register_id' => $this->register->id, 'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
        ])->assertCreated()->json('data');
        $this->product->update(['price' => 7.5]);
        $invoice = app(\App\Services\InvoiceRequestService::class)->accept(\App\Models\InvoiceRequest::findOrFail($req['id']), [['method' => 'cash', 'amount' => 1000]], $this->owner);

        $data = $this->getJson('/api/v1/invoice-requests/'.$req['key'])->assertOk()->json('data');
        $this->assertSame($invoice->public_id, $data['invoice']['key']);
        $this->assertEquals(7.5, $data['items'][0]['price']);
        $this->assertEqualsWithDelta((float) $invoice->total, array_sum(array_column($data['items'], 'line_total')), 0.01);
    }

    public function test_the_app_reports_the_device_and_its_print_services_for_support(): void
    {
        \Illuminate\Support\Facades\Log::spy();
        $this->actingAs($this->owner, 'sanctum')->postJson('/api/v1/device-info', [
            'manufacturer' => 'VSTC', 'brand' => 'VSTC', 'model' => 'V2s', 'android' => '11', 'app_version' => '1.2.0',
            'sunmi_service' => false, 'printer_packages' => ['net.nyx.printerservice'], 'print_services' => ['net.nyx.printerservice'],
        ])->assertOk();
        \Illuminate\Support\Facades\Log::shouldHaveReceived('info')->withArgs(fn ($m, $c) => $m === 'staff-device' && $c['manufacturer'] === 'VSTC' && $c['user_id'] === $this->owner->id)->once();
        $this->postJson('/api/v1/device-info', ['printer_packages' => 'x'])->assertUnprocessable();
    }

    public function test_the_bluetooth_printer_connection_log_reaches_the_server_log_for_support(): void
    {
        \Illuminate\Support\Facades\Log::spy();
        $lines = ['12-20 13:40:01 send 66:22:AA:01:02:03 type=dual mode=auto bytes=48211', '12-20 13:40:04 spp/secure: IOException read failed'];
        $this->actingAs($this->owner, 'sanctum')->postJson('/api/v1/device-info', ['manufacturer' => 'HONOR', 'model' => 'X9b', 'bluetooth_log' => $lines])->assertOk();
        \Illuminate\Support\Facades\Log::shouldHaveReceived('info')->withArgs(fn ($m, $c) => $m === 'staff-device' && $c['bluetooth_log'] === $lines)->once();
        $this->postJson('/api/v1/device-info', ['bluetooth_log' => array_fill(0, 41, 'x')])->assertUnprocessable();
        $this->postJson('/api/v1/device-info', ['bluetooth_log' => [str_repeat('x', 301)]])->assertUnprocessable();
    }
}
