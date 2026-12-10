<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\User;
use App\Services\OnlineOrderService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** TAS-3301: قسم «كيف نعمل؟» بخط زمني في رئيسية المتجر، والخط الزمني نفسه في تتبّع الطلب */
class StoreStepsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'china', 'name' => 'وكيل الصين', 'is_active' => true, 'pickup' => true, 'delivery' => true, 'prep_minutes' => 20]);
    }

    private function save(array $data, string $device = 'desktop')
    {
        return $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), ['device' => $device, ...$data]);
    }

    public function test_section_is_hidden_by_default_and_shows_the_default_steps_when_turned_on(): void
    {
        $this->get('/s/china?device=desktop')->assertOk()->assertDontSee('data-section="steps"', false);
        $this->actingAs($this->owner)->get(route('online-stores.design', [$this->store, 'device' => 'desktop']))->assertOk()
            ->assertSee('data-steps-card', false)->assertSee('مخفي — فعّله من «أقسام الرئيسية»');

        $this->save(['sections' => [['key' => 'steps', 'on' => 1, 'subtitle' => 'أربع خطوات واضحة']]])->assertSessionHasNoErrors();
        $this->get('/s/china?device=desktop')->assertOk()->assertSee('data-section="steps"', false)
            ->assertSeeInOrder(['كيف نعمل؟', 'أربع خطوات واضحة', 'اختر', 'اطلب وادفع', 'نجهّز', 'استلم'])
            ->assertSee('data-timeline="auto"', false);
    }

    public function test_owner_writes_the_steps_once_for_both_devices(): void
    {
        $steps = ['note' => 'للتواصل: 0543431080', 'note_en' => 'Contact: 0543431080', 'layout' => 'vertical', 'items' => [
            ['icon' => 'edit', 'title' => 'اطلب', 'title_en' => 'Order', 'text' => 'أرسل طلبك من الموقع أو واتساب'],
            ['icon' => 'warehouse', 'title' => 'نستلم في الصين', 'text' => 'نستلم من المورد ونفحص ونصوّر'],
            ['icon' => 'ship', 'title' => '', 'text' => 'خطوة بلا عنوان تُحذف'],
            ['icon' => 'document', 'title' => 'نخلّص', 'text' => 'تخليص جمركي كامل للمستندات'],
            ['icon' => 'truck', 'title' => 'نسلّم', 'text' => 'توصيل حتى باب منشأتك'],
        ]];
        // من صفحة الجوال، والقسم ظاهر في الجهازين
        $this->save(['steps_form' => 1, 'steps' => $steps, 'sections' => [['key' => 'steps', 'on' => 1]]], 'mobile')->assertSessionHasNoErrors();
        $this->save(['sections' => [['key' => 'steps', 'on' => 1]]])->assertSessionHasNoErrors();

        $saved = $this->store->fresh();
        $this->assertSame(['edit', 'warehouse', 'document', 'truck'], array_column($saved->design['steps']['items'], 'icon'));
        $this->assertArrayNotHasKey('steps', $saved->design['devices']['mobile']);
        $this->assertSame('vertical', $saved->designed('desktop')['steps']['layout']);

        foreach (['desktop', 'mobile'] as $device) {
            $this->get("/s/china?device=$device")->assertOk()->assertSee('data-timeline="vertical"', false)
                ->assertSeeInOrder(['للتواصل: 0543431080', 'اطلب', 'أرسل طلبك من الموقع أو واتساب', 'نستلم في الصين', 'نخلّص', 'نسلّم'])
                ->assertSee('data-store-icon="warehouse"', false)->assertSee('data-step-no>4<', false)->assertDontSee('خطوة بلا عنوان');
        }
        // الإنجليزية من نص التاجر، وما لم يُترجم يبقى بالعربية
        $this->followingRedirects()->get('/s/china?device=desktop&lang=en')->assertSee('How it works')->assertSee('Contact: 0543431080')->assertSee('Order')->assertSee('نستلم في الصين');

        // بلا أرقام
        $this->save(['steps_form' => 1, 'steps' => ['items' => $steps['items'], 'layout' => 'auto', 'marker' => 'icon']]);
        $this->get('/s/china?device=desktop')->assertDontSee('data-step-no', false)->assertSee('data-timeline="auto"', false);
    }

    public function test_the_timeline_is_for_any_purpose_with_every_detail_customisable(): void
    {
        // قصة المتجر بالسنوات: وسم ورابط لكل خطوة، ومتناوب، ورقم فقط، ومربع، وكبير، وبلا خط، ولون مخصص، وخلفية هادئة، والعنوان في البداية
        $this->save(['sections' => [['key' => 'steps', 'on' => 1, 'title' => 'قصتنا', 'title_en' => 'Our story']], 'steps_form' => 1, 'steps' => [
            'layout' => 'zigzag', 'marker' => 'number', 'shape' => 'rounded', 'size' => 'lg', 'line' => 'none', 'tone' => 'custom', 'tone_hex' => '#F5D90A',
            'card' => 'soft', 'head_align' => 'start', 'items' => [
                ['icon' => 'sparkles', 'tag' => '2015', 'tag_en' => 'Y2015', 'title' => 'البداية', 'link' => '/products'],
                ['icon' => 'store', 'tag' => '2018', 'title' => 'أول فرع', 'link' => 'https://example.com/branch'],
            ]]])->assertSessionHasNoErrors();

        $st = $this->store->fresh()->designed('desktop')['steps'];
        $this->assertSame(['zigzag', 'number', 'rounded', 'lg', 'none', 'custom', '#f5d90a', 'soft', 'start'],
            [$st['layout'], $st['marker'], $st['shape'], $st['size'], $st['line'], $st['tone'], $st['tone_hex'], $st['card'], $st['head_align']]);
        $html = $this->get('/s/china?device=desktop')->assertOk()
            ->assertSeeInOrder(['قصتنا', '2015', 'البداية', '2018', 'أول فرع'])
            ->assertSee('data-layout="zigzag"', false)->assertSee('data-shape="rounded"', false)->assertSee('data-size="lg"', false)->assertSee('data-line="none"', false)
            ->assertSee('--tl:#f5d90a;--tl-on:#0f172a', false)->assertSee('data-card="soft"', false)
            ->assertSee('href="'.url('/s/china/products').'"', false)->assertSee('href="https://example.com/branch"', false)->assertSee('rel="noopener"', false)
            ->getContent();
        $this->assertSame(2, substr_count($html, 'data-step-no>'));
        $this->assertStringNotContainsString('data-store-icon="sparkles"', $html);
        $this->followingRedirects()->get('/s/china?device=desktop&lang=en')->assertSee('Our story')->assertSee('Y2015')->assertSee('2018');

        // لون مخصص بلا لون صحيح يعود إلى لون المتجر، ورابط غير آمن مرفوض
        $this->save(['steps_form' => 1, 'steps' => ['tone' => 'custom', 'items' => [['title' => 'أ']]]])->assertSessionHasNoErrors();
        $this->assertSame(['brand', null], [$this->store->fresh()->designed()['steps']['tone'], $this->store->fresh()->designed()['steps']['tone_hex']]);
        $this->save(['steps_form' => 1, 'steps' => ['items' => [['title' => 'أ', 'link' => 'javascript:alert(1)']]]])->assertSessionHasErrors('steps.items.0.link');
    }

    public function test_editor_offers_ready_templates_for_different_purposes(): void
    {
        $this->actingAs($this->owner)->get(route('online-stores.design', [$this->store, 'device' => 'mobile']))->assertOk()
            ->assertSee('قسم الخط الزمني')->assertSee('data-step-preset="import"', false)->assertSee('data-step-preset="story"', false)
            ->assertSee('data-step-preset="repair"', false)->assertSee('data-step-preset="booking"', false)->assertSee('الاستيراد والشحن')
            ->assertSee('name="steps[tone_hex]"', false)->assertSee('name="steps[items][0][tag]"', false);
    }

    public function test_page_builder_steps_block_uses_the_same_timeline(): void
    {
        // قسم محفوظ قبل الخط الزمني: رقم وحده كما كان
        $old = [['type' => 'steps', 'title' => 'خطوات', 'items' => [['title' => 'أولى'], ['title' => 'ثانية']]]];
        $this->actingAs($this->owner)->post(route('online-stores.pages.preview', $this->store), ['blocks' => json_encode($old), 'title' => 'ص'])
            ->assertOk()->assertSee('data-marker="number"', false)->assertSee('data-step-no>2<', false)->assertSeeInOrder(['أولى', 'ثانية']);

        $new = [['type' => 'steps', 'layout' => 'vertical', 'marker' => 'icon_number', 'line' => 'dotted', 'tone' => 'accent', 'items' => [
            ['icon' => 'calendar', 'tag' => 'اليوم الأول', 'title' => 'الحجز', 'link' => '/products'], ['icon' => 'heart', 'title' => 'الاستقبال']]]];
        $this->actingAs($this->owner)->post(route('online-stores.pages.preview', $this->store), ['blocks' => json_encode($new), 'title' => 'ص'])
            ->assertOk()->assertSee('data-layout="vertical"', false)->assertSee('data-line="dotted"', false)->assertSee('--tl:var(--color-accent-600)', false)
            ->assertSee('data-store-icon="calendar"', false)->assertSeeInOrder(['اليوم الأول', 'الحجز', 'الاستقبال']);
    }

    public function test_invalid_icon_and_too_many_steps_are_rejected(): void
    {
        $this->save(['steps_form' => 1, 'steps' => ['items' => [['icon' => 'x<script>', 'title' => 'أ']]]])->assertSessionHasErrors('steps.items.0.icon');
        $this->save(['steps_form' => 1, 'steps' => ['items' => array_fill(0, 9, ['icon' => 'box', 'title' => 'أ'])]])->assertSessionHasErrors('steps.items');
    }

    public function test_order_tracking_shows_the_stages_on_the_timeline(): void
    {
        $product = Product::where('type', 'stock')->where('track_serials', false)->where('track_batches', false)->where('has_variants', false)->whereNull('parent_id')
            ->whereIn('id', DB::table('stock_levels')->where('location_id', $this->store->location_id)->where('quantity', '>=', 5)->pluck('product_id'))->firstOrFail();
        $svc = app(OnlineOrderService::class);
        $order = $svc->place($this->store, ['name' => 'هند', 'phone' => '0551234567', 'fulfilment' => 'delivery', 'address' => 'حي الورود',
            'items' => [['product_id' => $product->id, 'quantity' => 1]]]);
        $svc->accept($order, $this->owner);

        $page = $this->get(route('store.track', $order->public_token))->assertOk()->assertSee('data-steps', false)->assertSee('data-timeline="auto"', false)
            ->assertSeeInOrder(['استلمنا طلبك', 'قيد التجهيز', 'جاهز للتوصيل', 'مع المندوب', 'تم التوصيل']);
        $html = $page->getContent();
        $this->assertSame(1, substr_count($html, 'data-state="done"'));
        $this->assertSame(1, substr_count($html, 'aria-current="step"'));
        $this->assertSame(3, substr_count($html, 'data-state="todo"'));
    }
}
