<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use App\Support\Vehicles;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

/** TAS-2931: أدوات المساعد لمعرض السيارات — القالب والتمويل، وبيانات السيارة وفئاتها، والتراجع */
class McpVehicleToolsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Product $car;

    private const REDIRECT = 'https://claude.ai/api/mcp/auth_callback';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $this->owner->establishment->update(['addons' => ['online_store', 'vehicles']]);
        $mk = fn ($x) => Product::withTemplates()->create(array_replace(['establishment_id' => $this->owner->establishment_id, 'price' => 90000, 'vat_rate' => 0, 'type' => 'service', 'is_active' => true], $x));
        $this->car = $mk(['sku' => 'CAR', 'name' => 'شاين', 'has_variants' => true, 'variant_options' => [['name' => 'اللون', 'values' => ['أبيض', 'أحمر']], ['name' => 'الفئة', 'values' => ['Standard', 'Flagship']]]]);
        foreach ([['أبيض', 'Standard'], ['أحمر', 'Standard'], ['أبيض', 'Flagship'], ['أحمر', 'Flagship']] as $i => [$c, $t]) {
            $mk(['sku' => 'CAR-'.$i, 'name' => "شاين {$c} {$t}", 'parent_id' => $this->car->id, 'variant_values' => ['اللون' => $c, 'الفئة' => $t]]);
        }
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

    private function variant(string $c, string $t): Product
    {
        return Product::where('parent_id', $this->car->id)->get()->first(fn ($v) => $v->variant_values == ['اللون' => $c, 'الفئة' => $t]);
    }

    public function test_the_assistant_writes_a_car_with_trims_and_undoes_it(): void
    {
        $read = $this->connect(['products.read']);
        $this->assertTrue($this->tool($read, 'save_vehicle', ['product' => $this->car->public_id])['error']); // القراءة لا تكتب
        $tpl = $this->tool($read, 'get_vehicle_template')['data'];
        $this->assertSame('identity', $tpl['groups'][0]['key']);
        $this->assertArrayHasKey('sunroof', $tpl['library']['exterior']['items']);

        $token = $this->connect(['products.read', 'products.write']);
        $r = $this->tool($token, 'save_vehicle', ['product' => $this->car->public_id, 'condition' => 'new', 'values' => ['year' => 2026, 'fuel' => 'بنزين', 'model' => 'شاين | Shine'],
            'features' => ['abs', 'carplay'], 'trims' => [['trim' => 'Flagship', 'values' => ['horsepower' => 136], 'features' => ['abs', 'carplay', 'sunroof']]]]);
        $this->assertFalse($r['error'], json_encode($r['data'], JSON_UNESCAPED_UNICODE));
        $this->assertSame('applied', $r['data']['status']);
        $this->assertEquals(2026, Vehicles::data($this->car->fresh())['values']['year']);
        $this->assertEquals(136, Vehicles::data($this->variant('أحمر', 'Flagship'))['values']['horsepower']);
        $this->assertSame(['abs', 'carplay', 'sunroof'], Vehicles::data($this->variant('أبيض', 'Flagship'))['features']);
        $trims = collect($r['data']['vehicle']['trims'])->keyBy('trim');
        $this->assertEqualsCanonicalizing(['أبيض', 'أحمر'], $trims['Flagship']['colors']);
        $this->assertNull($trims['Standard']['features']);

        // الأخطاء تعود للمساعد بوضوح: حقل مجهول، وقيمة خارج القائمة، وحقل عام في فئة، وفئة غير موجودة، وميزة مجهولة، ومتغير بدل القالب
        foreach ([['values' => ['nope' => 1]], ['values' => ['fuel' => 'ماء']], ['trims' => [['trim' => 'Flagship', 'values' => ['year' => 2030]]]], ['trims' => [['trim' => 'Sport']]], ['features' => ['flying']]] as $bad) {
            $this->assertTrue($this->tool($token, 'save_vehicle', ['product' => $this->car->public_id] + $bad)['error'], json_encode($bad, JSON_UNESCAPED_UNICODE));
        }
        $this->assertTrue($this->tool($token, 'save_vehicle', ['product' => $this->variant('أبيض', 'Standard')->public_id, 'condition' => 'used'])['error']);

        // دمج القيم: null يمسح، والباقي يبقى
        $this->assertFalse($this->tool($token, 'save_vehicle', ['product' => $this->car->public_id, 'values' => ['model' => null, 'seats' => 5]])['error']);
        $values = Vehicles::data($this->car->fresh())['values'];
        $this->assertArrayNotHasKey('model', $values);
        $this->assertEquals(5, $values['seats']);
        $this->assertEquals(2026, $values['year']);

        $last = $this->tool($token, 'save_vehicle', ['product' => $this->car->public_id, 'remove' => true]);
        $this->assertFalse(Vehicles::isVehicle($this->car->fresh()));
        $this->assertNull($this->variant('أحمر', 'Flagship')->vehicle);
        $this->assertFalse($this->tool($token, 'undo_change', ['change' => $last['data']['change_id']])['error']);
        $this->assertTrue(Vehicles::isVehicle($this->car->fresh()));
        $this->assertEquals(136, Vehicles::data($this->variant('أحمر', 'Flagship'))['values']['horsepower']);

        $got = $this->tool($read, 'get_vehicle', ['product' => $this->car->public_id])['data'];
        $this->assertSame('new', $got['condition']);
        $this->assertCount(2, $got['trims']);
    }

    public function test_the_assistant_edits_the_template_finance_and_deposit(): void
    {
        $token = $this->connect(['products.read', 'store.manage']);
        $tpl = $this->tool($token, 'get_vehicle_template')['data'];
        $groups = $tpl['groups'];
        $groups[0]['fields'][] = ['label' => 'رقم الإعلان', 'type' => 'text', 'icon' => 'hash'];
        $r = $this->tool($token, 'update_vehicle_template', ['groups' => $groups, 'features' => [['group' => 'tech', 'label' => 'شاشة خلفية', 'label_en' => 'Rear screen']],
            'finance' => ['down' => 10, 'dbr' => 40, 'balloon' => 20, 'providers' => [['name' => 'بنك التجربة', 'rate' => 3.5, 'perks' => ['موافقة خلال يوم'], 'perks_en' => ['Approval in a day']]]], 'deposit' => ['type' => 'percent', 'value' => 5], 'test_drive' => false]);
        $this->assertFalse($r['error'], json_encode($r['data'], JSON_UNESCAPED_UNICODE));
        $s = Vehicles::settings($this->owner->establishment->fresh());
        $this->assertSame('رقم الإعلان', collect($s['groups'][0]['fields'])->last()['label']);
        $this->assertSame('بنك التجربة', $s['finance']['providers'][0]['name']);
        $this->assertSame([12, 24, 36, 48, 60], $s['finance']['terms']); // المدد تبقى بعد الدمج
        $this->assertSame(['موافقة خلال يوم'], $s['finance']['providers'][0]['perks']); // مزايا العرض (TAS-3952)
        $this->assertEquals([40, 20], [$s['finance']['dbr'], $s['finance']['balloon']]);
        // تعديل جزء آخر من التمويل لا يمسح نسبة الاستقطاع والدفعة الأخيرة
        $r2 = $this->tool($token, 'update_vehicle_template', ['finance' => ['down' => 15]]);
        $this->assertFalse($r2['error']);
        $this->assertEquals([40, 20], [Vehicles::settings($this->owner->establishment->fresh())['finance']['dbr'], Vehicles::settings($this->owner->establishment->fresh())['finance']['balloon']]);
        $this->assertSame('percent', $s['deposit']['type']);
        $this->assertFalse($s['test_drive']);
        $this->assertCount(1, $s['features']);

        $this->assertTrue($this->tool($token, 'update_vehicle_template', ['deposit' => ['type' => 'percent', 'value' => 150]])['error']);
        $this->assertTrue($this->tool($token, 'update_vehicle_template', ['groups' => [['label' => '']]])['error']);

        $this->assertFalse($this->tool($token, 'undo_change', ['change' => $r2['data']['change_id']])['error']);
        $this->assertFalse($this->tool($token, 'undo_change', ['change' => $r['data']['change_id']])['error']);
        $this->assertArrayNotHasKey('vehicles', $this->owner->establishment->fresh()->settings ?? []);

        // بلا الإضافة تعتذر الأدوات
        $this->owner->establishment->update(['addons' => ['online_store']]);
        $this->assertTrue($this->tool($token, 'get_vehicle_template')['error']);
    }
}
