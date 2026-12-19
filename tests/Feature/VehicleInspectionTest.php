<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\User;
use App\Models\VehicleLead;
use App\Support\Vehicles;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

/** TAS-2931 (ب): تقرير الفحص للمستعملة ورسم الهيكل، وفلاتر المواصفات في المتجر، وأدوات المساعد للفحص والمخزون والطلبات */
class VehicleInspectionTest extends TestCase
{
    use RefreshDatabase;

    private const REDIRECT = 'https://claude.ai/api/mcp/auth_callback';

    private User $owner;

    private Establishment $est;

    private OnlineStore $store;

    private Product $used;

    private Product $new;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->est = $this->owner->establishment;
        $this->est->update(['addons' => ['online_store', 'vehicles', 'deposits', 'serials']]);
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['establishment_id' => $this->est->id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'cars', 'name' => 'معرض الريادة', 'is_active' => true, 'pickup' => true]);
        $mk = fn ($x) => Product::withTemplates()->create(array_replace(['establishment_id' => $this->est->id, 'price' => 60000, 'vat_rate' => 0, 'type' => 'service', 'is_active' => true], $x));
        $this->used = $mk(['sku' => 'CAMRY', 'name' => 'تويوتا كامري 2022', 'gallery' => ['products/1-aaaaaaaaaa.webp', 'products/2-bbbbbbbbbb.webp'],
            'vehicle' => ['condition' => 'used', 'values' => ['year' => 2022, 'fuel' => 'بنزين', 'mileage' => 64000], 'photos' => ['2-bbbbbbbbbb.webp' => 'dmg']]]);
        $this->new = $mk(['sku' => 'EV', 'name' => 'سيارة كهربائية 2026', 'price' => 150000, 'vehicle' => ['condition' => 'new', 'values' => ['year' => 2026, 'fuel' => 'كهربائي']]]);
    }

    private function inspect(array $ins): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->owner)->put(route('vehicles.inspection', $this->used), ['ins' => $ins]);
    }

    public function test_the_merchant_records_an_inspection_with_a_body_map(): void
    {
        $this->actingAs($this->owner)->get(route('vehicles.show', $this->used))->assertOk()->assertSee('data-tab="inspection"', false)->assertSee('data-body-map', false);
        $this->actingAs($this->owner)->get(route('vehicles.show', $this->new))->assertOk()->assertDontSee('data-tab="inspection"', false);

        $this->inspect([
            'date' => '2026-11-28', 'by' => 'فحص المعرض', 'note' => 'السيارة بحالة جيدة.', 'on' => '1',
            'items' => ['engine_noise' => ['s' => 'ok'], 'brakes' => ['s' => 'note', 'n' => 'تبديل الفحمات قريبًا'], 'ac' => ['s' => 'fault'], 'tyres' => ['s' => ''], 'nope' => ['s' => 'ok']],
            'body' => ['front_bumper' => ['s' => 'respray', 'n' => 'رش تجميلي', 'p' => '2-bbbbbbbbbb.webp'], 'hood' => ['s' => 'original', 'n' => 'يُهمل', 'p' => '2-bbbbbbbbbb.webp'],
                'rr_door' => ['s' => 'replaced', 'p' => 'x-not-a-photo.webp'], 'roof' => ['s' => '']],
        ])->assertRedirect()->assertSessionHas('status');

        $ins = Vehicles::inspection($this->used->fresh());
        $this->assertEqualsCanonicalizing(['engine_noise', 'brakes', 'ac'], array_keys($ins['items'])); // غير المفحوص والمجهول لا يُحفظان
        $this->assertSame(['s' => 'original'], $ins['body']['hood']); // الأصلي بلا وصف ولا صورة
        $this->assertSame('2-bbbbbbbbbb.webp', $ins['body']['front_bumper']['p']);
        $this->assertArrayNotHasKey('p', $ins['body']['rr_door']); // صورة ليست من صور السيارة
        $this->assertArrayNotHasKey('roof', $ins['body']);
        // (1 + 0.5 + 0) بنود + (0.5 + 1 + 0) أجزاء = 3 من 6
        $this->assertSame(50, Vehicles::inspectionScore($ins));

        $this->inspect(['items' => ['engine_noise' => ['s' => 'broken']]])->assertSessionHasErrors('ins.items.engine_noise.s');
        $this->inspect(['date' => '28/11/2026'])->assertSessionHasErrors('ins.date');

        // التقرير للطباعة: العيوب مرقّمة (أجزاء الهيكل أولًا ثم البنود)
        $report = Vehicles::inspectionReport($this->used->fresh(), false);
        $this->assertSame(['الصدام الأمامي', 'الباب الخلفي الأيمن', 'الفرامل', 'التكييف'], array_column($report['defects'], 'label'));
        $this->assertSame(1, $report['body']['front_bumper']['n']);
        $this->assertNull($report['body']['hood']['n']);
        $this->actingAs($this->owner)->get(route('vehicles.inspection.print', $this->used))->assertOk()
            ->assertSee('تقرير فحص السيارة')->assertSee('50%')->assertSee('تبديل الفحمات قريبًا')->assertSee('فحص المعرض');
        $this->actingAs($this->owner)->get(route('vehicles.inspection.print', $this->new))->assertNotFound();
    }

    public function test_the_store_shows_the_report_only_when_the_merchant_allows_it(): void
    {
        $this->inspect(['on' => '1', 'items' => ['engine_noise' => ['s' => 'ok'], 'gearbox' => ['s' => 'ok']], 'body' => ['trunk' => ['s' => 'scratch', 'n' => 'خدش 4 سم']]]);
        $page = $this->get(route('store.product', [$this->store->slug, $this->used->public_id]))->assertOk();
        $page->assertSee('data-veh-inspection', false)->assertSee('مفحوصة 83%')->assertSee('خدش 4 سم')->assertSee('التقرير الكامل للطباعة');
        $this->get(route('store.vehicle-report', [$this->store->slug, $this->used->public_id]))->assertOk()->assertSee('83%')->assertSee('الشنطة');

        $this->inspect(['on' => '0', 'items' => ['engine_noise' => ['s' => 'ok']]]);
        $this->get(route('store.product', [$this->store->slug, $this->used->public_id]))->assertOk()->assertDontSee('data-veh-inspection', false)->assertDontSee('مفحوصة');
        $this->get(route('store.vehicle-report', [$this->store->slug, $this->used->public_id]))->assertNotFound();
        $this->get(route('store.vehicle-report', [$this->store->slug, $this->new->public_id]))->assertNotFound();
    }

    public function test_spec_filters_narrow_the_store_listing(): void
    {
        $url = route('store.products', $this->store->slug);
        $this->get($url)->assertOk()->assertSee('data-filter="spec"', false)->assertSee('نوع الوقود')->assertSee('كهربائي')->assertSee('سنة الصنع');

        $names = fn ($q) => collect($this->get($url.'?'.http_build_query($q))->assertOk()->viewData('page')->items())->pluck('name')->all();
        $this->assertSame(['سيارة كهربائية 2026'], $names(['sp' => ['fuel' => ['كهربائي']]]));
        $this->assertSame(['تويوتا كامري 2022'], $names(['sp' => ['year' => ['max' => 2023]]]));
        $this->assertSame([], $names(['sp' => ['fuel' => ['كهربائي'], 'year' => ['max' => 2023]]]));
        $this->get($url.'?'.http_build_query(['sp' => ['fuel' => ['كهربائي']]]))->assertSee('نوع الوقود: كهربائي');
        // قيمة ليست في الخيارات تُهمل، ومدخل غير مصفوفة لا يكسر الصفحة
        $this->assertSame($names([]), $names(['sp' => ['fuel' => ['ماء']]]));
        $this->get($url.'?sp=x')->assertOk();

        // بلا إضافة السيارات لا تظهر الفلاتر
        $this->est->update(['addons' => ['online_store']]);
        $this->get($url)->assertOk()->assertDontSee('data-filter="spec"', false);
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

    private function tool(string $token, string $name, array $args = []): array
    {
        $res = $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $args]])->assertOk();

        return ['error' => $res->json('result.isError'), 'data' => json_decode($res->json('result.content.0.text'), true)];
    }

    public function test_the_assistant_writes_the_inspection_reads_stock_and_handles_leads(): void
    {
        $token = $this->connect(['products.read', 'products.write']);
        $r = $this->tool($token, 'save_vehicle', ['product' => $this->used->public_id, 'inspection' => ['by' => 'فحص المعرض', 'items' => ['ac' => 'ok', 'brakes' => ['s' => 'note', 'n' => 'الفحمات']],
            'body' => ['hood' => ['s' => 'dent', 'p' => '2-bbbbbbbbbb.webp']]]]);
        $this->assertFalse($r['error'], json_encode($r['data'], JSON_UNESCAPED_UNICODE));
        $this->assertSame(67, $r['data']['vehicle']['inspection']['score']);
        $this->assertArrayHasKey('rr_door', $r['data']['vehicle']['inspection_keys']['panels']);
        // الدمج: null يمسح، والباقي يبقى، والقيم الأخرى للسيارة لا تتأثر
        $this->assertFalse($this->tool($token, 'save_vehicle', ['product' => $this->used->public_id, 'inspection' => ['body' => ['hood' => null]]])['error']);
        $ins = Vehicles::inspection($this->used->fresh());
        $this->assertSame([], $ins['body']);
        $this->assertEqualsCanonicalizing(['ac', 'brakes'], array_keys($ins['items']));
        $this->assertEquals(64000, Vehicles::data($this->used->fresh())['values']['mileage']);
        foreach ([['items' => ['nope' => 'ok']], ['items' => ['ac' => 'broken']], ['body' => ['hood' => ['s' => 'dent', 'p' => 'x.webp']]], ['date' => '28/11/2026']] as $bad) {
            $this->assertTrue($this->tool($token, 'save_vehicle', ['product' => $this->used->public_id, 'inspection' => $bad])['error'], json_encode($bad, JSON_UNESCAPED_UNICODE));
        }

        $stock = $this->tool($token, 'get_vehicle_stock', ['product' => $this->used->public_id]);
        $this->assertFalse($stock['error']);
        $this->assertSame([], $stock['data']['units']);

        // الطلبات فيها اسم العميل وجواله: تحتاج صلاحية «طلبات المتجر»
        $lead = VehicleLead::create(['establishment_id' => $this->est->id, 'kind' => 'test_drive', 'product_id' => $this->used->id, 'name' => 'فهد', 'phone' => '0551112233']);
        $this->assertTrue($this->tool($token, 'list_vehicle_leads')['error']);
        $orders = $this->connect(['orders.read']);
        $list = $this->tool($orders, 'list_vehicle_leads', ['kind' => 'test_drive'])['data'];
        $this->assertSame(1, $list['total']);
        $this->assertSame('0551112233', $list['leads'][0]['phone']);
        $u = $this->tool($orders, 'update_vehicle_lead', ['lead' => $lead->public_id, 'status' => 'scheduled', 'preferred_on' => '2026-12-10', 'staff_note' => 'يحضر العاشرة صباحًا']);
        $this->assertFalse($u['error'], json_encode($u['data'], JSON_UNESCAPED_UNICODE));
        $lead->refresh();
        $this->assertSame('scheduled', $lead->status);
        $this->assertSame('2026-12-10', $lead->preferred_on->toDateString());
        $this->assertTrue($this->tool($orders, 'update_vehicle_lead', ['lead' => $lead->public_id, 'status' => 'lost'])['error']);
        $this->assertSame(0, $this->tool($orders, 'list_vehicle_leads', ['status' => 'done'])['data']['total']);
        $this->assertDatabaseHas('mcp_changes', ['tool' => 'update_vehicle_lead', 'target_type' => 'vehicle_lead', 'target_id' => $lead->id]);
    }
}
