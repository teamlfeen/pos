<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineStore;
use App\Models\StorePage;
use App\Models\User;
use App\Services\OnlineOrderService;
use App\Support\StorePageVars;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

/** TAS-3771: نصوص صفحات المتجر بمتغيرات تُملأ من الإعداد الفعلي، فلا يحتاج تغيير الدفع أو الشحن مراجعة يدوية */
class StorePageVarsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'vars-shop', 'name' => 'متجر المتغيرات', 'is_active' => true, 'pickup' => true, 'delivery' => false, 'prep_minutes' => 45, 'phone' => '0551234567']);
    }

    private function page(array $blocks): StorePage
    {
        return $this->store->pages()->create(['title' => 'الأسئلة الشائعة', 'slug' => 'faq', 'is_active' => true, 'blocks' => $blocks]);
    }

    public function test_page_texts_are_filled_from_the_current_settings_in_both_languages(): void
    {
        $this->page([
            ['type' => 'faq', 'title' => 'أسئلة', 'items' => [
                ['q' => 'كيف أدفع؟', 'a' => 'طرق الدفع المتاحة: {طرق_الدفع}.', 'q_en' => 'How can I pay?', 'a_en' => 'Pay with {payment_methods}.'],
                ['q' => 'كيف أستلم؟', 'a' => '{طرق_الاستلام} خلال {مدة_التجهيز}.', 'q_en' => 'Pickup?', 'a_en' => '{fulfilment} within {prep_time}.'],
            ]],
            ['type' => 'stats', 'items' => [['value' => '{عدد_المنتجات}', 'label' => 'منتج']]],
            ['type' => 'rich', 'text' => 'راسلنا على {الجوال} — {مجهول} يبقى كما هو.', 'title' => 'متجر {اسم_المتجر}'],
        ]);
        $live = $this->store->livePaymentLogos();
        $this->assertNotEmpty($live);
        $pay = collect($live)->map(fn ($k) => OnlineStore::PAY_LOGOS[$k])->join('، ', ' أو ');
        $count = OnlineOrderService::catalogQuery($this->store)->whereNull('parent_id')->count();

        $this->get('/s/vars-shop/page/faq')->assertOk()
            ->assertSee('طرق الدفع المتاحة: '.$pay.'.')->assertSee('الاستلام من الفرع خلال 45 دقيقة.')
            ->assertSee('data-block="stats"', false)->assertSeeText((string) $count)->assertSee('متجر متجر المتغيرات')
            ->assertSee('{مجهول} يبقى كما هو', false)->assertDontSee('{طرق_الدفع}')->assertDontSee('{عدد_المنتجات}');

        $this->followingRedirects()->get('/s/vars-shop/page/faq?lang=en')->assertOk()->assertSee('Branch pickup within 45 minutes.')->assertSee('Pay with');

        // تغيير الإعداد يغيّر النص وحده بلا تعديل الصفحة
        $this->store->update(['pickup' => false, 'delivery' => true, 'delivery_fee' => 0]);
        $this->followingRedirects()->get('/s/vars-shop/page/faq?lang=ar')->assertOk()->assertSee('التوصيل خلال 45 دقيقة.')->assertDontSee('الاستلام من الفرع خلال');
    }

    public function test_pages_without_variables_are_untouched_and_links_are_never_rewritten(): void
    {
        $blocks = [['type' => 'cta', 'title' => 'عرض', 'link' => '/products?q={طرق_الدفع}']];
        $this->assertSame($blocks, StorePageVars::fill($blocks, $this->store));
        $this->assertSame([['type' => 'rich', 'text' => 'نص عادي']], StorePageVars::fill([['type' => 'rich', 'text' => 'نص عادي']], $this->store));
    }

    public function test_starter_faq_and_about_templates_use_variables(): void
    {
        $this->actingAs($this->owner)->post(route('online-stores.pages.store', $this->store), ['title' => 'من نحن', 'template' => 'about', 'is_active' => 1])->assertRedirect();
        $about = $this->store->pages()->latest('id')->first();
        $this->assertStringContainsString('{عدد_المنتجات}', json_encode($about->blocks, JSON_UNESCAPED_UNICODE));
        $count = OnlineOrderService::catalogQuery($this->store)->whereNull('parent_id')->count();
        auth()->logout();
        $this->get($about->url($this->store))->assertOk()->assertDontSee('{عدد_المنتجات}')->assertSeeText((string) $count);
    }

    public function test_design_pages_list_flags_a_payment_method_that_is_no_longer_enabled_and_the_editor_lists_variables(): void
    {
        $page = $this->page([['type' => 'faq', 'items' => [['q' => 'كيف أدفع؟', 'a' => 'ادفعي بتمارا أو تابي.']]]]);
        $this->actingAs($this->owner)->get(route('online-stores.design', [$this->store, 'device' => 'general', 'tab' => 'pages']))->assertOk()
            ->assertSee('data-page-stale', false)->assertSee('تذكر الصفحة «تابي، تمارا» وهي غير مفعّلة الآن.');

        $page->update(['blocks' => [['type' => 'faq', 'items' => [['q' => 'كيف أدفع؟', 'a' => '{طرق_الدفع}']]]]]);
        $this->get(route('online-stores.design', [$this->store, 'device' => 'general', 'tab' => 'pages']))->assertOk()->assertDontSee('data-page-stale', false);

        $this->get(route('online-stores.pages.edit', [$this->store, $page]))->assertOk()->assertSee('data-page-vars', false)
            ->assertSee('data-var-ar="{طرق_الدفع}"', false)->assertSee('data-var-en="{payment_methods}"', false);
    }

    public function test_store_home_has_structured_data_for_the_store_and_its_search(): void
    {
        $html = $this->get('/s/vars-shop')->assertOk()->getContent();
        preg_match('~<script type="application/ld\+json">(.+?)</script>~s', $html, $m);
        $data = json_decode($m[1] ?? '', true);
        $this->assertSame('OnlineStore', $data['@graph'][0]['@type']);
        $this->assertSame('متجر المتغيرات', $data['@graph'][0]['name']);
        $this->assertStringContainsString('?q={search_term_string}', $data['@graph'][1]['potentialAction']['target']);
        $this->get('/s/vars-shop/products')->assertOk()->assertDontSee('"OnlineStore"', false);
    }
}
