<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Category;
use App\Models\ModifierGroup;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Plan;
use App\Models\Product;
use App\Models\User;
use App\Platform\StoreProvisioner;
use App\Support\Gifting;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** محلات الهدايا والورد (TAS-2934): مواعيد التسليم، وبطاقة الإهداء، وصورة التسليم، والمناسبات، وخيارات الباقة المصورة */
class GiftingTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        Storage::fake('local');
        // الأربعاء 2 ديسمبر 2026 الساعة 9:30 صباحًا
        $this->travelTo(CarbonImmutable::parse('2026-12-02 09:30'));
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $est = $this->owner->establishment;
        $est->update(['addons' => ['gifting', 'promotions', 'online_store'], 'settings' => array_merge($est->settings ?? [], ['gifting' => [
            'windows' => [['from' => '10:00', 'to' => '13:00'], ['from' => '16:00', 'to' => '19:00']], 'lead_hours' => 3, 'days_ahead' => 5,
            'closed_days' => [5], 'capacity' => 2, 'required' => true, 'cards' => ['classic', 'floral', 'love'], 'anonymous' => true, 'photo' => true,
            'occasions' => [['key' => 'mothers', 'name' => 'عيد الأم', 'name_en' => "Mother's Day", 'from' => '11-28', 'to' => '12-05', 'card' => 'floral'],
                ['key' => 'grad', 'name' => 'التخرج', 'from' => '05-20', 'to' => '06-30']],
        ]])]);
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        OnlineStore::where('establishment_id', $est->id)->delete();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $est->id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'ward', 'name' => 'ورد الربيع', 'is_active' => true, 'pickup' => true, 'delivery' => true]);
        $this->product = Product::where('establishment_id', $est->id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereNull('parent_id')->firstOrFail();
        $this->product->update(['price' => 150, 'tax_rate_id' => null, 'vat_rate' => null]);
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->store->location_id, 'product_id' => $this->product->id], ['quantity' => 50]);
    }

    private function place(array $extra = [])
    {
        return $this->postJson(route('store.order', $this->store->slug), array_replace_recursive([
            'name' => 'سارة أحمد', 'phone' => '0551112233', 'fulfilment' => 'pickup', 'consent' => 1,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'gift' => ['name' => 'نورة', 'phone' => '0559998877', 'message' => 'كل عام وأنتِ بخير', 'from' => 'سارة', 'card' => 'love', 'occasion' => 'mothers'],
            'deliver_on' => '2026-12-02', 'deliver_window' => '16:00-19:00',
        ], $extra));
    }

    public function test_flower_shop_signup_starts_with_the_addon_categories_and_ready_bouquet_options(): void
    {
        $user = app(StoreProvisioner::class)->create(['store_name' => 'زهور الوادي', 'owner_name' => 'منى', 'email' => 'flowers@x.test', 'password' => 'Secret123', 'business_kind' => 'flowers'], Plan::firstOrFail());
        $est = $user->establishment;

        $this->assertContains('gifting', $est->addons);
        $this->assertTrue(Gifting::on($est));
        $this->assertEqualsCanonicalizing(['باقات', 'تنسيقات', 'صناديق هدايا', 'نباتات', 'مناسبات'], Category::where('establishment_id', $est->id)->pluck('name')->all());
        $groups = ModifierGroup::with('options')->where('establishment_id', $est->id)->orderBy('sort')->get();
        $this->assertSame(['التغليف', 'أضف لهديتك'], $groups->pluck('name')->all());
        $this->assertSame([1, 1], [$groups[0]->min_select, $groups[0]->max_select]);
        $this->assertSame(['شوكولاتة', 'بالون', 'عطر صغير', 'دبدوب'], $groups[1]->options->pluck('name')->all());
        // متجر عادي لا تظهر فيه مواعيد الهدايا
        $plain = app(StoreProvisioner::class)->create(['store_name' => 'بقالة', 'owner_name' => 'م', 'email' => 'g@x.test', 'password' => 'Secret123'], Plan::firstOrFail())->establishment;
        $this->assertFalse(Gifting::on($plain));
        $this->assertFalse(Gifting::on(tap($plain)->update(['addons' => null])));
    }

    public function test_calendar_respects_lead_time_closed_days_and_window_capacity(): void
    {
        $est = $this->owner->establishment->fresh();
        $cal = collect(Gifting::calendar($est, $this->store->id));
        // اليوم: نافذة الصباح تنتهي 13:00 وأقرب تجهيز 12:30 = أقل من ساعة، فتُغلق
        $today = $cal->firstWhere('date', '2026-12-02');
        $this->assertSame([false, true], array_column($today['windows'], 'ok'));
        // الجمعة 4 ديسمبر مغلقة، والحجز المسبق 5 أيام
        $this->assertSame(['2026-12-02', '2026-12-03', '2026-12-05', '2026-12-06', '2026-12-07'], $cal->pluck('date')->all());

        $this->place()->assertCreated();
        $this->place(['phone' => '0551112234'])->assertCreated();
        // السعة 2: النافذة امتلأت
        $this->place(['phone' => '0551112235'])->assertStatus(422)->assertJsonValidationErrors('gift.window');
        $full = collect(Gifting::calendar($est, $this->store->id))->firstWhere('date', '2026-12-02');
        $this->assertNull($full, 'اليوم كله ممتلئ فلا يظهر');
        // الملغي يحرر مكانه
        OnlineOrder::latest('id')->first()->update(['status' => 'cancelled']);
        $this->place(['phone' => '0551112235'])->assertCreated();
    }

    public function test_gift_order_keeps_slot_card_sender_and_occasion(): void
    {
        $url = $this->place(['fulfilment' => 'pickup'])->assertCreated()->json('url');
        $order = OnlineOrder::latest('id')->first();

        $this->assertSame('2026-12-02', $order->deliver_on->toDateString());
        $this->assertSame('16:00-19:00', $order->deliver_window);
        // MySQL يعيد ترتيب مفاتيح JSON
        $this->assertEquals(['name' => 'نورة', 'phone' => '0559998877', 'message' => 'كل عام وأنتِ بخير', 'from' => 'سارة', 'card' => 'love', 'occasion' => 'mothers'], $order->gift);
        $this->get($url)->assertOk()->assertSee('data-track-slot', false)->assertSee('4:00 م – 7:00 م')->assertSee('من: سارة');

        // قالب غير مفعّل يعود للأول، ومناسبة غير معروفة تُهمل، و«مجهول» يُحفظ
        $this->place(['phone' => '0551112299', 'gift' => ['card' => 'baby', 'occasion' => 'xx', 'anonymous' => true], 'deliver_on' => '2026-12-03', 'deliver_window' => '10:00-13:00'])->assertCreated();
        $g = OnlineOrder::latest('id')->first()->gift;
        $this->assertSame('classic', $g['card']);
        $this->assertArrayNotHasKey('occasion', $g);
        $this->assertTrue($g['anonymous']);
    }

    public function test_slot_is_required_for_gifts_and_validated(): void
    {
        $this->place(['deliver_on' => null, 'deliver_window' => null])->assertStatus(422)->assertJsonValidationErrors('gift.date');
        // الطلب العادي بلا هدية لا يحتاج موعدًا
        $this->place(['gift' => ['name' => ''], 'deliver_on' => null, 'deliver_window' => null])->assertCreated();
        // يوم مغلق، ونافذة فائتة، ونافذة غير موجودة
        foreach ([['2026-12-04', '10:00-13:00'], ['2026-12-02', '10:00-13:00'], ['2026-12-03', '09:00-10:00'], ['2026-12-20', '10:00-13:00']] as [$d, $w]) {
            $this->place(['deliver_on' => $d, 'deliver_window' => $w])->assertStatus(422)->assertJsonValidationErrors('gift.window');
        }
        // غير إجباري: الهدية تمر بلا موعد
        $est = $this->owner->establishment;
        $est->update(['settings' => array_replace_recursive($est->settings, ['gifting' => ['required' => false]])]);
        $this->place(['deliver_on' => null, 'deliver_window' => null])->assertCreated();
    }

    public function test_checkout_shows_slots_cards_and_occasions_only_for_gift_shops(): void
    {
        $this->get(route('store.checkout', $this->store->slug))->assertOk()
            ->assertSee('id="slotBox"', false)->assertSee('data-gift-on', false)->assertSee('name="g-card" value="love"', false)
            ->assertSee('عيد الأم')->assertDontSee('التخرج')->assertSee('"16:00-19:00"', false);

        $this->owner->establishment->update(['addons' => ['promotions', 'online_store']]);
        $this->get(route('store.checkout', $this->store->slug))->assertOk()->assertDontSee('id="slotBox"', false)->assertDontSee('data-gift-on', false);
        // ومتجر لا يعمل بالإضافة يقبل الطلب بلا موعد ويهمل الحقول
        $this->place(['deliver_on' => null, 'deliver_window' => null])->assertCreated();
        $o = OnlineOrder::latest('id')->first();
        $this->assertNull($o->deliver_on);
        $this->assertArrayNotHasKey('card', $o->gift);
    }

    public function test_merchant_schedule_card_print_and_delivery_photo_for_the_sender(): void
    {
        $url = $this->place(['gift' => ['anonymous' => true]])->assertCreated()->json('url');
        $order = OnlineOrder::latest('id')->first();
        $this->actingAs($this->owner);

        $this->get(route('gifting.index'))->assertOk()->assertSee('data-gift-order="'.$order->number.'"', false)->assertSee('4:00 م – 7:00 م')->assertSee('مجهول');
        $this->get(route('gifting.index', ['date' => '2026-12-03']))->assertOk()->assertSee('data-gift-empty', false);
        $this->get(route('gifting.card', $order))->assertOk()->assertSee('data-card="love"', false)->assertSee('كل عام وأنتِ بخير')->assertSee('مجهول')->assertDontSee('سارة')->assertDontSee('150');
        $this->get(route('gifting.card', [$order, 'card' => 'floral', 'size' => '10x15']))->assertOk()->assertSee('data-card="floral"', false)->assertSee('150mm 100mm')
            ->assertSee('zoom: var(--fit, 1)', false)->assertSee("setProperty('--fit'", false);
        $this->get(route('online-orders.show', $order))->assertOk()->assertSee('data-gift-card-print', false)->assertSee('data-order-slot', false);

        $this->post(route('gifting.photo', $order), ['photo' => UploadedFile::fake()->image('done.jpg', 800, 600)])->assertRedirect();
        $path = $order->fresh()->gift['photo'];
        Storage::disk('local')->assertExists($path);
        $this->get(route('gifting.photo.file', $order))->assertOk()->assertHeader('Content-Type', 'image/webp');
        auth()->logout();

        // المرسل يرى الصورة في صفحة طلبه
        $this->get($url)->assertOk()->assertSee('data-track-gift-photo', false);
        $this->get(route('store.gift-photo', $order->public_token))->assertOk();
        // إيقاف الإعداد يخفيها
        $est = $this->owner->establishment;
        $est->update(['settings' => array_replace_recursive($est->settings, ['gifting' => ['photo' => false]])]);
        $this->get(route('store.gift-photo', $order->public_token))->assertNotFound();

        $this->actingAs($this->owner)->delete(route('gifting.photo.destroy', $order))->assertRedirect();
        Storage::disk('local')->assertMissing($path);
        $this->assertArrayNotHasKey('photo', $order->fresh()->gift);
    }

    public function test_other_establishment_cannot_open_the_card_or_upload_a_photo(): void
    {
        $this->place()->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        $other = app(StoreProvisioner::class)->create(['store_name' => 'زهور أخرى', 'owner_name' => 'م', 'email' => 'o@x.test', 'password' => 'Secret123', 'business_kind' => 'flowers'], Plan::firstOrFail());
        $this->actingAs($other)->get(route('gifting.card', $order))->assertForbidden();
        $this->actingAs($other)->post(route('gifting.photo', $order), ['photo' => UploadedFile::fake()->image('x.jpg')])->assertForbidden();
        $this->actingAs($other)->get(route('gifting.index'))->assertOk()->assertDontSee($order->number);
    }

    public function test_settings_save_and_occasions_show_in_the_store_only_in_their_period(): void
    {
        $cat = Category::where('establishment_id', $this->owner->establishment_id)->firstOrFail();
        $this->actingAs($this->owner)->get(route('gifting.settings'))->assertOk()->assertSee('عيد الأم');
        $this->put(route('gifting.settings.save'), ['windows' => [['from' => '19:00', 'to' => '22:00'], ['from' => '09:00', 'to' => '12:00'], ['from' => '15:00', 'to' => '14:00']],
            'lead_hours' => 2, 'days_ahead' => 10, 'closed_days' => [5, 5], 'capacity' => '', 'required' => 1, 'cards' => ['minimal'], 'anonymous' => 0, 'photo' => 1,
            'occasions' => [['name' => 'عيد الأم', 'name_en' => "Mother's Day", 'from' => '12-01', 'to' => '12-10', 'category_id' => $cat->id, 'card' => 'floral'],
                ['name' => 'رأس السنة', 'from' => '12-25', 'to' => '01-05'], ['name' => '']]])->assertRedirect()->assertSessionHasNoErrors();
        $s = Gifting::settings($this->owner->establishment->fresh());
        $this->assertSame([['from' => '09:00', 'to' => '12:00'], ['from' => '19:00', 'to' => '22:00']], $s['windows']);
        $this->assertSame([5], $s['closed_days']);
        $this->assertNull($s['capacity']);
        $this->assertSame(['minimal'], $s['cards']);
        $this->assertFalse($s['anonymous']);
        $this->assertSame(['عيد الأم', 'رأس السنة'], array_column($s['occasions'], 'name'));
        // نافذة واحدة على الأقل، وقالب واحد على الأقل
        $this->put(route('gifting.settings.save'), ['windows' => [], 'lead_hours' => 1, 'days_ahead' => 3, 'cards' => ['classic']])->assertSessionHas('error');
        $this->put(route('gifting.settings.save'), ['windows' => [['from' => '09:00', 'to' => '12:00']], 'lead_hours' => 1, 'days_ahead' => 3, 'cards' => []])->assertSessionHas('error');
        auth()->logout();

        $this->get(route('store.show', $this->store->slug))->assertOk()->assertSee('data-occasion="o1"', false)->assertDontSee('data-occasion="o2"', false);
        $this->get(route('store.occasion', [$this->store->slug, 'o1']))->assertRedirect()->assertRedirectContains('c='.$cat->public_id)->assertRedirectContains('occ=o1');
        $this->get(route('store.occasion', [$this->store->slug, 'o2']))->assertNotFound();
        $this->get(route('store.products', [$this->store->slug, 'occ' => 'o1']))->assertOk()->assertSee('🎁 عيد الأم');
        // الفترة التي تعبر نهاية السنة
        $this->travelTo(CarbonImmutable::parse('2027-01-02 10:00'));
        $this->assertSame(['o2'], array_column(Gifting::activeOccasions($this->owner->establishment->fresh()), 'key'));
    }

    public function test_bouquet_options_have_images_shown_as_tiles_in_the_store(): void
    {
        $this->actingAs($this->owner)->get(route('restaurant.modifiers.index'))->assertOk(); // تفتح بإضافة الهدايا بلا إضافة المطعم
        $this->post(route('restaurant.modifiers.store'), ['name' => 'لون الورد', 'required' => 1, 'max_select' => 1, 'products' => [$this->product->id], 'options' => [
            ['name' => 'أحمر', 'price' => 0, 'image' => UploadedFile::fake()->image('red.png', 600, 600)],
            ['name' => 'أبيض', 'price' => 10],
        ]])->assertRedirect()->assertSessionHasNoErrors();
        $group = ModifierGroup::where('name', 'لون الورد')->with('options')->firstOrFail();
        $red = $group->options->firstWhere('name', 'أحمر');
        Storage::disk('local')->assertExists($red->image);
        $this->get($red->imageUrl())->assertOk()->assertHeader('Content-Type', 'image/webp');
        auth()->logout();
        $this->get(route('store.product', [$this->store->slug, $this->product]))->assertOk()->assertSee(basename($red->image), false);

        // إزالة الصورة
        $this->actingAs($this->owner)->put(route('restaurant.modifiers.update', $group), ['name' => 'لون الورد', 'required' => 1, 'max_select' => 1, 'products' => [$this->product->id], 'options' => [
            ['id' => $red->id, 'name' => 'أحمر', 'remove_image' => 1], ['name' => 'أبيض', 'price' => 10],
        ]])->assertRedirect();
        $this->assertNull($red->fresh()->image);
        Storage::disk('local')->assertMissing($red->image);
    }

    public function test_assistant_reads_and_updates_gifting_settings_and_lists_deliveries(): void
    {
        $this->place()->assertCreated();
        $cat = Category::where('establishment_id', $this->owner->establishment_id)->firstOrFail();
        $token = $this->connect(['store.read', 'store.manage', 'orders.read']);

        $get = $this->ok($token, 'get_gifting_settings');
        $this->assertSame(2, $get['capacity']);
        $this->assertSame('mothers', $get['occasions'][0]['key']);
        $this->assertArrayHasKey('category', $get['occasions'][0]);

        $dry = $this->ok($token, 'update_gifting_settings', ['capacity' => 5, 'dry_run' => true]);
        $this->assertSame(5, $dry['gifting']['capacity']);
        $this->assertSame(2, Gifting::settings($this->owner->establishment->fresh())['capacity']);

        $this->ok($token, 'update_gifting_settings', ['capacity' => 5, 'cards' => ['love'], 'occasions' => [['key' => 'mothers', 'name' => 'عيد الأم', 'from' => '12-01', 'to' => '12-09', 'category' => $cat->public_id]]]);
        $s = Gifting::settings($this->owner->establishment->fresh());
        $this->assertSame([5, ['love'], $cat->id], [$s['capacity'], $s['cards'], $s['occasions'][0]['category_id']]);
        $this->assertCount(2, $s['windows'], 'النوافذ لم تُرسل فبقيت');
        $this->assertTrue($this->tool($token, 'update_gifting_settings', ['windows' => [['from' => '10:00', 'to' => '09:00']]])['error']);
        $this->assertTrue($this->tool($token, 'update_gifting_settings', ['occasions' => [['name' => 'x', 'category' => 'nope']]])['error']);

        $list = $this->ok($token, 'list_gift_deliveries', ['date' => '2026-12-02']);
        $this->assertSame(1, $list['count']);
        $this->assertSame(['16:00-19:00', 'نورة', 'سارة'], [$list['orders'][0]['window'], $list['orders'][0]['recipient'], $list['orders'][0]['from']]);
    }

    private function connect(array $scopes): string
    {
        $redirect = 'https://chatgpt.com/connector_platform_oauth_redirect';
        $client = $this->postJson('/oauth/register', ['client_name' => 'ChatGPT', 'redirect_uris' => [$redirect]])->assertCreated()->json('client_id');
        $verifier = str_repeat('v', 50);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $params = ['response_type' => 'code', 'client_id' => $client, 'redirect_uri' => $redirect, 'code_challenge' => $challenge, 'code_challenge_method' => 'S256', 'state' => 's', 'scope' => implode(' ', $scopes)];
        $location = $this->actingAs($this->owner)->post('/oauth/authorize', $params + ['decision' => 'approve', 'scopes' => $scopes, 'needs_approval' => 0])->headers->get('Location');
        auth()->logout();
        parse_str(parse_url($location, PHP_URL_QUERY), $q);

        return $this->post('/oauth/token', ['grant_type' => 'authorization_code', 'code' => $q['code'], 'client_id' => $client, 'redirect_uri' => $redirect, 'code_verifier' => $verifier])->assertOk()->json('access_token');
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
}
