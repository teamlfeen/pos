<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\OrderUpload;
use App\Models\Product;
use App\Models\User;
use App\Services\OrderForms;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * نموذج الطلب لكل منتج (TAS-2924): حقول مخصصة بشروط إظهار، ومرفقات خاصة، وخدمات إضافية مسعّرة (ثابت، لكل وحدة، نسبة)،
 * والطلب المستعجل وإعدادات التنفيذ، والسعر يحسبه الخادم وحده، والنسخة تُحفظ في الطلب وتظهر للإدارة، وأدوات MCP.
 */
class ProductOrderFormTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    private Product $lesson;

    private const REDIRECT = 'https://claude.ai/api/mcp/auth_callback';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        Storage::fake('local');
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $est = $this->owner->establishment_id;
        OnlineStore::where('establishment_id', $est)->delete();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $est, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'haa-store', 'name' => 'هاء', 'is_active' => true, 'pickup' => true, 'delivery' => false]);
        $this->lesson = Product::create(['establishment_id' => $est, 'name' => 'باقة الدرس التطبيقي', 'name_en' => 'Practical lesson package', 'type' => 'service', 'unit' => 'pcs',
            'price' => 350, 'cost' => 0, 'sku' => 'LESSON-T', 'is_active' => true, 'is_sellable' => true]);
        $this->lesson->update(['order_form' => OrderForms::normalize($this->sample(), $est, $this->lesson->id)]);
        $this->lesson->refresh();
    }

    /** نموذج «باقة الدرس التطبيقي»: المرحلة (قائمة)، والموضوع (إلزامي)، والتصميم المخصص بشرط، وموعد، وعدد الطلاب، ومرفقات، وخدمات */
    private function sample(): array
    {
        return [
            'fields' => [
                ['key' => 'stage', 'type' => 'select', 'label' => 'المرحلة الدراسية', 'label_en' => 'Stage', 'required' => true, 'options' => [
                    ['key' => 'pri', 'label' => 'ابتدائي', 'price' => 0], ['key' => 'sec', 'label' => 'ثانوي', 'price' => 50]]],
                ['key' => 'topic', 'type' => 'text', 'label' => 'موضوع الدرس', 'required' => true],
                ['key' => 'style', 'type' => 'select', 'label' => 'التصميم', 'required' => true, 'options' => [['key' => 'ready', 'label' => 'جاهز', 'price' => 0], ['key' => 'custom', 'label' => 'تصميم', 'price' => 30]]],
                ['key' => 'brief', 'type' => 'textarea', 'label' => 'وصف التصميم', 'required' => true, 'show_if' => ['field' => 'style', 'values' => ['custom']]],
                ['key' => 'tools', 'type' => 'multi', 'label' => 'الوسائل', 'options' => [['key' => 'ppt', 'label' => 'عرض تقديمي', 'price' => 20], ['key' => 'ws', 'label' => 'أوراق عمل', 'price' => 0]]],
                ['key' => 'at', 'type' => 'datetime', 'label' => 'موعد التسليم'],
                ['key' => 'kids', 'type' => 'number', 'label' => 'عدد الطلاب', 'min' => 1, 'max' => 40],
                ['key' => 'docs', 'type' => 'file', 'label' => 'ملفات المنهج', 'max' => 3],
            ],
            'addons' => [
                ['key' => 'print', 'name' => 'طباعة', 'pricing' => 'fixed', 'price' => 25],
                ['key' => 'pages', 'name' => 'صفحات إضافية', 'pricing' => 'unit', 'price' => 10, 'max_qty' => 5, 'unit' => 'صفحة'],
                ['key' => 'vip', 'name' => 'مراجعة خبير', 'pricing' => 'percent', 'price' => 10],
            ],
            'settings' => ['lead_days' => 5, 'rush' => ['on' => true, 'percent' => 30, 'days' => 2], 'free_revisions' => 2, 'delivery' => 'digital', 'button' => 'أضف الباقة'],
        ];
    }

    private function line(array $form, float $qty = 1): array
    {
        return ['product_id' => $this->lesson->id, 'quantity' => $qty, 'form' => $form];
    }

    private function order(array $items)
    {
        return $this->postJson(route('store.order', $this->store->slug), ['name' => 'سارة', 'phone' => '0551112223', 'fulfilment' => 'pickup', 'consent' => 1, 'items' => $items]);
    }

    public function test_normalize_generates_keys_validates_labels_and_drops_bad_conditions(): void
    {
        $est = $this->owner->establishment_id;
        $form = OrderForms::normalize(['fields' => [
            ['type' => 'select', 'label' => 'النوع', 'options' => [['label' => 'أ'], ['label' => 'ب', 'price' => 5]]],
            ['type' => 'text', 'label' => 'اسم', 'show_if' => ['field' => 'nope', 'values' => ['x']]],
        ], 'settings' => ['related' => [$this->lesson->id, 999999]]], $est, $this->lesson->id);
        $this->assertMatchesRegularExpression('/^[a-z0-9]{6}$/', $form['fields'][0]['key']);
        $this->assertCount(2, $form['fields'][0]['options']);
        $this->assertNull($form['fields'][1]['show_if']);
        $this->assertSame([], $form['settings']['related']); // نفسه ومنتج غير موجود
        $this->assertNull(OrderForms::normalize([], $est));

        $this->expectException(ValidationException::class);
        OrderForms::normalize(['fields' => [['type' => 'select', 'label' => 'بلا خيارات', 'options' => []]]], $est);
    }

    public function test_merchant_builds_the_form_on_its_own_page(): void
    {
        $p = Product::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'تصميم شعار', 'type' => 'service', 'unit' => 'pcs', 'price' => 0, 'cost' => 0, 'sku' => 'LOGO-T', 'is_active' => true]);
        $this->actingAs($this->owner)->get(route('products.order-form', $p))->assertOk()->assertSee('id="ofForm"', false)->assertSee('حقول الطلب')->assertSee('الخدمات الإضافية')->assertSee('إعدادات التنفيذ');
        $json = json_encode(['fields' => [['type' => 'select', 'label' => 'الشكل', 'required' => true, 'options' => [['label' => 'جاهز', 'price' => 0], ['label' => 'تصميم', 'price' => 30]]]],
            'addons' => [['name' => 'ملف مفتوح', 'pricing' => 'fixed', 'price' => 40]], 'settings' => ['lead_days' => 3, 'related' => [$this->lesson->id]]]);
        $this->actingAs($this->owner)->put(route('products.order-form.update', $p), ['form_json' => $json])->assertRedirect()->assertSessionHas('status');
        $f = $p->fresh()->order_form;
        $this->assertSame('الشكل', $f['fields'][0]['label']);
        $this->assertEquals(30, $f['fields'][0]['options'][1]['price']);
        $this->assertSame([$this->lesson->id], $f['settings']['related']);
        // خطأ في التحقق يعود برسالة ولا يحفظ
        $this->actingAs($this->owner)->put(route('products.order-form.update', $p), ['form_json' => json_encode(['addons' => [['name' => '', 'price' => 5]]])])->assertSessionHasErrors('addons.0.name');
        $this->assertSame('الشكل', $p->fresh()->order_form['fields'][0]['label']);
        // نافذة الصنف فيها رابط الصفحة
        $this->assertSame(route('products.order-form', $p), $p->fresh()->formValues()['order_form_url']);
    }

    public function test_product_page_shows_fields_attachments_addons_rush_and_estimated_total(): void
    {
        $this->get(route('store.product', [$this->store->slug, $this->lesson->public_id]))->assertOk()
            ->assertSee('data-order-form', false)->assertSee('المرحلة الدراسية')->assertSee('+50.00', false)->assertSee('مجانًا')
            ->assertSee('data-show-if', false)->assertSee('ملفات المنهج')->assertSee('حتى 3 ملفات')
            ->assertSee('صفحات إضافية')->assertSee('+10٪', false)->assertSee('طلب مستعجل')->assertSee('+30٪', false)
            ->assertSee('الإجمالي التقديري')->assertSee('id="ofTotal"', false)->assertSee('5 أيام')->assertSee(json_encode('أضف الباقة'), false)
            ->assertSee('تفاصيل الطلب')->assertSee('المرفقات');
        // حقل إلزامي: البطاقة لا تضيف مباشرة، والعرض السريع يفتح الصفحة
        $this->get(route('store.products', $this->store->slug))->assertOk()->assertDontSee('data-add="'.$this->lesson->id.'"', false);
        $this->getJson(route('store.quick', [$this->store->slug, $this->lesson->public_id]))->assertOk()->assertJsonPath('form', true);
        // بالإنجليزية
        $this->followingRedirects()->get(route('store.product', [$this->store->slug, $this->lesson->public_id]).'?lang=en')->assertOk()->assertSee('Stage')->assertSee('Estimated total');
    }

    public function test_server_prices_options_addons_and_rush_and_ignores_the_browser_price(): void
    {
        $form = ['f' => ['stage' => 'sec', 'topic' => 'الكسور', 'style' => 'custom', 'brief' => 'ألوان هادئة', 'tools' => ['ppt', 'ws']],
            'a' => ['print' => 1, 'pages' => 2, 'vip' => 1], 'rush' => true];
        $r = $this->postJson(route('store.quote', $this->store->slug), ['items' => [$this->line($form) + ['plus' => 0, 'price' => 1]]])->assertOk();
        // 350 + 50 + 30 + 20 + 25 + 2×10 + 10٪ (35) + 30٪ (105) = 635 قبل الضريبة حسب إعداد المنشأة
        $plain = $this->postJson(route('store.quote', $this->store->slug), ['items' => [$this->line([])]])->json('subtotal');
        $this->assertEqualsWithDelta($plain * 635 / 350, $r->json('subtotal'), 0.02);
        $this->assertStringContainsString('طلب مستعجل', $r->json('lines.0.mods'));

        // كمية أكبر من المسموح، وخيار غير موجود
        $this->postJson(route('store.quote', $this->store->slug), ['items' => [$this->line(['a' => ['pages' => 9]])]])->assertStatus(422);
        $this->postJson(route('store.quote', $this->store->slug), ['items' => [$this->line(['f' => ['stage' => 'xx']])]])->assertStatus(422);
    }

    public function test_order_enforces_required_and_conditional_fields_and_saves_the_snapshot(): void
    {
        // الموضوع ناقص
        $this->order([$this->line(['f' => ['stage' => 'pri', 'style' => 'ready']])])->assertStatus(422)->assertJsonFragment(['أكمل «موضوع الدرس» في «باقة الدرس التطبيقي».']);
        // «وصف التصميم» يُطلب فقط مع «تصميم»
        $this->order([$this->line(['f' => ['stage' => 'pri', 'topic' => 'الجمع', 'style' => 'custom']])])->assertStatus(422);
        // التاريخ غير الصحيح والرقم خارج الحد
        $this->order([$this->line(['f' => ['stage' => 'pri', 'topic' => 'الجمع', 'style' => 'ready', 'at' => '2026-13-40T10:00']])])->assertStatus(422);
        $this->order([$this->line(['f' => ['stage' => 'pri', 'topic' => 'الجمع', 'style' => 'ready', 'kids' => 99]])])->assertStatus(422);

        $this->order([$this->line(['f' => ['stage' => 'pri', 'topic' => 'الجمع', 'style' => 'ready', 'brief' => 'يُتجاهل لأنه مخفي', 'at' => '2026-12-20T09:30', 'kids' => 25], 'a' => ['pages' => 3]])])->assertCreated();
        $item = OnlineOrder::latest('id')->first()->items->first();
        $this->assertEquals(380, (float) $item->price); // 350 + 3×10
        $labels = array_column($item->form['fields'], 'label');
        $this->assertSame(['المرحلة الدراسية', 'موضوع الدرس', 'التصميم', 'موعد التسليم', 'عدد الطلاب'], $labels);
        $this->assertSame('2026-12-20 09:30', $item->form['fields'][3]['value']);
        $this->assertSame(5, $item->form['lead_days']);
        $this->assertSame('صفحات إضافية × 3', collect($item->modifiers)->firstWhere('form', 'addon')['name']);

        // المستعجل يغيّر مدة التنفيذ، والسطر نفسه بنموذج مختلف سطر مستقل
        $this->order([$this->line(['f' => ['stage' => 'pri', 'topic' => 'أ', 'style' => 'ready'], 'rush' => true]), $this->line(['f' => ['stage' => 'pri', 'topic' => 'ب', 'style' => 'ready']])])->assertCreated();
        $o = OnlineOrder::latest('id')->first();
        $this->assertCount(2, $o->items);
        $this->assertSame(2, $o->items[0]->form['lead_days']);
        $this->assertEquals(455, (float) $o->items[0]->price); // 350 + 30٪

        // الإدارة ترى التفاصيل
        $this->actingAs($this->owner)->get(route('online-orders.show', $o))->assertOk()->assertSee('data-item-form', false)->assertSee('موضوع الدرس')->assertSee('طلب مستعجل');
    }

    public function test_attachments_are_private_owned_by_the_customer_and_linked_to_the_order(): void
    {
        $up = $this->post(route('store.form-upload', $this->store->slug), ['product_id' => $this->lesson->id, 'field' => 'docs', 'file' => UploadedFile::fake()->create('منهج.pdf', 120, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertCreated()->json();
        $this->assertSame('منهج.pdf', $up['name']);
        $row = OrderUpload::where('token', $up['token'])->first();
        Storage::disk('local')->assertExists($row->path);
        $this->assertStringStartsWith('order-uploads/', $row->path);

        // حقل ليس رفع ملفات، وامتداد غير مسموح
        $this->post(route('store.form-upload', $this->store->slug), ['product_id' => $this->lesson->id, 'field' => 'topic', 'file' => UploadedFile::fake()->create('a.pdf', 10)], ['Accept' => 'application/json'])->assertNotFound();
        $this->post(route('store.form-upload', $this->store->slug), ['product_id' => $this->lesson->id, 'field' => 'docs', 'file' => UploadedFile::fake()->create('x.exe', 10)], ['Accept' => 'application/json'])->assertStatus(422);

        $base = ['stage' => 'pri', 'topic' => 'الضرب', 'style' => 'ready'];
        $this->order([$this->line(['f' => $base + ['docs' => [$up['token']]]])])->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        $this->assertSame($order->id, $row->fresh()->online_order_id);
        $this->assertSame('منهج.pdf', $order->items->first()->form['fields'][3]['files'][0]['name']);

        // المرفق المربوط لا يُستعمل مرة أخرى، ورمز من جلسة أخرى مرفوض
        $this->order([$this->line(['f' => $base + ['docs' => [$up['token']]]])])->assertStatus(422);
        $other = OrderUpload::create(['token' => OrderUpload::newToken(), 'establishment_id' => $this->store->establishment_id, 'online_store_id' => $this->store->id, 'product_id' => $this->lesson->id,
            'field_key' => 'docs', 'owner' => 's:someone-else', 'path' => 'order-uploads/x.pdf', 'name' => 'x.pdf', 'size' => 1]);
        $this->order([$this->line(['f' => $base + ['docs' => [$other->token]]])])->assertStatus(422);

        // الإدارة تفتحه برابط موقّع فقط
        $this->actingAs($this->owner)->get(route('online-orders.show', $order))->assertOk()->assertSee('data-order-file', false)
            ->assertSee('<bdi dir="ltr">', false); // BUG-4405: اسم الملف لا ينعكس في السطر العربي
        $this->actingAs($this->owner)->get($row->fresh()->url())->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs($this->owner)->get(route('online-orders.file', $row->token))->assertForbidden();
        auth()->logout();
        $this->get($row->fresh()->url())->assertRedirect();

        // غير المربوط يُحذف بعد يومين
        $other->forceFill(['created_at' => now()->subDays(3)])->save();
        $this->artisan('model:prune', ['--model' => [OrderUpload::class]]);
        $this->assertNull($other->fresh());
        $this->assertNotNull($row->fresh());
    }

    public function test_variant_inherits_the_parent_form_and_the_page_rejects_variants(): void
    {
        $v = Product::create(['establishment_id' => $this->owner->establishment_id, 'parent_id' => $this->lesson->id, 'name' => 'باقة الدرس التطبيقي - مسائي', 'type' => 'service', 'unit' => 'pcs', 'price' => 400, 'cost' => 0, 'sku' => 'LESSON-T2', 'is_active' => true]);
        $this->assertSame('stage', OrderForms::of($v)['fields'][0]['key']);
        $this->actingAs($this->owner)->get(route('products.order-form', $v))->assertNotFound();
    }

    private function mcp(): string
    {
        $scopes = ['products.read', 'products.write', 'orders.read'];
        $client = $this->postJson('/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => [self::REDIRECT]])->assertCreated()->json('client_id');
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
        $data = json_decode($res->json('result.content.0.text'), true);
        $this->assertFalse((bool) $res->json('result.isError'), $name.': '.json_encode($data, JSON_UNESCAPED_UNICODE));

        return $data;
    }

    public function test_mcp_tools_add_edit_order_and_remove_fields_and_addons_with_undo(): void
    {
        $t = $this->mcp();
        $pid = $this->lesson->public_id;
        $this->assertSame('stage', $this->tool($t, 'get_order_form', ['product' => $pid])['form']['fields'][0]['key']);

        $r = $this->tool($t, 'save_order_field', ['product' => $pid, 'type' => 'select', 'label' => 'اللغة', 'required' => true, 'options' => [['label' => 'عربي'], ['label' => 'إنجليزي', 'price' => 15]], 'position' => 1]);
        $new = $r['form']['fields'][0];
        $this->assertSame('اللغة', $new['label']);
        $this->tool($t, 'save_order_field', ['product' => $pid, 'field' => 'topic', 'label' => 'عنوان الدرس']);
        $this->tool($t, 'save_order_addon', ['product' => $pid, 'name' => 'تسجيل فيديو', 'pricing' => 'percent', 'price' => 20]);
        $this->tool($t, 'update_order_settings', ['product' => $pid, 'lead_days' => 7, 'rush_on' => false, 'related' => []]);
        $this->tool($t, 'reorder_order_form', ['product' => $pid, 'addons' => ['vip', 'print']]);
        $f = $this->lesson->fresh()->order_form;
        $this->assertSame('عنوان الدرس', collect($f['fields'])->firstWhere('key', 'topic')['label']);
        $this->assertSame(['vip', 'print', 'pages'], array_slice(array_column($f['addons'], 'key'), 0, 3));
        $this->assertSame(7, $f['settings']['lead_days']);
        $this->assertFalse($f['settings']['rush']['on']);

        // حذف الحقل المصدر يلغي شرط الإظهار، والتراجع يعيده
        $r = $this->tool($t, 'remove_order_form_item', ['product' => $pid, 'kind' => 'field', 'key' => 'style']);
        $this->assertNull(collect($this->lesson->fresh()->order_form['fields'])->firstWhere('key', 'brief')['show_if']);
        $this->tool($t, 'undo_change', ['change' => $r['change_id']]);
        $this->assertSame('style', collect($this->lesson->fresh()->order_form['fields'])->firstWhere('key', 'brief')['show_if']['field']);
    }
}
