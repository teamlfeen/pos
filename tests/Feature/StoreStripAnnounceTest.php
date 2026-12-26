<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineStore;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

/** شريط الإعلان بزر دعوة وإغلاق وشكل الحبة، والشريط العلوي الخفيف فوق الرأس، من «تصميم المتجر» (TAS-2832) */
class StoreStripAnnounceTest extends TestCase
{
    use RefreshDatabase;

    private OnlineStore $store;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->firstOrFail();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'strip-shop', 'name' => 'متجر الشريط', 'is_active' => true, 'pickup' => true]);
    }

    private function save(array $data)
    {
        return $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), ['sections' => [['key' => 'announcement', 'on' => 1], ['key' => 'all', 'on' => 1]], ...$data]);
    }

    private function home(): string
    {
        auth()->logout();

        return $this->get(route('store.show', $this->store->slug, false))->assertOk()->getContent();
    }

    public function test_announcement_has_a_call_to_action_inset_shape_and_close(): void
    {
        $this->save(['an_form' => 1, 'announce_shape' => 'inset', 'announce_close' => 1, 'announcements' => [
            ['text' => 'وصل حديثًا مزيل العرق الطبيعي', 'link' => '/s/strip-shop/products', 'cta' => 'اطلبه الآن', 'cta_en' => 'Order now', 'bg' => '#d72638', 'fg' => '#ffffff'],
            ['text' => 'توصيل مجاني فوق 200 ريال', 'brand' => 1],
        ]])->assertSessionHasNoErrors();
        $d = $this->store->fresh()->designed();
        $this->assertSame(['inset', true], [$d['announce_shape'], $d['announce_close']]);
        $this->assertSame(['اطلبه الآن', 'Order now'], [$d['announcements'][0]['cta'], $d['announcements'][0]['cta_en']]);

        $html = $this->home();
        $this->assertStringContainsString('data-announce-shape="inset"', $html);
        $this->assertMatchesRegularExpression('#<a href="/s/strip-shop/products"[^>]*style="background:\#ffffff;color:\#d72638"[^>]*data-announce-cta>اطلبه الآن</a>#', $html);
        $this->assertStringContainsString('data-announce-close', $html);
        $this->assertMatchesRegularExpression('#data-announce-key="store-an:strip-shop:[0-9a-f]{8}"#', $html);

        // بلا رابط لا يظهر الزر، وبلا إغلاق لا يظهر زره
        $this->save(['an_form' => 1, 'announce_shape' => 'full', 'announcements' => [['text' => 'عرض', 'cta' => 'اطلب', 'brand' => 1]]]);
        $html = $this->home();
        $this->assertStringNotContainsString('data-announce-cta', $html);
        $this->assertStringNotContainsString('data-announce-close', $html);
        $this->assertStringContainsString('data-announce-shape="full"', $html);
    }

    public function test_light_strip_holds_links_contact_language_and_currency(): void
    {
        $this->assertStringNotContainsString('data-store-strip', $this->home(), 'لا شريط افتراضيًا');

        $this->save(['icons_form' => 1, 'tab' => 'icons',
            'toplinks' => [
                ['kind' => 'url', 'target' => 'https://blog.example.com', 'label' => 'المدونة', 'place' => 'strip', 'on' => 1],
                ['kind' => 'orders', 'place' => 'strip', 'on' => 1],
                ['kind' => 'favorites', 'place' => 'header', 'on' => 1],
            ],
            'strip' => ['lang' => 1, 'currency' => 1, 'contact' => 'info@strip.test', 'devices' => 'desktop', 'neutral' => 0, 'bg' => '#F5EFE6', 'fg' => '#334155'],
        ])->assertSessionHasNoErrors();
        $this->assertSame(['bg' => '#f5efe6', 'fg' => '#334155', 'lang' => true, 'currency' => true, 'head_lang' => true, 'head_currency' => true, 'contact' => 'info@strip.test', 'devices' => 'desktop'], $this->store->fresh()->designed()['strip']);

        $html = $this->home();
        $this->assertMatchesRegularExpression('~max-sm:hidden border-black/10"\s+style="background:#f5efe6;color:#334155"\s+data-store-strip~', $html);
        $this->assertStringContainsString('data-strip-link="url">المدونة</a>', $html);
        $this->assertStringContainsString('data-strip-link="orders"', $html);
        $this->assertStringContainsString('href="mailto:info@strip.test"', $html);
        $this->assertStringContainsString('data-strip-lang', $html);
        $this->assertStringContainsString('data-strip-currency', $html);
        // المفضلة في الرأس، وروابط الشريط ليست فيه
        $this->assertStringContainsString('data-top-link="favorites"', $html);
        $this->assertStringNotContainsString('data-top-link="url"', $html);

        // ألوان محايدة وعلى كل الأجهزة: بلا لون، ولغة الرأس لا تتكرر
        $this->save(['icons_form' => 1, 'tab' => 'icons', 'toplinks' => [], 'strip' => ['lang' => 1, 'devices' => 'all', 'neutral' => 1, 'bg' => '#000000', 'contact' => '+966 55 123 4567']]);
        $this->assertNull($this->store->fresh()->designed()['strip']['bg']);
        $html = $this->home();
        $this->assertStringContainsString('href="tel:+966551234567"', $html);
        $this->assertStringNotContainsString('lang-btn gap-2', $html, 'زر لغة الرأس لا يتكرر');
        $this->assertDoesNotMatchRegularExpression('~max-sm:hidden[^"]*"\s+data-store-strip~', $html);
    }

    public function test_language_and_currency_can_be_hidden_from_the_whole_store(): void
    {
        // TAS-3771: ظاهران افتراضيًا في الرأس والقائمة والذيل
        $html = $this->home();
        $this->assertStringContainsString('data-lang-switch', $html);
        $this->assertStringContainsString('data-currency', $html);

        // إطفاؤهما في الرأس والشريط معًا يخفيهما من المتجر كله
        $this->save(['icons_form' => 1, 'strip' => ['lang' => 0, 'currency' => 0, 'head_lang' => 0, 'head_currency' => 0, 'devices' => 'desktop', 'neutral' => 1]])->assertSessionHasNoErrors();
        $html = $this->home();
        $this->assertStringNotContainsString('data-lang-switch', $html);
        $this->assertStringNotContainsString('data-menu-lang', $html);
        $this->assertStringNotContainsString('data-currency', $html);
        $this->assertStringNotContainsString('>English<', $html);

        // في الشريط فقط: يبقى هناك، ولا يتكرر في الرأس
        $this->save(['icons_form' => 1, 'strip' => ['lang' => 1, 'currency' => 1, 'head_lang' => 0, 'head_currency' => 0, 'devices' => 'all', 'neutral' => 1]])->assertSessionHasNoErrors();
        $html = $this->home();
        $this->assertStringContainsString('data-strip-lang', $html);
        $this->assertStringContainsString('data-strip-currency', $html);
        $this->assertStringNotContainsString('icon-btn lang-btn', $html);

        $this->actingAs($this->owner)->get(route('online-stores.design', [$this->store, 'tab' => 'icons']))->assertOk()
            ->assertSee('name="strip[head_lang]"', false)->assertSee('زر اللغة في الرأس');
    }

    public function test_editor_shows_the_new_controls(): void
    {
        $this->actingAs($this->owner)->get(route('online-stores.design', [$this->store, 'tab' => 'icons']))->assertOk()
            ->assertSee('data-strip-form', false)->assertSee('name="strip[contact]"', false)->assertSee('في الشريط العلوي الخفيف');
        $this->actingAs($this->owner)->get(route('online-stores.design', $this->store))->assertOk()
            ->assertSee('name="announce_shape"', false)->assertSee('name="announce_close"', false)->assertSee('data-n="cta"', false);
    }
}
