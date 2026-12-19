<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\StoreSubscriber;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** النوافذ المنبثقة في المتجر يصممها التاجر، واشتراك الزائر بجواله في العروض (TAS-2833) */
class StorePopupTest extends TestCase
{
    use RefreshDatabase;

    private OnlineStore $store;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'popup-shop', 'name' => 'متجر النوافذ', 'is_active' => true, 'pickup' => true, 'require_login' => false]);
    }

    private function save(array $popups)
    {
        return $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), ['sections' => [['key' => 'all', 'on' => 1]], 'pp_form' => 1, 'tab' => 'popups', 'popups' => $popups]);
    }

    private function page(string $route, array $params = []): string
    {
        auth()->logout();

        return $this->get(route($route, [$this->store->slug, ...$params], false))->assertOk()->getContent();
    }

    private function subscribePopup(): array
    {
        $this->save([['on' => 1, 'name' => 'اشتراك واتساب', 'title' => 'اشترك في عروضنا', 'title_en' => 'Get our offers', 'body' => 'تصلك العروض على واتساب', 'action' => 'subscribe',
            'trigger' => 'exit', 'repeat' => 'days', 'days' => 14, 'reopen' => 'اشترك في العروض', 'reopen_en' => 'Join offers']])->assertSessionHasNoErrors();

        return $this->store->fresh()->designed()['popups'][0];
    }

    public function test_merchant_designs_popups_with_image_action_and_schedule(): void
    {
        Storage::fake('local');
        $this->save([
            ['on' => 1, 'name' => 'عرض الافتتاح', 'title' => 'خصم 15%', 'body' => 'على طلبك الأول', 'note' => 'لفترة محدودة', 'action' => 'coupon', 'coupon' => 'welcome15',
                'trigger' => 'delay', 'delay' => 8, 'repeat' => 'days', 'days' => 3, 'pages' => ['home', 'product'], 'devices' => 'mobile',
                'starts_at' => '2026-12-01T10:00', 'ends_at' => '2026-12-20T23:59', 'file' => UploadedFile::fake()->image('p.jpg', 1200, 750)],
            ['on' => 0, 'title' => 'أهلًا', 'action' => 'link', 'link' => '/s/popup-shop/products', 'trigger' => 'enter'],
        ])->assertSessionHasNoErrors()->assertRedirect(route('online-stores.design', [$this->store, 'device' => 'general', 'tab' => 'popups']));

        [$a, $b] = $this->store->fresh()->designed()['popups'];
        $this->assertMatchesRegularExpression('/^[a-z0-9]{8}$/', $a['id']);
        $this->assertSame(['coupon', 'WELCOME15', 'delay', 8, 'days', 3, ['home', 'product'], 'mobile', '2026-12-01 10:00'], [$a['action'], $a['coupon'], $a['trigger'], $a['delay'], $a['repeat'], $a['days'], $a['pages'], $a['devices'], $a['starts_at']]);
        Storage::disk('local')->assertExists($a['image']);
        $this->assertSame([false, '/s/popup-shop/products', null], [$b['on'], $b['link'], $b['coupon']]);

        // الحفظ مرة ثانية بالمعرّف نفسه يبقي الصورة، و«بلا صورة» يحذفها من القرص
        $this->save([['id' => $a['id'], 'on' => 1, 'title' => 'خصم 15%', 'action' => 'none']])->assertSessionHasNoErrors();
        $this->assertSame($a['image'], $this->store->fresh()->designed()['popups'][0]['image']);
        $this->save([['id' => $a['id'], 'on' => 1, 'title' => 'خصم 15%', 'action' => 'none', 'remove_image' => 1]])->assertSessionHasNoErrors();
        $this->assertNull($this->store->fresh()->designed()['popups'][0]['image']);
        Storage::disk('local')->assertMissing($a['image']);

        // صفحة التصميم تعرض التبويب والنافذة
        $this->actingAs($this->owner)->get(route('online-stores.design', [$this->store, 'tab' => 'popups']))->assertOk()
            ->assertSee('id="panel-popups"', false)->assertSee('data-pp-row', false)->assertSee('خصم 15%');
    }

    public function test_validation_requires_link_and_coupon_and_period_order(): void
    {
        $this->save([['on' => 1, 'title' => 'x', 'action' => 'link']])->assertSessionHasErrors('popups.0.link');
        $this->save([['on' => 1, 'title' => 'x', 'action' => 'coupon', 'coupon' => 'bad code!']])->assertSessionHasErrors('popups.0.coupon');
        $this->save([['on' => 1, 'title' => 'x', 'starts_at' => '2026-12-05T10:00', 'ends_at' => '2026-12-04T10:00']])->assertSessionHasErrors('popups.0.ends_at');
        $this->save(array_fill(0, 6, ['on' => 1, 'title' => 'x']))->assertSessionHasErrors('popups');
    }

    public function test_popup_shows_only_on_chosen_pages_in_its_period_and_never_at_checkout(): void
    {
        $this->save([['on' => 1, 'title' => 'عرض الرئيسية', 'title_en' => 'Home offer', 'action' => 'none', 'trigger' => 'enter', 'pages' => ['home'], 'reopen' => 'العرض']])->assertSessionHasNoErrors();
        $id = $this->store->fresh()->designed()['popups'][0]['id'];

        $home = $this->page('store.show');
        $this->assertStringContainsString('id="pp-'.$id.'"', $home);
        $this->assertStringContainsString('عرض الرئيسية', $home);
        $this->assertStringContainsString('data-pp-reopen="'.$id.'"', $home);
        $this->assertStringNotContainsString('data-popup=', $this->page('store.products'));
        $this->assertStringNotContainsString('data-popup=', $this->page('store.checkout'));

        // كل الصفحات، لكن ليس في إتمام الطلب
        $this->save([['on' => 1, 'title' => 'في كل مكان', 'action' => 'none']]);
        $this->assertStringContainsString('data-popup=', $this->page('store.products'));
        $this->assertStringContainsString('data-popup=', $this->page('store.cart'));
        $this->assertStringNotContainsString('data-popup=', $this->page('store.checkout'));

        // خارج المدة أو متوقفة: لا تظهر
        $this->save([['on' => 1, 'title' => 'انتهى', 'action' => 'none', 'ends_at' => now('Asia/Riyadh')->subHour()->format('Y-m-d\TH:i')]]);
        $this->assertStringNotContainsString('data-popup=', $this->page('store.show'));
        $this->save([['on' => 1, 'title' => 'قادم', 'action' => 'none', 'starts_at' => now('Asia/Riyadh')->addDay()->format('Y-m-d\TH:i')]]);
        $this->assertStringNotContainsString('data-popup=', $this->page('store.show'));
        $this->save([['on' => 0, 'title' => 'متوقفة', 'action' => 'none']]);
        $this->assertStringNotContainsString('data-popup=', $this->page('store.show'));
    }

    public function test_popup_text_follows_the_store_language(): void
    {
        $this->subscribePopup();
        auth()->logout();
        $html = $this->withSession(['store_lang' => 'en'])->get(route('store.show', $this->store->slug, false))->assertOk()->getContent();
        $this->assertStringContainsString('Get our offers', $html);
        $this->assertStringContainsString('Join offers', $html);
    }

    public function test_visitor_subscribes_with_phone_and_becomes_a_customer_with_marketing_consent(): void
    {
        $p = $this->subscribePopup();
        auth()->logout();
        $url = route('store.subscribe', $this->store->slug, false);

        $this->postJson($url, ['popup' => $p['id'], 'phone' => '0551234567'])->assertOk()->assertJson(['ok' => true, 'already' => false]);
        $row = StoreSubscriber::where('online_store_id', $this->store->id)->firstOrFail();
        $this->assertSame(['0551234567', $p['id'], 'اشتراك واتساب'], [$row->phone, $row->source, $row->source_title]);
        $party = Party::findOrFail($row->party_id);
        $this->assertTrue($party->is_customer);
        $this->assertNotNull($party->marketing_opt_in_at);

        // تكرار الرقم لا ينشئ سطرًا ولا عميلًا جديدًا
        $this->postJson($url, ['popup' => $p['id'], 'phone' => '+966551234567'])->assertOk()->assertJson(['already' => true]);
        $this->assertSame(1, StoreSubscriber::count());
        $this->assertSame(1, Party::where('establishment_id', $this->store->establishment_id)->where('phone', '0551234567')->count());

        // رقم غير صحيح، ونافذة ليست للاشتراك
        $this->postJson($url, ['popup' => $p['id'], 'phone' => '12'])->assertStatus(422)->assertJsonValidationErrors('phone');
        $this->postJson($url, ['popup' => 'zzzzzzzz', 'phone' => '0551234568'])->assertStatus(422)->assertJsonValidationErrors('popup');
    }

    public function test_existing_customer_is_reused_and_merchant_lists_exports_and_unsubscribes(): void
    {
        $p = $this->subscribePopup();
        $existing = Party::create(['establishment_id' => $this->store->establishment_id, 'kind' => 'individual', 'is_customer' => true, 'name' => 'سارة', 'phone' => '0559876543']);
        auth()->logout();
        $this->postJson(route('store.subscribe', $this->store->slug, false), ['popup' => $p['id'], 'phone' => '0559876543'])->assertOk();
        $row = StoreSubscriber::firstOrFail();
        $this->assertSame($existing->id, $row->party_id);

        $this->actingAs($this->owner)->get(route('online-stores.subscribers'))->assertOk()->assertSee('0559876543')->assertSee('سارة')->assertSee('اشتراك واتساب');
        $csv = $this->get(route('online-stores.subscribers', ['export' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString('0559876543', $csv);

        $this->delete(route('online-stores.subscribers.destroy', $row->id))->assertRedirect();
        $this->assertNotNull($row->fresh()->unsubscribed_at);
        $this->assertNull($existing->fresh()->marketing_opt_in_at);
        $this->get(route('online-stores.subscribers'))->assertDontSee('data-subscriber=', false);
        $this->get(route('online-stores.subscribers', ['status' => 'off']))->assertSee('0559876543');

        // اشتراك جديد بعد الإلغاء يعيد تفعيله
        auth()->logout();
        $this->postJson(route('store.subscribe', $this->store->slug, false), ['popup' => $p['id'], 'phone' => '0559876543'])->assertOk()->assertJson(['already' => false]);
        $this->assertNull($row->fresh()->unsubscribed_at);
    }

    public function test_other_establishment_cannot_unsubscribe(): void
    {
        $p = $this->subscribePopup();
        auth()->logout();
        $this->postJson(route('store.subscribe', $this->store->slug, false), ['popup' => $p['id'], 'phone' => '0551112222'])->assertOk();
        $other = User::where('establishment_id', '!=', $this->owner->establishment_id)->whereHas('establishment')->first();
        if (! $other) {
            $this->markTestSkipped('لا توجد منشأة أخرى في البيانات');
        }
        $this->assertContains($this->actingAs($other)->delete(route('online-stores.subscribers.destroy', StoreSubscriber::firstOrFail()->id))->status(), [403, 404]);
    }
    /** TAS-2976: الشكل (وسط، شريط سفلي، صفحة كاملة)، ولمن تظهر، و«سجّل واحصل على الكود»، والإحصاءات */
    public function test_shapes_audience_signup_coupon_and_stats(): void
    {
        $this->save([
            ['on' => 1, 'title' => 'أهلًا بك', 'action' => 'signup', 'coupon' => 'join10', 'shape' => 'full', 'audience' => 'guests', 'trigger' => 'enter'],
            ['on' => 1, 'title' => 'شريط العروض', 'action' => 'link', 'link' => '/s/popup-shop/products', 'shape' => 'sheet', 'trigger' => 'delay'],
        ])->assertSessionHasNoErrors();
        [$a, $b] = $this->store->fresh()->designed()['popups'];
        $this->assertSame(['full', 'guests', 'signup', 'JOIN10', 'sheet', 'all'], [$a['shape'], $a['audience'], $a['action'], $a['coupon'], $b['shape'], $b['audience']]);
        $this->save([['on' => 1, 'title' => 'x', 'action' => 'signup', 'coupon' => '']])->assertSessionHasErrors('popups.0.coupon');
        $this->save([['on' => 1, 'title' => 'x', 'action' => 'link', 'link' => '/', 'shape' => 'corner']])->assertSessionHasErrors('popups.0.shape');
        $this->save([
            ['on' => 1, 'title' => 'أهلًا بك', 'action' => 'signup', 'coupon' => 'join10', 'shape' => 'full', 'audience' => 'all', 'trigger' => 'enter'],
            ['on' => 1, 'title' => 'للزوار فقط', 'action' => 'none', 'audience' => 'guests', 'trigger' => 'enter'],
        ])->assertSessionHasNoErrors();

        // الزائر: زر التسجيل بلا الكود، والنافذتان ظاهرتان
        $html = $this->page('store.show');
        $this->assertStringContainsString('data-shape="full"', $html);
        $this->assertStringContainsString('data-pp-signup data-login', $html);
        $this->assertStringNotContainsString('JOIN10', $html);
        $this->assertStringContainsString('للزوار فقط', $html);

        // بعد الدخول: الكود نفسه للنسخ، ونافذة «الزوار فقط» لا تظهر
        $customer = Party::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'سارة', 'phone' => '0551112233', 'is_customer' => true]);
        $in = $this->withSession(['store_customer.'.$this->store->establishment_id.'.id' => $customer->id])->get(route('store.show', $this->store->slug, false))->assertOk()->getContent();
        $this->assertStringContainsString('data-pp-copy="JOIN10"', $in);
        $this->assertStringNotContainsString('data-pp-signup data-login', $in);
        $this->assertStringNotContainsString('للزوار فقط', $in);

        // الإحصاءات: حدث لنافذة موجودة فقط، وحدث غير معروف مرفوض
        $id = $this->store->fresh()->designed()['popups'][0]['id'];
        foreach (['view', 'view', 'click', 'convert'] as $e) {
            $this->postJson(route('store.popup-event', $this->store->slug, false), ['popup' => $id, 'event' => $e])->assertOk();
        }
        $this->postJson(route('store.popup-event', $this->store->slug, false), ['popup' => 'zzzzzzzz', 'event' => 'view'])->assertOk();
        $this->postJson(route('store.popup-event', $this->store->slug, false), ['popup' => $id, 'event' => 'hover'])->assertUnprocessable();
        $stats = \App\Services\StorePopups::stats($this->store->fresh());
        $this->assertSame(['views' => 2, 'clicks' => 1, 'converts' => 1, 'orders' => 0], $stats[$id]);
        $this->assertSame(1, \Illuminate\Support\Facades\DB::table('store_popup_stats')->count());
        $this->actingAs($this->owner)->get(route('online-stores.design', [$this->store, 'device' => 'general', 'tab' => 'popups']))->assertOk()
            ->assertSee('data-pp-stats', false)->assertSee(__('ظهرت :v · نقرات :c · تحويل :t', ['v' => 2, 'c' => 1, 't' => 1]));
    }
}
