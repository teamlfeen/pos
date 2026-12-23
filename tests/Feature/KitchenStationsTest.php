<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Category;
use App\Models\DiningTable;
use App\Models\KitchenStation;
use App\Models\KitchenTicket;
use App\Models\Plan;
use App\Models\Product;
use App\Models\RestaurantOrder;
use App\Models\User;
use App\Services\RegisterSessionService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** أقسام المطبخ: تذكرة لكل قسم حسب تصنيف الصنف، وشاشة لكل قسم، والتصنيف الجاهز لا يصل المطبخ */
class KitchenStationsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    /** @var array<string, Product> */
    private array $p = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'مطعم الأقسام', 'owner_name' => 'سالم', 'email' => 'st@food.test', 'phone' => '0501112266',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect();
        auth()->logout();
        $this->owner = User::where('email', 'st@food.test')->first();
        $this->register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->first();
        app(RegisterSessionService::class)->open($this->register, 0, $this->owner);
        $cats = Category::where('establishment_id', $this->owner->establishment_id)->pluck('id', 'name');
        foreach ([['G1', 'مشويات مشكلة', 'الأطباق الرئيسية'], ['D1', 'قهوة', 'المشروبات'], ['W1', 'مياه', 'المشروبات'], ['S1', 'سلطة', null]] as [$sku, $name, $cat]) {
            $this->actingAs($this->owner)->post(route('products.store'), ['name' => $name, 'sku' => $sku, 'type' => 'service', 'unit' => 'حبة', 'price' => 10, 'is_active' => 1])->assertSessionHasNoErrors();
            $this->p[$sku] = Product::where(['establishment_id' => $this->owner->establishment_id, 'sku' => $sku])->firstOrFail();
        }
        // المياه في تصنيف جاهز مستقل
        $water = Category::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'المعلبات']);
        $this->p['G1']->update(['category_id' => $cats['الأطباق الرئيسية'] ?? Category::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'الأطباق الرئيسية'])->id]);
        $this->p['D1']->update(['category_id' => $cats['المشروبات'] ?? Category::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'المشروبات'])->id]);
        $this->p['W1']->update(['category_id' => $water->id]);
    }

    private function tickets()
    {
        return KitchenTicket::where('branch_id', $this->register->branch_id);
    }

    private function send(array $skus, ?RestaurantOrder $order = null): \Illuminate\Testing\TestResponse
    {
        $table = DiningTable::where('branch_id', $this->register->branch_id)->orderBy('id')->first();
        $body = ['cash_register_id' => $this->register->id, 'service' => 'dine_in', 'table_id' => $table->id, 'total' => 0,
            'items' => array_map(fn ($s) => ['product_id' => $this->p[$s]->id, 'quantity' => 1], $skus)];

        return $order
            ? $this->actingAs($this->owner)->putJson(route('restaurant.orders.update', $order), $body + ['revision' => $order->revision])
            : $this->actingAs($this->owner)->postJson(route('restaurant.orders.store'), $body);
    }

    private function stations(): void
    {
        $this->actingAs($this->owner)->post(route('restaurant.stations.store'), ['name' => 'المشويات', 'categories' => [$this->p['G1']->category_id]])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post(route('restaurant.stations.store'), ['name' => 'المشروبات', 'categories' => [$this->p['D1']->category_id]])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->put(route('restaurant.stations.skip'), ['categories' => [$this->p['W1']->category_id]])->assertSessionHasNoErrors();
    }

    public function test_without_stations_one_ticket_goes_to_the_kitchen(): void
    {
        $r = $this->send(['G1', 'D1', 'W1', 'S1'])->assertCreated();
        $this->assertSame(1, $this->tickets()->count());
        $this->assertNull($this->tickets()->first()->kitchen_station_id);
        $this->assertCount(4, $this->tickets()->first()->items);
        $this->assertCount(1, $r->json('ticket_urls'));
    }

    public function test_each_station_gets_its_own_ticket_and_ready_items_skip_the_kitchen(): void
    {
        $this->stations();
        [$grill, $bar] = [KitchenStation::where('establishment_id', $this->owner->establishment_id)->where('name', 'المشويات')->first(), KitchenStation::where('establishment_id', $this->owner->establishment_id)->where('name', 'المشروبات')->first()];
        $this->actingAs($this->owner)->get(route('restaurant.stations.index'))->assertOk()->assertSee('المشويات')->assertSee('المطبخ العام')->assertSee('لا تُرسل إلى المطبخ');

        $r = $this->send(['G1', 'D1', 'W1', 'S1'])->assertCreated();
        $tickets = $this->tickets()->orderBy('id')->get();
        $this->assertSame([$grill->id, $bar->id, null], $tickets->pluck('kitchen_station_id')->all()); // بترتيب الأقسام، والعام أخيرًا
        $this->assertSame(['مشويات مشكلة'], array_column($tickets[0]->items, 'name'));
        $this->assertSame(['قهوة'], array_column($tickets[1]->items, 'name'));
        $this->assertSame(['سلطة'], array_column($tickets[2]->items, 'name')); // المياه لا تصل المطبخ
        $this->assertSame([1, 1, 1], $tickets->pluck('seq')->all()); // الإرسال نفسه
        $this->assertCount(3, $r->json('ticket_urls'));
        $this->assertCount(4, RestaurantOrder::where('branch_id', $this->register->branch_id)->first()->items); // والطلب فيه كل الأصناف

        // إضافة مياه فقط: لا تذكرة
        $order = RestaurantOrder::where('branch_id', $this->register->branch_id)->first();
        $this->send(['G1', 'D1', 'W1', 'W1', 'S1'], $order)->assertOk()->assertJsonPath('ticket_url', null);
        $this->assertSame(3, $this->tickets()->count());

        // شاشة القسم ترى تذاكره فقط، و«العام» يرى ما ليس له قسم
        $feed = fn ($station) => collect($this->actingAs($this->owner)->getJson(route('kitchen.feed', ['branch' => $this->register->branch_id, 'station' => $station]))->assertOk()->json('tickets'));
        $this->assertSame(['مشويات مشكلة'], $feed($grill->id)->flatMap(fn ($t) => array_column($t['items'], 'name'))->all());
        $this->assertSame(['سلطة'], $feed('main')->flatMap(fn ($t) => array_column($t['items'], 'name'))->all());
        $this->assertCount(3, $feed(''));
        $this->assertSame('المشروبات', $feed('')->firstWhere('kitchen_station_id', $bar->id)['station']);
        // مدة الانتظار بالساعات والأيام بعد الساعة لا بالدقائق فقط (BUG-4956)
        $this->actingAs($this->owner)->get(route('kitchen.index', ['station' => $bar->id]))->assertOk()->assertSee('kStation', false)
            ->assertSee('${duration(secs(t.at))}', false)->assertSee("['ثانية', 'ثانيتان', 'ثوانٍ', 'ثانية', 'sec', 'sec']", false)->assertSee("['يوم', 'يومان', 'أيام', 'يومًا', 'day', 'days']", false)->assertDontSee("\${m} \${__('د')}", false);
        $this->actingAs($this->owner)->get(route('restaurant.tickets.print', $tickets[1]))->assertOk()->assertSee('المشروبات');
    }

    public function test_station_is_managed_and_scoped_to_the_establishment(): void
    {
        $this->stations();
        $grill = KitchenStation::where('establishment_id', $this->owner->establishment_id)->where('name', 'المشويات')->first();
        // نقل تصنيف المشروبات إلى المشويات
        $this->actingAs($this->owner)->put(route('restaurant.stations.update', $grill), ['name' => 'المشويات', 'is_active' => '1', 'categories' => [$this->p['G1']->category_id, $this->p['D1']->category_id]])->assertSessionHasNoErrors();
        $this->assertSame($grill->id, $this->p['D1']->category->fresh()->kitchen_station_id);
        // الموقوف: تذهب تصنيفاته إلى العام
        $this->actingAs($this->owner)->put(route('restaurant.stations.update', $grill), ['name' => 'المشويات', 'is_active' => '0', 'categories' => [$this->p['G1']->category_id]])->assertSessionHasNoErrors();
        $this->send(['G1'])->assertCreated();
        $this->assertNull($this->tickets()->latest('id')->first()->kitchen_station_id);

        $other = User::where('email', 'admin@lfeen.test')->first();
        $this->actingAs($other)->delete(route('restaurant.stations.destroy', $grill))->assertNotFound();
        $this->actingAs($this->owner)->delete(route('restaurant.stations.destroy', $grill))->assertRedirect();
        $this->assertNull($this->p['G1']->category->fresh()->kitchen_station_id);
    }
}
