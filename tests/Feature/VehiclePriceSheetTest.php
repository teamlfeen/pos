<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\SerialNumber;
use App\Models\User;
use App\Services\StockService;
use App\Support\Vehicles;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** TAS-2942: ورقة سعر السيارة للمعرض (A4)، وشريط «مباعة/محجوزة»، والطباعة لعدة سيارات، وأداة المساعد */
class VehiclePriceSheetTest extends TestCase
{
    use RefreshDatabase;

    private const REDIRECT = 'https://claude.ai/api/mcp/auth_callback';

    private User $owner;

    private Establishment $est;

    private OnlineStore $store;

    private CashRegister $register;

    private Product $car;

    private Product $used;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->est = $this->owner->establishment;
        $this->est->update(['addons' => ['online_store', 'vehicles', 'deposits', 'serials'], 'prices_include_vat' => false]);
        $this->register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->est->id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'cars', 'name' => 'معرض الريادة', 'is_active' => true, 'pickup' => true, 'phone' => '0551234567']);
        $mk = fn ($extra) => Product::withTemplates()->create(array_replace(['establishment_id' => $this->est->id, 'price' => 100000, 'tax_rate_id' => null, 'type' => 'stock', 'is_active' => true, 'track_serials' => true], $extra));
        $this->car = $mk(['sku' => 'U5', 'name' => 'BAIC U5 Plus', 'has_variants' => true,
            'vehicle' => ['condition' => 'new', 'values' => ['year' => 2026, 'fuel' => 'بنزين', 'engine_size' => 1.5, 'transmission' => 'أوتوماتيك'], 'features' => ['abs', 'carplay', 'sunroof']],
            'variant_options' => [['name' => 'اللون', 'values' => ['أبيض', 'رمادي']], ['name' => 'الفئة', 'values' => ['Lux', 'Comfort']]]]);
        foreach ([['أبيض', 'Lux', 39000], ['رمادي', 'Lux', 39000], ['أبيض', 'Comfort', 35000]] as $i => [$c, $t, $price]) {
            $v = $mk(['sku' => 'U5-'.$i, 'name' => "U5 — {$c} {$t}", 'parent_id' => $this->car->id, 'price' => $price, 'variant_values' => ['اللون' => $c, 'الفئة' => $t]]);
            if ($t === 'Comfort') {
                $v->update(['vehicle' => ['condition' => 'new', 'values' => [], 'features' => ['abs']]]);
            }
        }
        $this->receive($this->variant('أبيض', 'Lux'), ['VIN-W1']);
        $this->receive($this->variant('رمادي', 'Lux'), ['VIN-G1']);
        $this->used = $mk(['sku' => 'CAMRY', 'name' => 'تويوتا كامري', 'price' => 60000, 'track_serials' => true,
            'vehicle' => ['condition' => 'used', 'values' => ['year' => 2022, 'mileage' => 64000]]]);
        $this->receive($this->used, ['JTNB11HK0J3000001']);
    }

    private function variant(string $colour, string $trim): Product
    {
        return Product::where('parent_id', $this->car->id)->get()->first(fn ($v) => $v->variant_values['اللون'] === $colour && $v->variant_values['الفئة'] === $trim);
    }

    private function receive(Product $p, array $serials): void
    {
        app(StockService::class)->move($this->register->location_id, $p, count($serials), 'adjustment', null, $this->owner, 30000, false, ['serials' => $serials]);
    }

    public function test_the_sheet_shows_prices_qr_specs_and_features_of_the_chosen_trim(): void
    {
        $this->actingAs($this->owner)->get(route('vehicles.show', $this->car))->assertOk()->assertSee('data-open-sheet', false)->assertSee('id="dlg-sheet"', false);

        $white = $this->variant('أبيض', 'Lux');
        $res = $this->actingAs($this->owner)->get(route('vehicles.price-sheet', ['product' => $this->car, 'v' => $white->public_id, 'noprint' => 1]))->assertOk();
        $res->assertSee('BAIC U5 Plus 2026')->assertSee('أبيض · Lux')->assertSee('data-qr', false)->assertSee('للتفاصيل امسح هنا')
            ->assertSee('39,000')->assertSee('44,850')->assertSee('السعر بعد الضريبة')
            ->assertSee('المواصفات')->assertSee('ناقل الحركة')->assertSee('أوتوماتيك')->assertSee('المزايا')
            ->assertSee($this->est->vat_number)->assertSee('تاريخ الطباعة')->assertDontSee('data-banner', false);

        // فئة Comfort لها مزاياها: ما ليس فيها «غير متاح»، ويُخفى بطلب التاجر
        $comfort = $this->variant('أبيض', 'Comfort');
        $s = Vehicles::priceSheet($this->est, $this->car->fresh(), $comfort);
        $this->assertSame(35000.0, $s['net']);
        $this->assertSame(40250.0, $s['total']);
        $items = collect($s['features'])->flatMap(fn ($g) => $g['items']);
        $this->assertTrue($items->firstWhere('key', 'abs')['on']);
        $this->assertFalse($items->firstWhere('key', 'carplay')['on']);
        $this->actingAs($this->owner)->get(route('vehicles.price-sheet', ['product' => $this->car, 'v' => $comfort->public_id, 'off' => 0, 'noprint' => 1]))
            ->assertOk()->assertSee('data-feature="on"', false)->assertDontSee('data-feature="off"', false);
        $this->assertStringContainsString('?v='.$comfort->public_id, $s['url']);

        // بالإنجليزية
        $this->actingAs($this->owner)->get(route('vehicles.price-sheet', ['product' => $this->car, 'v' => $white->public_id, 'lang' => 'en', 'noprint' => 1]))
            ->assertOk()->assertSee('dir="ltr"', false)->assertSee('Price incl. VAT')->assertSee('Transmission')->assertSee('Automatic')->assertSee('Scan for details');

        // المستعملة: رقم الهيكل والممشى
        $this->actingAs($this->owner)->get(route('vehicles.price-sheet', ['product' => $this->used, 'noprint' => 1]))->assertOk()
            ->assertSee('JTNB11HK0J3000001')->assertSee('64,000 كم')->assertSee('مستعملة');

        // متغير ليس من السيارة، وسيارة منشأة أخرى
        $this->actingAs($this->owner)->get(route('vehicles.price-sheet', ['product' => $this->car, 'v' => $this->used->public_id]))->assertNotFound();
        $other = User::where('email', '!=', 'admin@sabeel.test')->whereNotNull('establishment_id')->where('establishment_id', '!=', $this->est->id)->first();
        if ($other) {
            $this->assertNotSame(200, $this->actingAs($other)->get(route('vehicles.price-sheet', ['product' => $this->car]))->status());
        }
    }

    public function test_sold_and_reserved_cars_get_a_banner_the_merchant_customises(): void
    {
        $white = $this->variant('أبيض', 'Lux');
        $grey = $this->variant('رمادي', 'Lux');
        $car = fn () => Product::withTemplates()->with('variants')->find($this->car->id);
        $this->assertNull(Vehicles::sheetStatus($car(), $white));

        // كل قطع المتغير محجوزة بعربون → محجوزة، وبيعت ولم يبق شيء → مباعة
        $order = \App\Models\OnlineOrder::create(['establishment_id' => $this->est->id, 'online_store_id' => $this->store->id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id, 'number' => 'W-1',
            'status' => 'pending', 'customer_name' => 'سارة', 'customer_phone' => '0551112233', 'fulfilment' => 'pickup', 'subtotal' => 39000, 'total' => 39000]);
        SerialNumber::where('serial', 'VIN-W1')->update(['reserved_order_id' => $order->id, 'reserved_until' => now()->addDays(3)]);
        SerialNumber::where('serial', 'VIN-G1')->update(['status' => 'sold']);
        $this->assertSame('reserved', Vehicles::sheetStatus($car(), $white));
        $this->assertSame('sold', Vehicles::sheetStatus($car(), $grey));
        $this->assertNull(Vehicles::sheetStatus($car(), $this->variant('أبيض', 'Comfort'))); // لا مخزون ولا بيع

        $res = $this->actingAs($this->owner)->get(route('vehicles.price-sheet', ['product' => $this->car, 'v' => $grey->public_id, 'noprint' => 1]))->assertOk();
        $res->assertSee('data-banner="sold"', false)->assertSee('banner-diagonal size-l', false)->assertSee('مباعة')->assertDontSee('data-total', false);

        // التخصيص: النص بلغتيه والموضع والحجم وإظهار السعر
        $this->actingAs($this->owner)->put(route('vehicles.settings.sheet'), ['sold' => 'تم البيع', 'sold_en' => 'SOLD OUT', 'reserved' => '', 'place' => 'top', 'size' => 'xl', 'price' => 1, 'off' => 0])
            ->assertRedirect()->assertSessionHas('status');
        $set = Vehicles::settings($this->est->fresh())['sheet'];
        $this->assertSame(['تم البيع', 'SOLD OUT', 'محجوزة', 'top', 'xl', true, false], [$set['sold'], $set['sold_en'], $set['reserved'], $set['place'], $set['size'], $set['price'], $set['off']]);
        $this->actingAs($this->owner)->get(route('vehicles.price-sheet', ['product' => $this->car, 'v' => $grey->public_id, 'lang' => 'en', 'noprint' => 1]))
            ->assertSee('SOLD OUT')->assertSee('banner-top size-xl', false)->assertSee('data-total', false);
        $this->actingAs($this->owner)->put(route('vehicles.settings.sheet'), ['place' => 'sideways', 'size' => 'l'])->assertSessionHasErrors('place');

        // الفرض اليدوي من نافذة الورقة يُحفظ للسيارة ويفتح الورقة
        $this->actingAs($this->owner)->post(route('vehicles.price-sheet.open', $this->car), ['v' => $white->public_id, 'lang' => 'ar', 'status' => 'none', 'off' => 1])
            ->assertRedirect(route('vehicles.price-sheet', ['product' => $this->car, 'v' => $white->public_id, 'lang' => 'ar', 'off' => 1]));
        $this->assertNull(Vehicles::sheetStatus($car(), $white));
        $this->actingAs($this->owner)->post(route('vehicles.price-sheet.open', $this->car), ['lang' => 'ar', 'status' => 'sold'])->assertRedirect();
        $this->assertSame('sold', Vehicles::sheetStatus($car(), $white));
        $this->assertSame('reserved', Vehicles::sheetStatus($car(), $white, false)); // الحالة التلقائية تظهر بجانب «تلقائي»
        $this->actingAs($this->owner)->post(route('vehicles.price-sheet.open', $this->car), ['lang' => 'ar', 'status' => 'gone'])->assertSessionHasErrors('status');
    }

    public function test_several_cars_print_at_once_from_the_list(): void
    {
        $this->actingAs($this->owner)->get(route('vehicles.index'))->assertOk()->assertSee('id="dlg-sheets"', false)->assertSee('value="'.$this->used->public_id.'"', false);
        $this->actingAs($this->owner)->post(route('vehicles.price-sheets.open'), ['cars' => [$this->used->public_id, $this->car->public_id], 'lang' => 'en'])
            ->assertRedirect(route('vehicles.price-sheets', ['ids' => $this->used->public_id.','.$this->car->public_id, 'lang' => 'en', 'off' => 0]));
        $html = $this->actingAs($this->owner)->get(route('vehicles.price-sheets', ['ids' => $this->used->public_id.','.$this->car->public_id, 'noprint' => 1]))->assertOk()->getContent();
        $this->assertSame(2, substr_count($html, 'data-sheet'));
        $this->assertLessThan(strpos($html, 'BAIC U5 Plus'), strpos($html, 'تويوتا كامري')); // بترتيب الاختيار
        $this->assertStringContainsString('35,000', $html); // أرخص فئة

        $this->actingAs($this->owner)->post(route('vehicles.price-sheets.open'), ['cars' => [], 'lang' => 'ar'])->assertSessionHasErrors('cars');
        $this->actingAs($this->owner)->get(route('vehicles.price-sheets', ['ids' => 'nope']))->assertNotFound();
    }

    public function test_the_assistant_gets_the_sheet_link(): void
    {
        $token = $this->connect(['products.read']);
        $grey = $this->variant('رمادي', 'Lux');
        $res = $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
            'params' => ['name' => 'get_vehicle_price_sheet', 'arguments' => ['product' => $this->car->public_id, 'variant' => $grey->public_id, 'lang' => 'en']]])->assertOk();
        $this->assertFalse($res->json('result.isError'));
        $d = json_decode($res->json('result.content.0.text'), true);
        $this->assertSame(route('vehicles.price-sheet', ['product' => $this->car->public_id, 'v' => $grey->public_id, 'lang' => 'en']), $d['url']);
        $this->assertEquals(39000, $d['price']);
        $this->assertEquals(44850, $d['price_with_vat']);
        $this->assertNull($d['status']);
        $this->assertSame('ar', app()->getLocale());
        $bad = $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call',
            'params' => ['name' => 'get_vehicle_price_sheet', 'arguments' => ['product' => $this->car->public_id, 'variant' => 'nope']]]);
        $this->assertTrue($bad->json('result.isError'));
    }

    private function connect(array $scopes): string
    {
        $client = $this->postJson('/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => [self::REDIRECT]])->assertCreated()->json('client_id');
        $verifier = str_repeat('v', 50);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $params = ['response_type' => 'code', 'client_id' => $client, 'redirect_uri' => self::REDIRECT, 'code_challenge' => $challenge, 'code_challenge_method' => 'S256', 'state' => 's', 'scope' => implode(' ', $scopes)];
        $location = $this->actingAs($this->owner)->post('/oauth/authorize', $params + ['decision' => 'approve', 'scopes' => $scopes, 'needs_approval' => 0])->headers->get('Location');
        auth()->logout();
        parse_str(parse_url($location, PHP_URL_QUERY), $q);

        return $this->post('/oauth/token', ['grant_type' => 'authorization_code', 'code' => $q['code'], 'client_id' => $client, 'redirect_uri' => self::REDIRECT, 'code_verifier' => $verifier])->assertOk()->json('access_token');
    }
}
