<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\MessageLog;
use App\Models\Party;
use App\Models\Plan;
use App\Models\Product;
use App\Models\ProductAlert;
use App\Models\User;
use App\Models\WalletPass;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** «غير متاح حاليًا» و«نبّهني عند الإتاحة» وبطاقة الولاء عند دخول العميل للمنيو (TAS-3409) */
class MenuBackInStockTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Product $burger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'مطعم التنبيه', 'owner_name' => 'سالم', 'email' => 'alert@food.test', 'phone' => '0501112299',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect(route('onboarding', 'identity'));
        $this->owner = User::where('email', 'alert@food.test')->first();
        $this->register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->first();
        $this->burger = $this->product(['name' => 'برجر لحم', 'name_en' => 'Beef burger', 'sku' => 'B1']);
        $this->actingAs($this->owner)->put(route('menu-settings.update', $this->register->branch), ['ordering' => ['pickup' => ['on' => 1], 'customer' => 'both']])->assertSessionHasNoErrors();
        auth()->logout();
        $this->withHeader('Accept-Language', 'ar-SA,ar;q=0.9');
    }

    private function product(array $data): Product
    {
        $this->actingAs($this->owner)->post(route('products.store'), $data + ['type' => 'service', 'unit' => 'حبة', 'price' => 30, 'is_active' => 1])->assertSessionHasNoErrors();

        return Product::withTemplates()->where(['establishment_id' => $this->owner->establishment_id, 'sku' => $data['sku']])->firstOrFail();
    }

    /** حفظ الصنف من نافذته بقسم قائمة الطعام */
    private function setUnavailable(Product $p, bool $on, ?string $back = null): void
    {
        $this->actingAs($this->owner)->put(route('products.update', $p), [
            'name' => $p->name, 'name_en' => $p->name_en, 'sku' => $p->sku, 'type' => $p->type, 'unit' => 'حبة', 'price' => (float) $p->price, 'is_active' => 1,
            'menu_form' => 1, 'unavailable' => (int) $on, 'back_at' => $back,
        ])->assertSessionHasNoErrors();
        auth()->logout();
    }

    private function token(): string
    {
        return $this->register->branch->fresh()->menu_token;
    }

    private function notify(array $data)
    {
        return $this->postJson(route('branch.menu.account.notify', $this->token()), $data);
    }

    private function login(string $phone = '0551234567', string $name = 'ريم'): array
    {
        $base = route('branch.menu.account', $this->token());
        $code = $this->postJson($base.'/code', ['phone' => $phone])->assertOk()->json('debug_code');
        $res = $this->postJson($base.'/verify', ['phone' => $phone, 'code' => $code])->assertOk()->json();

        return ($res['need_name'] ?? false) ? $this->postJson($base.'/name', ['name' => $name])->assertOk()->json() : $res;
    }

    public function test_an_unavailable_item_shows_its_badge_and_return_time_cannot_be_ordered_and_takes_alerts(): void
    {
        $this->setUnavailable($this->burger, true, now(config('app.display_timezone'))->addDays(2)->setTime(18, 0)->format('Y-m-d\TH:i'));
        $p = $this->burger->fresh();
        $this->assertNotNull($p->unavailable_at);
        $this->assertSame('18:00', $p->back_at->tz(config('app.display_timezone'))->format('H:i'));
        $this->assertSame(['unavailable' => true, 'back_at' => $p->back_at->tz(config('app.display_timezone'))->format('Y-m-d\TH:i')], array_intersect_key($p->formValues(), ['unavailable' => 1, 'back_at' => 1]));

        $html = $this->get('/m/'.$this->token())->assertOk()->getContent();
        $this->assertStringContainsString('<span class="badge">غير متاح حاليًا</span>', $html);
        $this->assertStringContainsString('data-notify', $html);
        $this->assertStringContainsString('\\u0022na\\u0022:{\\u0022back\\u0022:', $html);
        $this->assertStringContainsString('نبّهني عند الإتاحة', $html);
        // البطاقة تفتح النافذة (لا تُعطَّل كالنافد اليوم)
        $this->assertDoesNotMatchRegularExpression('/data-p="'.$p->id.'" disabled/', $html);

        $this->postJson(route('branch.menu.order', $this->token()), ['method' => 'pickup', 'name' => 'زائر', 'phone' => '0559998888', 'items' => [['product_id' => $p->id, 'quantity' => 1]]])
            ->assertStatus(422)->assertJsonFragment(['«برجر لحم» غير متاح حاليًا. احذفه من السلة.']);

        // الزائر يكتب رقمه، والتسجيل مرة واحدة لكل رقم
        $this->notify(['product_id' => $p->id])->assertStatus(422)->assertJsonValidationErrors('phone');
        $this->notify(['product_id' => $p->id, 'phone' => '+966 55 999 8888'])->assertOk()->assertJsonPath('ok', true)->assertJsonFragment(['message' => 'سنرسل لك تنبيهًا واحدًا على 0559998888 حين يتوفر.']);
        $this->notify(['product_id' => $p->id, 'phone' => '0559998888'])->assertOk();
        $this->assertSame(1, ProductAlert::where('product_id', $p->id)->count());
        // العميل الداخل بجواله بلا كتابة
        $this->login('0551234567');
        $this->notify(['product_id' => $p->id])->assertOk();
        $this->assertSame(['0551234567', '0559998888'], ProductAlert::where('product_id', $p->id)->orderBy('phone')->pluck('phone')->all());
        $this->assertNotNull(ProductAlert::where('phone', '0551234567')->value('party_id'));

        // صنف متاح، وصنف منشأة أخرى، لا يُقبلان
        $other = $this->product(['name' => 'بطاطس', 'sku' => 'F1']);
        $this->notify(['product_id' => $other->id, 'phone' => '0559998888'])->assertStatus(422)->assertJsonValidationErrors('product_id');
        $this->notify(['product_id' => 999999, 'phone' => '0559998888'])->assertStatus(422);
    }

    public function test_making_it_available_sends_one_alert_to_each_waiting_customer(): void
    {
        $this->setUnavailable($this->burger, true);
        $this->notify(['product_id' => $this->burger->id, 'phone' => '0559998888'])->assertOk();
        $this->notify(['product_id' => $this->burger->id, 'phone' => '0557776666'])->assertOk();
        $this->assertSame(0, MessageLog::where('kind', 'back_in_stock')->count());

        $this->setUnavailable($this->burger, false);
        $this->assertNull($this->burger->fresh()->unavailable_at);
        $logs = MessageLog::where(['establishment_id' => $this->owner->establishment_id, 'kind' => 'back_in_stock'])->orderBy('phone')->pluck('phone')->all();
        $this->assertSame(['0557776666', '0559998888'], $logs);
        $this->assertSame(0, ProductAlert::whereNull('notified_at')->count());
        $this->get('/m/'.$this->token())->assertOk()->assertDontSee('<span class="badge">غير متاح حاليًا</span>', false);

        // إيقاف ثم إتاحة مرة أخرى: لا يصل التنبيه ثانية لمن وصله
        $this->setUnavailable($this->burger, true);
        $this->setUnavailable($this->burger, false);
        $this->assertSame(2, MessageLog::where('kind', 'back_in_stock')->count());
    }

    public function test_the_return_time_makes_the_item_available_and_alerts_on_schedule(): void
    {
        $this->setUnavailable($this->burger, true, now(config('app.display_timezone'))->addHour()->format('Y-m-d\TH:i'));
        $this->notify(['product_id' => $this->burger->id, 'phone' => '0559998888'])->assertOk();
        $this->artisan('products:back-in-stock')->assertSuccessful();
        $this->assertNotNull($this->burger->fresh()->unavailable_at);

        $this->travel(2)->hours();
        // موعد العودة مضى: الصنف يُطلب حتى قبل أن يعمل الأمر
        $this->assertFalse($this->burger->fresh()->isUnavailable());
        $this->artisan('products:back-in-stock')->assertSuccessful();
        $this->assertNull($this->burger->fresh()->unavailable_at);
        $this->assertSame(1, MessageLog::where(['kind' => 'back_in_stock', 'phone' => '0559998888'])->count());
    }

    public function test_sizes_follow_their_parent_and_the_waitlist_page_lists_and_releases(): void
    {
        $this->actingAs($this->owner)->post(route('products.store'), [
            'name' => 'بيتزا', 'name_en' => 'Pizza', 'sku' => 'PZ', 'type' => 'made', 'unit' => 'حبة', 'price' => 40, 'is_active' => 1,
            'sizes_form' => 1, 'has_sizes' => 1, 'sizes' => [['name' => 'وسط', 'name_en' => 'Medium', 'price' => 40, 'sku' => ''], ['name' => 'كبير', 'name_en' => 'Large', 'price' => 55, 'sku' => '']],
            'menu_form' => 1, 'unavailable' => 1,
        ])->assertSessionHasNoErrors();
        auth()->logout();
        $parent = Product::withTemplates()->where(['establishment_id' => $this->owner->establishment_id, 'sku' => 'PZ'])->firstOrFail();
        $large = Product::where('parent_id', $parent->id)->get()->first(fn ($c) => $c->variantLabel() === 'كبير');
        $html = $this->get('/m/'.$this->token())->assertOk()->getContent();
        $this->assertStringContainsString('\\u0022na\\u0022:true', $html); // كل حجم موقوف مع أصله
        $this->notify(['product_id' => $large->id, 'phone' => '0559998888'])->assertOk();
        $this->notify(['product_id' => $this->burger->id, 'phone' => '0559998888'])->assertStatus(422);

        $this->actingAs($this->owner)->get(route('products'))->assertOk()->assertSee('data-waitlist-link', false);
        $this->get(route('products.waitlist'))->assertOk()->assertSee('بيتزا')->assertSee('كبير (1)')->assertSee('أتحه وأرسل التنبيه');
        $this->post(route('products.waitlist.available', $parent->id))->assertRedirect()->assertSessionHas('status');
        $this->assertNull($parent->fresh()->unavailable_at);
        $this->assertSame(1, MessageLog::where(['kind' => 'back_in_stock', 'phone' => '0559998888'])->count());
        $this->assertContains(ProductAlert::sole()->channel, ['sms', 'failed']); // بلا مزوّد رسائل في الاختبار يُسجَّل الفشل، ولا يُعاد الإرسال
        $this->get(route('products.waitlist'))->assertOk()->assertSee('لا أصناف غير متاحة ولا أحد ينتظر');

        // صنف منشأة أخرى لا يُتاح من هنا
        $this->post(route('products.waitlist.available', 999999))->assertNotFound();
    }

    public function test_the_loyalty_card_window_shows_once_until_added_or_closed(): void
    {
        $this->actingAs($this->owner)->put(route('addons.update', 'loyalty'), ['on' => 1]);
        auth()->logout();
        $est = $this->owner->establishment->fresh();
        $est->forceFill(['settings' => array_merge((array) $est->settings, ['loyalty' => ['enabled' => true, 'earn_rate' => 1, 'point_value' => 0.1]])])->save();
        $html = $this->get('/m/'.$this->token())->assertOk()->getContent();
        $this->assertStringContainsString('data-card-offer', $html);

        // بلا مفاتيح المحفظة لا نافذة
        config(['wallet.apple.certificate' => null, 'wallet.google.issuer_id' => null]);
        $this->assertNull($this->login()['card_offer']);

        $dir = sys_get_temp_dir().'/offer-'.uniqid();
        mkdir($dir);
        openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]), $pem);
        file_put_contents($dir.'/g.json', json_encode(['client_email' => 'w@test.iam.gserviceaccount.com', 'private_key' => $pem]));
        config(['wallet.google' => ['issuer_id' => '3388000000012345678', 'service_account' => $dir.'/g.json', 'api_url' => 'https://wallet.test/v1']]);
        $base = route('branch.menu.account', $this->token());
        $offer = $this->getJson($base)->assertOk()->json('card_offer');
        $this->assertStringContainsString('/w/', $offer['url']);
        $this->assertStringEndsWith('/google', $offer['google']);
        $this->assertNull($offer['apple']);
        // آيفون وApple غير مضبوطة: لا نافذة بزر Google (BUG-3855)
        $this->assertNull($this->withHeaders(['User-Agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148'])->getJson($base)->json('card_offer'));
        $this->flushHeaders();

        // أضافها إلى Google Wallet: لا تُعرض
        $party = Party::where(['establishment_id' => $this->owner->establishment_id, 'phone' => '0551234567'])->firstOrFail();
        $pass = WalletPass::for($party);
        $pass->forceFill(['google_issued_at' => now()])->save();
        $this->assertNull($this->getJson($base)->json('card_offer'));
        $pass->forceFill(['google_issued_at' => null])->save();
        $this->assertNotNull($this->getJson($base)->json('card_offer'));
        // «لاحقًا» أو الإغلاق: لا تعود
        $this->postJson($base.'/card-seen')->assertOk();
        $this->assertNotNull($party->fresh()->wallet_offer_seen_at);
        $this->assertNull($this->getJson($base)->json('card_offer'));
    }

    public function test_an_alert_reaches_the_wallet_card_when_the_customer_added_it(): void
    {
        $this->setUnavailable($this->burger, true);
        $this->login('0551234567');
        $this->notify(['product_id' => $this->burger->id])->assertOk();
        $party = Party::where(['establishment_id' => $this->owner->establishment_id, 'phone' => '0551234567'])->firstOrFail();
        WalletPass::for($party)->forceFill(['google_issued_at' => now()])->save();

        $this->setUnavailable($this->burger, false);
        $this->assertSame('wallet', ProductAlert::sole()->channel);
        $this->assertSame(0, MessageLog::where('kind', 'back_in_stock')->count()); // بلا تكلفة رسالة
    }
}
