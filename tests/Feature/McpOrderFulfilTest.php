<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\McpChange;
use App\Models\McpGrant;
use App\Models\OnlineOrder;
use App\Models\OnlinePayment;
use App\Models\OnlineStore;
use App\Models\OrderDeliverable;
use App\Models\OrderUpload;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** TAS-2928: ربط «تنفيذ الطلبات بلا بيانات العملاء» — ينشئ المنتج الرقمي ويُكمل الطلب ويسلّمه، ولا يرى بيانات العميل */
class McpOrderFulfilTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private const REDIRECT = 'https://chatgpt.com/connector_platform_oauth_redirect';

    /** بيانات العميل التي لا يجوز أن تظهر في نتائج الربط المُقنَّع */
    private const PERSONAL = ['نورة القحطاني', '0551112299', '551112299', 'noura@example.com', 'حي الملقا شارع 12', 'noura-id.jpg', '0559998877'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        Mail::fake();
        Storage::fake('local');
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $this->register = CashRegister::with('openSession')->whereHas('openSession')->first();
        OnlineStore::where('establishment_id', $this->owner->establishment_id)->delete();
    }

    private function connect(array $scopes): string
    {
        $client = $this->postJson('/oauth/register', ['client_name' => 'ChatGPT', 'redirect_uris' => [self::REDIRECT]])->assertCreated()->json('client_id');
        $verifier = str_repeat('v', 50);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $params = ['response_type' => 'code', 'client_id' => $client, 'redirect_uri' => self::REDIRECT, 'code_challenge' => $challenge, 'code_challenge_method' => 'S256', 'state' => 's', 'scope' => implode(' ', $scopes)];
        $location = $this->actingAs($this->owner)->post('/oauth/authorize', $params + ['decision' => 'approve', 'scopes' => $scopes, 'needs_approval' => 0])->headers->get('Location');
        auth()->logout();
        parse_str(parse_url($location, PHP_URL_QUERY), $q);

        return $this->post('/oauth/token', ['grant_type' => 'authorization_code', 'code' => $q['code'], 'client_id' => $client, 'redirect_uri' => self::REDIRECT, 'code_verifier' => $verifier])->assertOk()->json('access_token');
    }

    private function tool(string $token, string $name, array $args = []): array
    {
        $res = $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $args]])->assertOk();

        return ['error' => $res->json('result.isError'), 'data' => json_decode($res->json('result.content.0.text'), true), 'raw' => $res->json('result.content.0.text')];
    }

    private function ok(string $token, string $name, array $args = []): array
    {
        $r = $this->tool($token, $name, $args);
        $this->assertFalse($r['error'], $name.': '.$r['raw']);

        return $r['data'];
    }

    private function assertNoPersonalData(string $json): void
    {
        $plain = json_encode(json_decode($json, true), JSON_UNESCAPED_UNICODE);
        foreach (self::PERSONAL as $secret) {
            $this->assertStringNotContainsString($secret, $plain, 'تسرّب: '.$secret);
        }
    }

    private function store(): OnlineStore
    {
        config(['hyperpay.mode' => 'simulator', 'hyperpay.token' => null, 'hyperpay.entities' => ['mada' => null, 'card' => null, 'applepay' => null]]);
        DB::table('addon_prices')->where('addon_key', 'store_online_payment')->delete();

        return OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'fulfil-shop', 'name' => 'متجر التنفيذ', 'is_active' => true, 'pickup' => true, 'delivery' => true, 'addons' => ['store_online_payment'], 'payments_status' => 'approved']);
    }

    /** طلب رقمي يدفعه العميل بالبطاقة (المحاكي)، ومعه ملاحظة ونموذج طلب فيهما بياناته ومرفق */
    private function paidOrder(OnlineStore $store, Product $p): OnlineOrder
    {
        Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'is_customer' => true, 'name' => 'نورة القحطاني', 'phone' => '0551112299', 'email' => 'noura@example.com']);
        $res = $this->postJson(route('store.order', $store->slug), ['name' => 'نورة القحطاني', 'phone' => '0551112299', 'fulfilment' => 'pickup', 'consent' => 1, 'items' => [['product_id' => $p->id, 'quantity' => 1]], 'payment' => 'card'])->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        // نموذج الطلب كما عبّأه العميل عند الطلب (BUG-5113: ينتظر عملًا من المتجر فلا يكتمل وحده بعد الدفع)
        $upload = OrderUpload::create(['token' => OrderUpload::newToken(), 'establishment_id' => $store->establishment_id, 'online_store_id' => $store->id, 'product_id' => $p->id, 'field_key' => 'f2',
            'owner' => 's:test', 'online_order_id' => $order->id, 'path' => 'order-uploads/x.jpg', 'name' => 'noura-id.jpg', 'mime' => 'image/jpeg', 'size' => 10]);
        $order->update(['notes' => 'اتصلوا على 0559998877 أو noura@example.com', 'address' => 'حي الملقا شارع 12']);
        $order->items()->first()->update(['form' => ['fields' => [
            ['key' => 'f1', 'type' => 'text', 'label' => 'الإهداء', 'value' => 'إلى نورة القحطاني 0551112299'],
            ['key' => 'f2', 'type' => 'file', 'label' => 'صورة', 'files' => [['token' => $upload->token, 'name' => 'noura-id.jpg', 'size' => 10]]],
        ]]]);
        $this->confirmCard($order);
        $pay = OnlinePayment::where('online_order_id', $order->id)->sole();
        $this->get($res->json('url'))->assertOk();
        $this->postJson('/payments/simulator/'.$pay->checkout_id, ['number' => '4111 1111 1111 1111', 'month' => '12', 'year' => '2031'])->assertOk();
        $this->get(route('store.pay.result', [$order->public_token, $pay->public_id]));

        return $order->fresh();
    }

    public function test_fulfil_scope_lists_only_its_tools_and_creates_digital_products_only(): void
    {
        $token = $this->connect(['orders.fulfil']);
        $names = array_column($this->withHeader('Authorization', 'Bearer '.$token)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->json('result.tools'), 'name');
        foreach (['list_online_orders', 'get_online_order', 'update_order_status', 'deliver_order_file', 'complete_order', 'save_product', 'configure_digital_delivery', 'upload_digital_product', 'list_products', 'get_order_form', 'create_upload_link', 'undo_change'] as $t) {
            $this->assertContains($t, $names, $t);
        }
        foreach (['update_store_design', 'save_category', 'list_categories', 'update_payment_settings', 'save_order_field', 'dashboard_summary'] as $t) {
            $this->assertNotContains($t, $names, $t);
        }

        // منتج غير رقمي: لا إنشاء ولا تعديل ولا تحويل
        $stock = Product::where('establishment_id', $this->owner->establishment_id)->whereNull('parent_id')->where('type', 'stock')->orderBy('id')->firstOrFail();
        $this->assertTrue($this->tool($token, 'save_product', ['name' => 'كوب', 'price' => 10])['error']);
        $this->assertTrue($this->tool($token, 'save_product', ['product' => $stock->public_id, 'price' => 1])['error']);
        $this->assertTrue($this->tool($token, 'configure_digital_delivery', ['product' => $stock->public_id, 'kind' => 'file'])['error']);
        $this->assertNotEquals(1, (float) $stock->fresh()->price);

        // منتج رقمي: إنشاء وتعديل وضبط ورفع ملف
        $id = $this->ok($token, 'save_product', ['name' => 'دليل التصميم', 'price' => 49, 'digital_kind' => 'file'])['product_id'];
        $p = Product::where('public_id', $id)->firstOrFail();
        $this->assertSame(['digital', 'file'], [$p->type, $p->digital_kind]);
        $this->ok($token, 'save_product', ['product' => $id, 'price' => 59]);
        $this->ok($token, 'configure_digital_delivery', ['product' => $id, 'kind' => 'file', 'max_downloads' => 3]);
        $this->ok($token, 'upload_digital_product', ['product' => $id, 'content_base64' => base64_encode('%PDF-1.4 guide'), 'filename' => 'guide.pdf']);
        $this->assertEquals(59, (float) $p->fresh()->price);
        $this->assertSame('guide.pdf', $p->fresh()->digital['file_name']);
        // الجاهزية (BUG-5113): «يُجهَّز بعد الطلب» ثم العودة إلى جاهز، والملف المرفوع باقٍ
        $this->ok($token, 'configure_digital_delivery', ['product' => $id, 'kind' => 'file', 'prep' => 'prepare']);
        $this->assertSame(['prepare', 'guide.pdf'], [$p->fresh()->digital['prep'], $p->fresh()->digital['file_name']]);
        $this->ok($token, 'configure_digital_delivery', ['product' => $id, 'kind' => 'file', 'prep' => 'ready']);
        $this->assertArrayNotHasKey('prep', $p->fresh()->digital);
    }

    public function test_masked_orders_never_show_customer_details_and_the_whole_digital_order_completes(): void
    {
        $token = $this->connect(['orders.fulfil']);
        $store = $this->store();
        $id = $this->ok($token, 'save_product', ['name' => 'دليل التصميم', 'price' => 49, 'digital_kind' => 'file'])['product_id'];
        $this->ok($token, 'upload_digital_product', ['product' => $id, 'content_base64' => base64_encode('%PDF-1.4 guide'), 'filename' => 'guide.pdf']);
        $p = Product::where('public_id', $id)->firstOrFail();
        $p->update(['tax_rate_id' => null, 'vat_rate' => null]);
        $order = $this->paidOrder($store, $p);
        $this->assertTrue((bool) $order->paid_online);
        $code = Party::where('phone', '0551112299')->value('code');

        $list = $this->tool($token, 'list_online_orders');
        $this->assertFalse($list['error']);
        $this->assertNoPersonalData($list['raw']);
        $this->assertSame($code, $list['data']['orders'][0]['customer_code']);
        $this->assertSame(0, $this->ok($token, 'list_online_orders', ['search' => '0551112299'])['total']); // لا بحث بالجوال
        $this->assertSame(1, $this->ok($token, 'list_online_orders', ['search' => $order->number])['total']);

        $get = $this->tool($token, 'get_online_order', ['order' => $order->number]);
        $this->assertFalse($get['error']);
        $this->assertNoPersonalData($get['raw']);
        $this->assertSame($code, $get['data']['customer_code']);
        $this->assertArrayNotHasKey('address', $get['data']);
        $this->assertSame('دليل التصميم', $get['data']['items'][0]['name']);
        $this->assertSame('الإهداء', $get['data']['items'][0]['order_form'][0]['label']);
        $this->assertIsString($get['data']['items'][0]['order_form'][1]['files']); // عدد المرفقات فقط بلا أسماء ولا روابط

        // التنفيذ: قبول، ثم تسليم ملف ورابط، ثم إكمال بفاتورة
        $this->assertSame('accepted', $this->ok($token, 'update_order_status', ['order' => $order->number, 'status' => 'accepted'])['status']);
        $this->ok($token, 'deliver_order_file', ['order' => $order->number, 'item' => 1, 'content_base64' => base64_encode('%PDF-1.4 final'), 'filename' => 'final.pdf', 'note' => 'النسخة النهائية']);
        $this->ok($token, 'deliver_order_file', ['order' => $order->number, 'link' => 'https://drive.example.com/folder/abc', 'name' => 'مجلد المصادر']);
        $this->assertTrue($this->tool($token, 'deliver_order_file', ['order' => $order->number, 'link' => 'http://insecure.example.com'])['error']);
        $done = $this->ok($token, 'complete_order', ['order' => $order->number]);
        $this->assertSame('completed', $order->fresh()->status);
        $this->assertSame($done['invoice'], Invoice::where('online_order_id', $order->id)->value('number'));
        $this->assertTrue($this->tool($token, 'complete_order', ['order' => $order->number])['error']); // مرة واحدة

        // العميل يرى الملفات في صفحة طلبه ويحمّلها، والتاجر يراها في صفحة الطلب
        $file = OrderDeliverable::where('online_order_id', $order->id)->where('kind', 'file')->sole();
        $this->get(route('store.track', $order->public_token))->assertOk()->assertSee('ما سلّمه المتجر لطلبك')->assertSee('final.pdf')->assertSee('https://drive.example.com/folder/abc', false);
        $this->get(route('store.deliverable', $file->token))->assertOk()->assertDownload('final.pdf');
        $this->assertSame(1, $file->fresh()->downloads);
        $this->actingAs($this->owner)->get(route('online-orders.show', $order))->assertOk()->assertSee('تسليم العمل للعميل')->assertSee('مجلد المصادر');

        // كل خطوة في سجل المساعد، ولا يُتراجع عنها
        $logged = McpChange::where('target_type', 'order')->where('target_id', $order->id)->pluck('tool')->all();
        $this->assertSame(['update_order_status', 'deliver_order_file', 'deliver_order_file', 'complete_order'], $logged);
        $this->assertNoPersonalData(json_encode($this->ok($token, 'list_changes')));
        $change = McpChange::where('tool', 'complete_order')->sole();
        $this->assertTrue($this->tool($token, 'undo_change', ['change' => $change->public_id])['error']);
    }

    public function test_service_with_digital_delivery_needs_a_file_first_and_unpaid_orders_stay_with_the_merchant(): void
    {
        $token = $this->connect(['orders.fulfil']);
        $store = $this->store();
        $service = Product::where('establishment_id', $this->owner->establishment_id)->whereNull('parent_id')->orderBy('id')->firstOrFail();
        $order = OnlineOrder::create(['establishment_id' => $store->establishment_id, 'online_store_id' => $store->id, 'branch_id' => $store->branch_id, 'location_id' => $store->location_id,
            'number' => 'W-FUL-2', 'customer_name' => 'نورة القحطاني', 'customer_phone' => '0551112299', 'fulfilment' => 'pickup', 'status' => 'new', 'subtotal' => 100, 'total' => 100]);
        $order->items()->create(['product_id' => $service->id, 'name' => 'تصميم شعار', 'quantity' => 1, 'price' => 100, 'line_total' => 100, 'form' => ['delivery' => 'digital', 'fields' => []]]);

        $this->assertStringContainsString('deliver_order_file', $this->tool($token, 'complete_order', ['order' => 'W-FUL-2'])['data']['error']);
        $this->ok($token, 'deliver_order_file', ['order' => 'W-FUL-2', 'link' => 'https://files.example.com/logo']);
        $this->assertStringContainsString('غير مدفوع', $this->tool($token, 'complete_order', ['order' => 'W-FUL-2'])['data']['error']);
        $this->assertSame('new', $order->fresh()->status);

        // الطلب الذي لم يكتمل دفعه لا يظهر للربط المُقنَّع
        $order->update(['status' => 'pending_payment']);
        $this->assertTrue($this->tool($token, 'get_online_order', ['order' => 'W-FUL-2'])['error']);
    }

    public function test_attachments_need_the_merchant_permission_and_full_order_scope_still_sees_the_customer(): void
    {
        $store = $this->store();
        $p = Product::where('establishment_id', $this->owner->establishment_id)->whereNull('parent_id')->where('type', 'stock')->orderBy('id')->firstOrFail();
        $p->update(['type' => 'digital', 'digital_kind' => 'license', 'tax_rate_id' => null, 'vat_rate' => null]);
        $order = $this->paidOrder($store, $p);

        $files = $this->connect(['orders.fulfil', 'orders.files']);
        $row = $this->ok($files, 'get_online_order', ['order' => $order->number])['items'][0]['order_form'][1]['files'][0];
        $this->assertSame('noura-id.jpg', $row['name']);
        $this->assertStringContainsString('/order-files/', $row['url']);
        $this->assertArrayNotHasKey('customer', $this->ok($files, 'get_online_order', ['order' => $order->number]));

        $full = $this->connect(['orders.read']);
        $d = $this->ok($full, 'get_online_order', ['order' => $order->number]);
        $this->assertSame('نورة القحطاني', $d['customer']['name']);
        $this->assertSame('حي الملقا شارع 12', $d['address']);
        $this->assertFalse(in_array('complete_order', array_column($this->withHeader('Authorization', 'Bearer '.$full)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->json('result.tools'), 'name'), true));
    }

    public function test_merchant_permission_changes_and_revocation_are_logged(): void
    {
        $this->connect(['orders.read']);
        $grant = McpGrant::latest('id')->firstOrFail();
        $this->actingAs($this->owner)->put(route('ai-assistants.update', $grant), ['scopes' => ['orders.fulfil'], 'needs_approval' => 0])->assertSessionHas('status');
        $log = McpChange::where('target_type', 'access')->sole();
        $this->assertSame(['orders.fulfil'], $log->after['scopes']);
        $this->assertStringContainsString('تنفيذ الطلبات بلا بيانات العملاء', $log->summary);
        $this->assertStringContainsString('طلبات المتجر', $log->summary);
        $this->actingAs($this->owner)->post(route('ai-assistants.changes', $log), ['action' => 'undo'])->assertSessionHas('error');
        $this->actingAs($this->owner)->get(route('ai-assistants.index', ['tab' => 'history']))->assertOk()->assertSee('صلاحيات الربط');

        // حفظ بلا تغيير لا يكرر السجل، والإلغاء يُسجَّل
        $this->actingAs($this->owner)->put(route('ai-assistants.update', $grant), ['scopes' => ['orders.fulfil'], 'needs_approval' => 0]);
        $this->assertSame(1, McpChange::where('target_type', 'access')->count());
        $this->actingAs($this->owner)->delete(route('ai-assistants.destroy', $grant));
        $this->assertSame(['update_access', 'revoke'], McpChange::where('target_type', 'access')->orderBy('id')->pluck('tool')->all());
    }
}
