<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineStore;
use App\Models\User;
use App\Support\FulfilmentWays;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

/** TAS-3810: أيقونة لكل طريقة استلام في إتمام الطلب، ويخصص التاجر الأيقونة والاسم والوصف من «تصميم المتجر ← إتمام الطلب» */
class StoreFulfilmentWaysTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->firstOrFail();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'ways-shop', 'name' => 'متجر الطرق', 'is_active' => true, 'pickup' => true, 'delivery' => true, 'delivery_fee' => 15]);
    }

    private function save(array $ways)
    {
        return $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), ['co_form' => 1, 'co' => ['ways' => $ways], 'tab' => 'checkout',
            'sections' => [['key' => 'all', 'on' => 1]]]);
    }

    public function test_every_way_has_an_icon_by_default(): void
    {
        $html = $this->get('/s/ways-shop/checkout')->assertOk()->getContent();
        foreach (['pickup' => 'store', 'delivery' => 'truck'] as $way => $icon) {
            $this->assertMatchesRegularExpression('/data-way="'.$way.'">.*?<span class="co-way-icon"><svg/s', $html);
            $this->assertStringContainsString(FulfilmentWays::ICONS[$icon][1], $html);
        }
        // «استلام» وتحته نقاط الاستلام قائمة اختيار، لكل نقطة شعارها واسمها وموقعها (TAS-3836)
        $this->assertStringContainsString('<b class="block">استلام</b>', $html);
        $this->assertStringContainsString('data-pk-inline', $html);
        $this->assertStringContainsString('نقاط الاستلام', $html);
        $this->assertStringNotContainsString('data-pk-change', $html);
        $this->assertStringContainsString('<b class="block">توصيل</b>', $html);
        // الإعداد في تصميم المتجر: أربع طرق، ولكل طريقة «تلقائي» مختار
        $page = $this->actingAs($this->owner)->get(route('online-stores.design', [$this->store, 'tab' => 'checkout']))->assertOk()->getContent();
        foreach (array_keys(FulfilmentWays::WAYS) as $way) {
            $this->assertStringContainsString('data-way-set="'.$way.'"', $page);
            $this->assertMatchesRegularExpression('/name="co\[ways\]\['.$way.'\]\[icon\]" value="auto" class="sr-only" checked/', $page);
        }
    }

    public function test_merchant_picks_icon_name_and_description_per_way(): void
    {
        $this->save([
            'pickup' => ['icon' => 'hand', 'title' => 'استلام يد', 'title_en' => 'Hand pickup', 'sub' => 'من المعرض <b>مباشرة</b>'],
            'delivery' => ['icon' => 'van', 'title' => 'توصيل بشاحنة', 'sub_en' => 'By truck'],
            'courier' => ['icon' => 'none'],
            'locker' => ['icon' => 'bogus'],
        ])->assertSessionHasErrors('co.ways.locker.icon');

        $this->save([
            'pickup' => ['icon' => 'hand', 'title' => 'استلام يد', 'title_en' => 'Hand pickup', 'sub' => 'من المعرض <b>مباشرة</b>'],
            'delivery' => ['icon' => 'van', 'title' => 'توصيل بشاحنة', 'sub_en' => 'By truck'],
            'courier' => ['icon' => 'none'],
        ])->assertSessionHasNoErrors();

        $ways = $this->store->fresh()->designed()['checkout']['ways'];
        $this->assertSame(['hand', 'استلام يد', 'من المعرض مباشرة'], [$ways['pickup']['icon'], $ways['pickup']['title'], $ways['pickup']['sub']]);
        $this->assertSame(['van', 'none', null], [$ways['delivery']['icon'], $ways['courier']['icon'], $ways['locker']['icon']]);

        $html = $this->get('/s/ways-shop/checkout')->assertOk()->getContent();
        $this->assertStringContainsString('<b class="block">استلام يد</b>', $html);
        $this->assertStringContainsString('من المعرض مباشرة', $html);
        $this->assertStringContainsString('<b class="block">توصيل بشاحنة</b>', $html);
        $this->assertStringContainsString(FulfilmentWays::ICONS['hand'][1], $html);
        $this->assertStringContainsString(FulfilmentWays::ICONS['van'][1], $html);
        $this->assertMatchesRegularExpression('/data-way="pickup">(?:(?!<\/label>).)*'.preg_quote(FulfilmentWays::ICONS['hand'][1], '/').'/s', $html);

        // بالإنجليزية: النص الإنجليزي إن كتبه التاجر، وإلا العربي
        $this->get('/s/ways-shop/checkout?lang=en')->assertRedirect();
        $en = $this->get('/s/ways-shop/checkout')->getContent();
        $this->assertStringContainsString('Hand pickup', $en);
        $this->assertStringContainsString('By truck', $en);

        // الإعداد يعرض المختار
        $page = $this->actingAs($this->owner)->get(route('online-stores.design', [$this->store, 'tab' => 'checkout']))->getContent();
        $this->assertMatchesRegularExpression('/name="co\[ways\]\[pickup\]\[icon\]" value="hand" class="sr-only" checked/', $page);
        $this->assertStringContainsString('value="استلام يد"', $page);
    }

    public function test_no_icon_hides_the_tile(): void
    {
        $this->save(['pickup' => ['icon' => 'none'], 'delivery' => ['icon' => 'none']])->assertSessionHasNoErrors();
        $html = $this->get('/s/ways-shop/checkout')->assertOk()->getContent();
        $this->assertStringNotContainsString('<span class="co-way-icon">', $html);
    }
}
