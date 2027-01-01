<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\PaymentTerminal;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class PosOfflineTest extends TestCase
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
        $this->product = Product::where('type', 'stock')->where('track_serials', false)->where('track_batches', false)->first();
        $this->product->update(['price' => 50]);
        DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $this->product->id])->update(['quantity' => 20]);
    }

    private function sale(array $extra = []): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 2]],
            'payments' => [['method' => 'cash', 'amount' => 200]],
            ...$extra,
        ]);
    }

    public function test_same_client_uuid_never_creates_two_invoices(): void
    {
        $uuid = (string) Str::uuid();
        $first = $this->sale(['client_uuid' => $uuid])->assertCreated();
        $count = Invoice::count();

        // الرد ضاع والجهاز أعاد الإرسال: نفس الفاتورة ترجع والمخزون ما ينخصم مرتين
        $again = $this->sale(['client_uuid' => $uuid])->assertOk()->assertJson(['duplicate' => true]);
        $this->assertSame($first->json('number'), $again->json('number'));
        $this->assertSame($count, Invoice::count());
        $this->assertEqualsWithDelta(18, (float) DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $this->product->id])->value('quantity'), 0.001);
    }

    public function test_offline_sale_keeps_device_time_and_gets_server_number_on_sync(): void
    {
        $at = now()->subHours(2)->startOfMinute();
        $before = Invoice::where('branch_id', $this->register->branch_id)->max('id');
        $res = $this->sale(['client_uuid' => (string) Str::uuid(), 'offline_at' => $at->toIso8601String(), 'expected_total' => 100])->assertCreated();

        $invoice = Invoice::findOrFail($res->json('id'));
        $this->assertGreaterThan($before, $invoice->id);
        $this->assertStringStartsNotWith('OFF-', $invoice->number); // الرقم الضريبي من الخادم، مو رقم الجهاز المؤقت
        $this->assertTrue($invoice->issued_at->equalTo($at));
        $this->assertTrue($invoice->offline_at->equalTo($at));
        $this->assertStringContainsString('format=a4', $res->json('a4_url'));
        $this->assertStringContainsString('autoprint=1', $res->json('a4_url'));
        $this->assertSame($this->register->openSession->id, $invoice->register_session_id);
        $this->assertEqualsWithDelta(100, (float) $invoice->total, 0.001);
    }

    public function test_offline_time_sent_in_utc_is_stored_in_app_timezone(): void
    {
        // الجهاز يرسل new Date().toISOString() (UTC بلاحقة Z)، والفاتورة تُحفظ وتُطبع بوقت البيع الفعلي بتوقيت التطبيق (BUG-3705)
        $at = now()->subHours(2)->startOfMinute();
        $res = $this->sale(['client_uuid' => (string) Str::uuid(), 'offline_at' => $at->copy()->utc()->format('Y-m-d\\TH:i:s.v\\Z'), 'expected_total' => 100])->assertCreated();

        $row = DB::table('invoices')->where('id', $res->json('id'))->first();
        $this->assertSame($at->format('Y-m-d H:i:s'), $row->issued_at);
        $this->assertSame($at->format('Y-m-d H:i:s'), $row->offline_at);
        $this->assertTrue(Invoice::findOrFail($res->json('id'))->issued_at->equalTo($at));
    }

    public function test_sync_is_refused_when_total_changed_or_sale_is_too_old(): void
    {
        $count = Invoice::count();
        $this->sale(['client_uuid' => (string) Str::uuid(), 'offline_at' => now()->subMinutes(5)->toIso8601String(), 'expected_total' => 90])
            ->assertUnprocessable()->assertJsonValidationErrors('expected_total');
        $this->sale(['client_uuid' => (string) Str::uuid(), 'offline_at' => now()->subDays(4)->toIso8601String(), 'expected_total' => 100])
            ->assertUnprocessable()->assertJsonValidationErrors('offline_at');
        $this->sale(['client_uuid' => 'not-a-uuid'])->assertUnprocessable()->assertJsonValidationErrors('client_uuid');
        $this->assertSame($count, Invoice::count());
    }

    public function test_offline_sale_is_priced_with_promotions_running_at_device_time(): void
    {
        // عرض انتهى قبل ساعة: البيع اللي صار قبل ساعتين بدون اتصال ياخذه، والبيع الحالي لا
        Promotion::create(['establishment_id' => $this->owner->establishment_id, 'created_by' => $this->owner->id, 'is_active' => true,
            'name' => 'عرض الصباح', 'type' => 'percent', 'value' => 20, 'scope' => 'products', 'product_ids' => [$this->product->id],
            'starts_at' => now()->subHours(5), 'ends_at' => now()->subHour()]);

        $off = $this->sale(['client_uuid' => (string) Str::uuid(), 'offline_at' => now()->subHours(2)->toIso8601String(), 'expected_total' => 80])->assertCreated();
        $this->assertEqualsWithDelta(80, $off->json('total'), 0.001);
        $this->assertSame('عرض الصباح', Invoice::find($off->json('id'))->items->first()->promotion_name);

        $this->assertEqualsWithDelta(100, $this->sale()->assertCreated()->json('total'), 0.001);
    }

    public function test_integrated_terminal_cannot_be_charged_after_the_fact(): void
    {
        $terminal = PaymentTerminal::where('branch_id', $this->register->branch_id)->where('is_active', true)->firstOrFail();
        $terminal->update(['integration' => 'integrated', 'driver' => 'geidea']);

        $this->sale(['client_uuid' => (string) Str::uuid(), 'offline_at' => now()->subMinutes(3)->toIso8601String(), 'expected_total' => 100,
            'payments' => [['method' => 'card', 'amount' => 100, 'payment_terminal_id' => $terminal->id]]])
            ->assertUnprocessable()->assertJsonFragment(['لا يُستخدم جهاز الشبكة المربوط في البيع دون اتصال.']);
    }

    public function test_pos_ships_offline_queue_and_ping_returns_fresh_token(): void
    {
        $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk()
            ->assertSee("'pos.queue.' + register", false)
            ->assertSee("register('/pos-sw.js', {scope: '/pos'})", false)
            ->assertSee('id="syncDlg"', false)
            ->assertSee('إيصال مؤقت')
            // الإيصال المؤقت يُطبع من الصفحة نفسها بمقاس 80 ملم (BUG-3705)، لا من نافذة منبثقة يحجبها المتصفح
            ->assertSee("r.id = 'offRcpt'", false)->assertSee("root.dataset.printPage = '80x' + h", false)
            ->assertDontSee("window.open('', '_blank', 'width=420,height=640')", false)
            // نوع الطباعة في نافذة الدفع (حرارية، A4، بدون) يُحفظ للصندوق، والفاتورة تُطبع مرة واحدة بلا نافذة ثانية
            ->assertSee('data-pk="thermal"', false)->assertSee('data-pk="a4"', false)->assertSee('data-pk="none"', false)
            ->assertSee("const PK_KEY = 'pos.printKind.' + register", false)
            // تطبيق سطح المكتب: نسخة احتياطية للطابور في ملف، وتنبيه مهلة الإبلاغ للهيئة، وطباعة الفاتورة الضريبية بعد المزامنة
            ->assertSee('window.sabeelDesktop?.queue', false)
            ->assertSee('ZATCA_WARN_H = 12', false)
            ->assertSee('id="sZatca"', false)
            ->assertSee('print: data.print_url', false)
            ->assertSee('id="sLogin"', false) // الجلسة انتهت أثناء الانقطاع: دخول ثم رفع
            ->assertSee(route('pos', ['register' => $this->register->id]), false);
        $this->actingAs($this->owner)->getJson(route('pos.ping'))->assertOk()->assertJsonStructure(['ok', 'csrf', 'time'])
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertFileExists(public_path('pos-sw.js'));
    }

    private function numbers(string $device = 'dev-aaaa-1111'): array
    {
        return $this->actingAs($this->owner)->postJson(route('pos.offline-numbers', $this->register), ['device' => $device])->assertOk()->json('numbers');
    }

    public function test_device_keeps_reserved_invoice_numbers_in_a_register_series(): void
    {
        // BUG-5335: الجهاز يحتفظ بأرقام نهائية فيطبع بها الفاتورة الضريبية المبسطة إن انقطع الاتصال
        $nums = $this->numbers();
        $this->assertCount(20, $nums);
        $this->assertSame('1-000001', $nums[0]); // أرقام فقط: رقم الصندوق في المنشأة، لا معرّفه في القاعدة ولا بادئة حروف
        $this->assertSame($nums, $this->numbers()); // لا تُحجز أرقام جديدة قبل استخدام المحجوز
        $other = $this->numbers('dev-bbbb-2222'); // جهاز ثانٍ على الصندوق نفسه: أرقام أخرى
        $this->assertSame([], array_intersect($nums, $other));
        $this->assertSame('1-000021', $other[0]);
        // الصندوق الثاني رقمه 2، ولا يعود رقم صندوق محذوف لصندوق جديد
        $second = CashRegister::where('branch_id', $this->register->branch_id)->whereKeyNot($this->register->id)->first()
            ?? CashRegister::create(['branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id, 'cash_account_id' => $this->register->cash_account_id, 'code' => 'T2', 'name' => 'صندوق 2']);
        $this->assertSame('2-000001', $this->actingAs($this->owner)->postJson(route('pos.offline-numbers', $second), ['device' => 'dev-cccc-3333'])->json('numbers.0'));
        $second->delete();
        $third = CashRegister::create(['branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id, 'cash_account_id' => $this->register->cash_account_id, 'code' => 'T3', 'name' => 'صندوق 3']);
        $this->assertSame('3-000001', $this->actingAs($this->owner)->postJson(route('pos.offline-numbers', $third), ['device' => 'dev-dddd-4444'])->json('numbers.0'));
        // صندوق في فرع آخر يأخذ الرقم التالي في المنشأة، فلا يتكرر رقم بين الفروع
        $branch = Branch::create(['establishment_id' => $this->register->branch->establishment_id, 'name' => 'فرع 5335', 'code' => 'B5335']);
        $far = CashRegister::create(['branch_id' => $branch->id, 'location_id' => $this->register->location_id, 'cash_account_id' => $this->register->cash_account_id, 'code' => 'F1', 'name' => 'صندوق الفرع']);
        $this->assertSame('4-000001', $this->actingAs($this->owner)->postJson(route('pos.offline-numbers', $far), ['device' => 'dev-eeee-5555'])->json('numbers.0'));
        // البيع المتصل يأخذ التالي في سلسلة الصندوق نفسها، بعد الأرقام المحجوزة للأجهزة
        $this->assertSame('1-000041', $this->sale()->assertCreated()->json('number'));
        // ومن جهاز له أرقام محجوزة يأخذ أولها، فيتسلسل الجهاز متصلًا ودون اتصال. والرقم المستخدم أو الغريب لا يرفض البيع
        $this->assertSame($nums[0], $this->sale(['offline_number' => $nums[0]])->assertCreated()->json('number'));
        $this->assertSame('1-000042', $this->sale(['offline_number' => $nums[0]])->assertCreated()->json('number'));
        $this->assertSame('1-000043', $this->sale(['offline_number' => '9-999999'])->assertCreated()->json('number'));
        $this->assertSame(array_slice($nums, 1), array_slice($this->numbers(), 0, 19)); // الجهاز يكمل من الثاني
        $this->actingAs($this->owner)->postJson(route('pos.offline-numbers', $this->register), ['device' => 'x'])->assertUnprocessable();
    }

    public function test_offline_invoice_is_recorded_with_the_number_printed_on_it(): void
    {
        $nums = $this->numbers();
        $at = now()->subHour()->startOfSecond();
        $body = ['client_uuid' => (string) Str::uuid(), 'offline_at' => $at->toIso8601String(), 'offline_number' => $nums[0], 'expected_total' => 100];
        $res = $this->sale($body)->assertCreated()->assertJson(['number' => $nums[0]]);
        $this->assertSame($res->json('id'), DB::table('offline_invoice_numbers')->where('number', $nums[0])->value('invoice_id'));
        // إعادة الإرسال ترجع الفاتورة نفسها، والرقم المستخدم لا يعود في قائمة الجهاز
        $this->sale($body)->assertOk()->assertJson(['duplicate' => true, 'number' => $nums[0]]);
        $next = $this->numbers();
        $this->assertNotContains($nums[0], $next);
        $this->assertCount(20, $next);

        // رقم مستخدم أو لصندوق آخر: الفاتورة لا تُرفض، وتأخذ التالي في سلسلة الصندوق
        $again = $this->sale(['client_uuid' => (string) Str::uuid(), 'offline_at' => $at->toIso8601String(), 'offline_number' => $nums[0], 'expected_total' => 100])->assertCreated();
        $this->assertNotSame($nums[0], $again->json('number'));
        $this->assertMatchesRegularExpression('/^\d+-\d{6}$/', $again->json('number'));
        // والبيع المتصل من الجهاز يأخذ أول رقم محجوز له
        $online = $this->sale(['offline_number' => $next[0]])->assertCreated();
        $this->assertSame($next[0], $online->json('number'));
        $this->assertSame($online->json('id') ?? Invoice::where('number', $next[0])->value('id'), DB::table('offline_invoice_numbers')->where('number', $next[0])->value('invoice_id'));
    }

    public function test_pos_prints_a_simplified_tax_invoice_when_offline(): void
    {
        $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk()
            ->assertSee(route('pos.offline-numbers', $this->register), false)
            ->assertSee("offline_number: number || undefined", false)
            ->assertSee('فاتورة ضريبية مبسطة')
            ->assertSee('window.zatcaQr([SHOP.name, SHOP.vat', false)
            ->assertSee("body.type !== 'standard'", false); // الضريبية لعميل له رقم ضريبي تحتاج اعتماد الهيئة قبل إصدارها
    }
}
