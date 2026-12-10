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
        $steps = ['note' => 'للتواصل: 0543431080', 'note_en' => 'Contact: 0543431080', 'layout' => 'vertical', 'numbers' => 1, 'items' => [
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
        $this->save(['steps_form' => 1, 'steps' => ['items' => $steps['items'], 'layout' => 'auto']]);
        $this->get('/s/china?device=desktop')->assertDontSee('data-step-no', false)->assertSee('data-timeline="auto"', false);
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
