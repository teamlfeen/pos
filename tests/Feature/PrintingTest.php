<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Category;
use App\Models\DiningTable;
use App\Models\KitchenStation;
use App\Models\KitchenTicket;
use App\Models\Plan;
use App\Models\Printer;
use App\Models\PrintJob;
use App\Models\Product;
use App\Models\RestaurantOrder;
use App\Models\User;
use App\Services\Printing;
use App\Services\RegisterSessionService;
use App\Support\Alerts;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** الطابعات (TAS-2886): طابعة لكل مستند في الصندوق، وطابور تذاكر الأقسام على طابعاتها، وسجل الطباعة */
class PrintingTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Product $grill;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'مطعم الطابعات', 'owner_name' => 'سالم', 'email' => 'pr@food.test', 'phone' => '0501112277',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect();
        auth()->logout();
        $this->owner = User::where('email', 'pr@food.test')->first();
        $this->register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->first();
        app(RegisterSessionService::class)->open($this->register, 0, $this->owner);
        $this->actingAs($this->owner)->post(route('products.store'), ['name' => 'مشويات', 'sku' => 'G1', 'type' => 'service', 'unit' => 'حبة', 'price' => 10, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->grill = Product::where(['establishment_id' => $this->owner->establishment_id, 'sku' => 'G1'])->firstOrFail();
        $this->grill->update(['category_id' => Category::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'المشويات'])->id]);
    }

    private function addPrinter(array $data = []): Printer
    {
        $this->actingAs($this->owner)->post(route('printers.store'), $data + ['name' => 'طابعة المشويات', 'connection' => 'network', 'host' => '10.20.30.40', 'paper' => 'thermal80'])->assertSessionHasNoErrors();

        return Printer::where('establishment_id', $this->owner->establishment_id)->latest('id')->firstOrFail();
    }

    private function send(): TestResponse
    {
        // كل إرسال على طاولة فارغة
        $busy = RestaurantOrder::where('branch_id', $this->register->branch_id)->pluck('dining_table_id')->filter()->all();
        $table = DiningTable::where('branch_id', $this->register->branch_id)->whereNotIn('id', $busy ?: [0])->orderBy('id')->first();

        return $this->actingAs($this->owner)->postJson(route('restaurant.orders.store'), ['cash_register_id' => $this->register->id, 'service' => 'dine_in', 'table_id' => $table->id, 'total' => 0,
            'items' => [['product_id' => $this->grill->id, 'quantity' => 1]]]);
    }

    public function test_printers_page_and_validation(): void
    {
        $this->actingAs($this->owner)->get(route('printers.index'))->assertOk()->assertSee(__('لا طابعات بعد'))
            ->assertSee(__('عند الطباعة من نافذة المتصفح ألغِ «الرؤوس والتذييلات» من «إعدادات إضافية» مرة واحدة على كل جهاز، وإلا طبع المتصفح التاريخ ورقم الفاتورة فوق أعلى الإيصال.'));
        // طابعة الشبكة تحتاج IP، والمحلية اسمها في الجهاز
        $this->actingAs($this->owner)->post(route('printers.store'), ['name' => 'x', 'connection' => 'network', 'paper' => 'thermal80'])->assertSessionHasErrors('host');
        $this->actingAs($this->owner)->post(route('printers.store'), ['name' => 'x', 'connection' => 'local', 'paper' => 'thermal80'])->assertSessionHasErrors('device_name');
        $p = $this->addPrinter();
        $this->assertSame(9100, $p->port);
        $this->assertNull($p->device_name);
        $this->actingAs($this->owner)->get(route('printers.index'))->assertOk()->assertSee('طابعة المشويات')->assertSee('10.20.30.40:9100');
        $this->actingAs($this->owner)->get(route('printers.test', $p))->assertOk()->assertSee(__('اختبار الطابعة'))->assertSee('10.20.30.40');

        // التعديل إلى طابعة محلية يمسح العنوان
        $this->actingAs($this->owner)->put(route('printers.update', $p), ['name' => 'الإيصالات', 'connection' => 'local', 'device_name' => 'EPSON TM-T20', 'paper' => 'thermal58', 'is_active' => 1])->assertSessionHasNoErrors();
        $p->refresh();
        $this->assertSame(['local', 'EPSON TM-T20', null, '58'], [$p->connection, $p->device_name, $p->host, $p->format()]);
    }

    public function test_printers_of_another_establishment_are_hidden(): void
    {
        $p = $this->addPrinter();
        auth()->logout();
        $this->signupStore([
            'store_name' => 'متجر آخر', 'owner_name' => 'خالد', 'email' => 'other@shop.test', 'phone' => '0501112288',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'retail',
        ])->assertRedirect();
        $other = User::where('email', 'other@shop.test')->first();
        $this->actingAs($other)->get(route('printers.test', $p))->assertNotFound();
        $this->actingAs($other)->delete(route('printers.destroy', $p))->assertNotFound();
        $this->actingAs($other)->get(route('printers.index'))->assertOk()->assertDontSee('10.20.30.40');
        $this->assertDatabaseHas('printers', ['id' => $p->id]);
    }

    public function test_register_settings_per_document(): void
    {
        $p = $this->addPrinter(['name' => 'A4', 'connection' => 'local', 'device_name' => 'HP', 'paper' => 'a4']);
        // بلا إعداد: كما كانت (الفاتورة مباشرة، والسندات معاينة)
        $s = Printing::settings($this->register);
        $this->assertSame(['direct', 'preview', null], [$s['invoice']['mode'], $s['voucher']['mode'], $s['invoice']['printer_id']]);

        $this->actingAs($this->owner)->put(route('printers.register', $this->register), ['auto_print' => 1, 'docs' => [
            'invoice' => ['printer_id' => $p->id, 'format' => 'auto', 'copies' => 2, 'mode' => 'direct'],
            'voucher' => ['printer_id' => '', 'format' => 'a4', 'copies' => 1, 'mode' => 'direct'],
            'kitchen' => ['printer_id' => 999999, 'format' => 'a4', 'copies' => 9, 'mode' => 'preview'],
        ]])->assertSessionHasErrors('docs.kitchen.copies');
        $this->actingAs($this->owner)->put(route('printers.register', $this->register), ['auto_print' => 1, 'docs' => [
            'invoice' => ['printer_id' => $p->id, 'format' => 'auto', 'copies' => 2, 'mode' => 'direct'],
            'voucher' => ['printer_id' => '', 'format' => 'a4', 'copies' => 1, 'mode' => 'direct'],
            'kitchen' => ['printer_id' => 999999, 'format' => 'a4', 'copies' => 1, 'mode' => 'preview'],
        ]])->assertSessionHasNoErrors()->assertRedirect();
        $s = Printing::settings($this->register->refresh());
        $this->assertTrue($this->register->auto_print);
        $this->assertSame(['printer_id' => $p->id, 'format' => 'auto', 'copies' => 2, 'mode' => 'direct'], $s['invoice']);
        $this->assertSame('a4', $s['voucher']['format']);
        // طابعة ليست من المنشأة تُهمل، وتذكرة المطبخ بلا مقاس
        $this->assertSame([null, 'auto', 'preview'], [$s['kitchen']['printer_id'], $s['kitchen']['format'], $s['kitchen']['mode']]);

        // إعداد الجهاز: «حسب الطابعة» يصير مقاسها، والطابعة تُرسل للسكربت
        $c = Printing::client($this->register, $this->owner);
        $this->assertSame('a4', $c['docs']['invoice']['format']);
        $this->assertSame('HP', $c['printers'][$p->id]['device']);
        $this->assertTrue($c['agent']);
        $this->actingAs($this->owner)->getJson(route('print-jobs.config', ['register' => $this->register->public_id]))->assertOk()->assertJsonPath('docs.invoice.copies', 2);
        // نقطة البيع تحمل الإعداد
        $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk()->assertSee('window.PRINT_CFG', false);
    }

    public function test_device_logs_results_and_failure_marks_printer(): void
    {
        $p = $this->addPrinter();
        $this->actingAs($this->owner)->postJson(route('print-jobs.log'), ['register' => $this->register->public_id, 'printer_id' => $p->id, 'document' => 'invoice',
            'title' => 'فاتورة 1', 'url' => 'https://evil.test/invoices/abc/print?autoprint=1', 'copies' => 1, 'status' => 'fallback', 'via' => 'dialog', 'error' => 'Connection refused'])->assertOk();
        $job = PrintJob::latest('id')->first();
        $this->assertSame(['fallback', '/invoices/abc/print?autoprint=1', $this->register->id], [$job->status, $job->url, $job->cash_register_id]);
        $this->assertTrue($p->refresh()->failing());
        $this->assertSame('Connection refused', $p->last_error);
        // الطابعة المتعطلة تظهر «متعطلة» بسببها في صفحة الطابعات (TAS-2886)
        $this->get(route('printers.index'))->assertSee('data-print-error', false)->assertSee('Connection refused')->assertSee(__('متعطلة'));
        Alerts::forget($this->owner);
        $this->assertContains('printers_failing', array_column(Alerts::for($this->owner), 'key'));

        // نجاح بعدها يعيدها «تعمل»
        $this->actingAs($this->owner)->postJson(route('print-jobs.log'), ['printer_id' => $p->id, 'document' => 'test', 'url' => '/x', 'status' => 'printed', 'via' => 'network'])->assertOk();
        $this->assertFalse($p->refresh()->failing());
        $this->actingAs($this->owner)->get(route('printers.index'))->assertOk()->assertSee('فاتورة 1')->assertSee(__('من نافذة المتصفح'));
    }

    public function test_desktop_app_prints_are_logged_apart_from_the_browser(): void
    {
        $this->actingAs($this->owner)->postJson(route('print-jobs.log'), ['register' => $this->register->public_id, 'document' => 'invoice',
            'title' => 'فاتورة 7', 'url' => '/invoices/abc/print?autoprint=1', 'copies' => 1, 'status' => 'sent', 'via' => 'desktop'])->assertOk();
        $this->assertSame(['sent', 'desktop'], [PrintJob::latest('id')->value('status'), PrintJob::latest('id')->value('via')]);
        $this->actingAs($this->owner)->get(route('printers.index'))->assertOk()->assertSee('فاتورة 7')->assertSee(__('تطبيق سطح المكتب'));
        $this->actingAs($this->owner)->postJson(route('print-jobs.log'), ['document' => 'invoice', 'url' => '/x', 'status' => 'sent', 'via' => 'other'])->assertUnprocessable();
    }

    public function test_station_on_printer_queues_tickets_and_devices_claim_them_once(): void
    {
        $p = $this->addPrinter();
        $this->actingAs($this->owner)->post(route('restaurant.stations.store'), ['name' => 'المشويات', 'receive' => 'printer', 'categories' => [$this->grill->category_id]])->assertSessionHasErrors('printer_id');
        $this->actingAs($this->owner)->post(route('restaurant.stations.store'), ['name' => 'المشويات', 'receive' => 'printer', 'printer_id' => $p->id, 'categories' => [$this->grill->category_id]])->assertSessionHasNoErrors();
        $station = KitchenStation::where('establishment_id', $this->owner->establishment_id)->firstOrFail();
        $this->assertSame(['printer', $p->id], [$station->receive, $station->printer_id]);
        $this->actingAs($this->owner)->get(route('restaurant.stations.index'))->assertOk()->assertSee(__('الطابعة «:p»', ['p' => $p->name]));

        // الإرسال: التذكرة في طابور الفرع، ولا يطبعها الكاشير، ولا تبقى في شاشة المطبخ (الطابعة وحدها)
        $r = $this->send()->assertCreated();
        $this->assertSame([], $r->json('ticket_urls'));
        $ticket = KitchenTicket::where('branch_id', $this->register->branch_id)->latest('id')->firstOrFail();
        $this->assertSame('served', $ticket->status);
        $job = PrintJob::where('kitchen_ticket_id', $ticket->id)->firstOrFail();
        $this->assertSame(['queued', $p->id, 'kitchen'], [$job->status, $job->printer_id, $job->document]);

        // جهاز في الفرع يأخذها مرة واحدة، والثاني لا يجد شيئًا
        $claim = $this->actingAs($this->owner)->postJson(route('print-jobs.claim'), ['branch' => $this->register->branch_id, 'local' => []])->assertOk();
        $this->assertSame($job->id, $claim->json('jobs.0.id'));
        $this->assertSame('10.20.30.40', $claim->json('jobs.0.printer.host'));
        $this->actingAs($this->owner)->postJson(route('print-jobs.claim'), ['branch' => $this->register->branch_id])->assertOk()->assertJsonCount(0, 'jobs');

        // فشل: تعود للطابور حتى 3 محاولات، والطابعة «متعطلة»
        $this->actingAs($this->owner)->postJson(route('print-jobs.result', $job->id), ['status' => 'failed', 'error' => 'timeout'])->assertOk()->assertJsonPath('status', 'queued');
        $this->assertTrue($p->refresh()->failing());
        $this->actingAs($this->owner)->postJson(route('print-jobs.claim'), ['branch' => $this->register->branch_id])->assertJsonCount(1, 'jobs');
        $this->actingAs($this->owner)->postJson(route('print-jobs.result', $job->id), ['status' => 'printed', 'via' => 'network'])->assertOk()->assertJsonPath('status', 'printed');
        $this->assertFalse($p->refresh()->failing());

        // إعادة الطباعة من السجل: نسخة جديدة في الطابور
        $this->actingAs($this->owner)->post(route('printers.retry', $job->id))->assertRedirect();
        $this->assertSame(2, PrintJob::where('kitchen_ticket_id', $ticket->id)->count());
        $this->assertSame('queued', PrintJob::latest('id')->value('status'));
    }

    public function test_station_on_screen_and_printer_stays_on_screen_and_main_kitchen_setting(): void
    {
        $p = $this->addPrinter();
        $this->actingAs($this->owner)->put(route('restaurant.stations.main'), ['receive' => 'both', 'printer_id' => $p->id])->assertSessionHasNoErrors();
        $this->assertSame(['receive' => 'both', 'printer_id' => $p->id], Printing::mainKitchen($this->owner->establishment->refresh()));

        $this->send()->assertCreated();
        $ticket = KitchenTicket::where('branch_id', $this->register->branch_id)->latest('id')->firstOrFail();
        $this->assertSame('new', $ticket->status);
        $this->assertTrue(PrintJob::where('kitchen_ticket_id', $ticket->id)->exists());
        $this->actingAs($this->owner)->getJson(route('kitchen.feed', ['branch' => $this->register->branch_id]))->assertOk()->assertJsonPath('tickets.0.queued', true);

        // الشاشة وحدها: لا طابور
        $this->actingAs($this->owner)->put(route('restaurant.stations.main'), ['receive' => 'screen', 'printer_id' => $p->id])->assertSessionHasNoErrors();
        $this->assertNull(Printing::mainKitchen($this->owner->establishment->refresh())['printer_id']);
        $before = PrintJob::count();
        $this->send()->assertCreated();
        $this->assertSame($before, PrintJob::count());
    }

    public function test_local_printer_jobs_go_only_to_the_device_that_has_it(): void
    {
        $p = $this->addPrinter(['name' => 'المطبخ', 'connection' => 'local', 'device_name' => 'Kitchen-80']);
        $this->actingAs($this->owner)->put(route('restaurant.stations.main'), ['receive' => 'printer', 'printer_id' => $p->id])->assertSessionHasNoErrors();
        $this->send()->assertCreated();
        $this->actingAs($this->owner)->postJson(route('print-jobs.claim'), ['branch' => $this->register->branch_id, 'local' => ['Other']])->assertJsonCount(0, 'jobs');
        $this->actingAs($this->owner)->postJson(route('print-jobs.claim'), ['branch' => $this->register->branch_id, 'local' => ['Kitchen-80']])->assertJsonCount(1, 'jobs');
    }

    /** TAS-3377: طابعة موصولة بالجهاز يطبع عليها المتصفح بلا وسيط، وتذاكرها لا يأخذها إلا الجهاز المربوطة به */
    public function test_device_printer_prints_from_the_browser_and_its_jobs_go_only_to_its_device(): void
    {
        $this->actingAs($this->owner)->post(route('printers.store'), ['name' => 'x', 'connection' => 'device', 'paper' => 'a4'])->assertSessionHasErrors('paper');
        $p = $this->addPrinter(['name' => 'الإيصالات', 'connection' => 'device', 'host' => '10.0.0.1', 'paper' => 'thermal58']);
        $this->assertSame(['device', null, null, '58'], [$p->connection, $p->host, $p->device_name, $p->format()]);
        $this->assertFalse($p->needsAgent());
        $this->assertTrue($p->queues());
        $this->actingAs($this->owner)->get(route('printers.index'))->assertOk()->assertSee('data-pair-state="'.$p->id.'"', false)->assertSee(__('ربط بهذا الجهاز'));

        Printing::save($this->register->loadMissing('branch'), ['invoice' => ['printer_id' => $p->id, 'mode' => 'direct']]);
        $cfg = Printing::client($this->register, $this->owner);
        $this->assertSame('device', $cfg['printers'][$p->id]['connection']);
        $this->assertTrue($cfg['agent']);

        $net = $this->addPrinter(['name' => 'الشبكة']);
        $this->actingAs($this->owner)->put(route('restaurant.stations.main'), ['receive' => 'printer', 'printer_id' => $p->id])->assertSessionHasNoErrors();
        $this->send()->assertCreated();
        PrintJob::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'printer_id' => $net->id, 'document' => 'kitchen', 'title' => 'n', 'url' => '/x', 'status' => 'queued']);
        $claim = fn (array $data) => $this->actingAs($this->owner)->postJson(route('print-jobs.claim'), ['branch' => $this->register->branch_id] + $data)->assertOk();
        // جهاز بلا وسيط ولا طابعة مربوطة لا يأخذ شيئًا، والمربوطة به يأخذ تذكرتها وحدها
        $claim(['agent' => false])->assertJsonCount(0, 'jobs');
        $claim(['agent' => false, 'device' => [$p->id + 1000]])->assertJsonCount(0, 'jobs');
        $mine = $claim(['agent' => false, 'device' => [$p->id]])->assertJsonCount(1, 'jobs');
        $this->assertSame($p->id, $mine->json('jobs.0.printer.id'));
        $this->actingAs($this->owner)->postJson($mine->json('jobs.0.result_url'), ['status' => 'printed', 'via' => 'serial'])->assertOk();
        $job = PrintJob::find($mine->json('jobs.0.id'));
        $this->assertSame(['printed', 'serial'], [$job->status, $job->via]);
        $this->assertNotNull($p->fresh()->last_ok_at);
        // الوسيط يأخذ تذكرة الشبكة فقط
        $claim([])->assertJsonCount(1, 'jobs')->assertJsonPath('jobs.0.printer.id', $net->id);

        // إعادة الطباعة من السجل تعيدها إلى الطابور، وسجل الطباعة من المتصفح يقبل usb
        $this->actingAs($this->owner)->post(route('printers.retry', $job->id))->assertRedirect();
        $this->assertSame(2, PrintJob::where('printer_id', $p->id)->count());
        $this->actingAs($this->owner)->postJson(route('print-jobs.log'), ['register' => $this->register->public_id, 'printer_id' => $p->id, 'document' => 'invoice', 'title' => 'f', 'url' => '/invoices/1/print', 'copies' => 1, 'status' => 'printed', 'via' => 'usb'])->assertSuccessful();
    }

    public function test_qz_signing_without_platform_key(): void
    {
        $this->actingAs($this->owner)->get(route('print-jobs.qz-cert'))->assertOk()->assertContent('');
        $this->actingAs($this->owner)->post(route('print-jobs.qz-sign'), ['request' => 'abc'])->assertNotFound();

        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        openssl_pkey_export($key, $pem);
        config(['services.qz.private_key' => $pem, 'services.qz.certificate' => "-----BEGIN CERTIFICATE-----\nX\n-----END CERTIFICATE-----"]);
        $sig = $this->actingAs($this->owner)->post(route('print-jobs.qz-sign'), ['request' => 'abc'])->assertOk()->getContent();
        $pub = openssl_pkey_get_details($key)['key'];
        $this->assertSame(1, openssl_verify('abc', base64_decode($sig), $pub, OPENSSL_ALGO_SHA512));
    }
}
