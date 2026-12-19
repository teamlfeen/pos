<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\Printer;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** الطباعة من «لفين plus» على طابعة الشبكة وAirPrint (TAS-3385): مقاس 80 وA4 في روابط الطباعة، وقائمة طابعات الشبكة للجهاز */
class AppPrintingTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->register = CashRegister::whereHas('openSession')->first();
    }

    private function sale(): string
    {
        $product = Product::where('type', 'stock')->where('track_batches', false)->where('track_serials', false)->first();
        DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $product->id])->update(['quantity' => 50]);

        return $this->actingAs($this->owner, 'sanctum')->postJson('/api/v1/pos/sales', [
            'cash_register_id' => $this->register->id,
            'client_uuid' => (string) Str::uuid(),
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 5000]],
        ])->assertCreated()->json('key');
    }

    private function openAsDevice(string $url)
    {
        $this->app['auth']->forgetGuards();

        return $this->get($url);
    }

    private function printer(array $attrs): Printer
    {
        return Printer::create($attrs + [
            'public_id' => Str::lower(Str::random(20)), 'establishment_id' => $this->owner->establishment_id,
            'branch_id' => $this->register->branch_id, 'name' => 'طابعة', 'connection' => 'network', 'host' => '192.168.1.50', 'port' => 9100, 'paper' => 'thermal80',
        ]);
    }

    public function test_receipt_for_an_80mm_network_printer_is_rendered_72mm_wide(): void
    {
        $key = $this->sale();
        $link = $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/print/invoice/'.$key.'?size=80')->assertOk()->json('data');
        $this->assertSame(['size' => '80', 'dots' => 576, 'mm' => 72], ['size' => $link['size'], 'dots' => $link['dots'], 'mm' => $link['mm']]);
        $this->assertStringContainsString('width=80', $link['url']);

        $html = $this->openAsDevice($link['url'])->assertOk()->getContent();
        $this->assertStringContainsString('width: 72mm', $html);
        $this->assertStringNotContainsString('width: 48mm', $html);

        // بلا مقاس يبقى 58 كما يطلبه تطبيق Sunmi القديم
        $old = $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/print/invoice/'.$key)->assertOk()->json('data');
        $this->assertSame(['58', 384, 48], [$old['size'], $old['dots'], $old['mm']]);
        $this->assertStringContainsString('width: 48mm', $this->openAsDevice($old['url'])->getContent());
    }

    public function test_a4_for_airprint_uses_the_a4_template_and_falls_back_to_80_where_there_is_none(): void
    {
        $key = $this->sale();
        $link = $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/print/invoice/'.$key.'?size=a4')->assertOk()->json('data');
        $this->assertSame('a4', $link['size']);
        $this->assertStringContainsString('format=a4', $link['url']);
        $html = $this->openAsDevice($link['url'])->assertOk()->getContent();
        $this->assertStringContainsString('id="device-print"', $html);
        $this->assertStringNotContainsString('width: 48mm', $html);
        $this->assertStringContainsString('window.print = function () {};', $html);

        // الورقة التجريبية بلا قالب A4: تُطبع بعرض 80، وتغيير المقاس في الرابط يبطل التوقيع
        $test = $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/print/test/'.$this->register->public_id.'?size=a4')->assertOk()->json('data');
        $this->assertSame('80', $test['size']);
        $this->openAsDevice($test['url'])->assertOk()->assertSee('اختبار الطباعة');
        $this->openAsDevice(str_replace('size=80', 'size=58', $test['url']))->assertForbidden();

        // مقاس غير معروف = 58
        $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/print/invoice/'.$key.'?size=999')->assertOk()->assertJsonPath('data.size', '58');
    }

    public function test_the_device_lists_active_network_printers_of_its_branches_only(): void
    {
        $bar = $this->printer(['name' => 'إيصالات الكاشير']);
        $this->printer(['name' => 'موقوفة', 'is_active' => false]);
        $this->printer(['name' => 'من المتصفح', 'connection' => 'browser', 'host' => null]);
        $other = Establishment::where('id', '!=', $this->owner->establishment_id)->first();
        if ($other) {
            $this->printer(['name' => 'منشأة أخرى', 'establishment_id' => $other->id, 'branch_id' => Branch::where('establishment_id', $other->id)->value('id')]);
        }

        $list = $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/printers')->assertOk()->json('data');
        $names = array_column($list, 'name');
        $this->assertContains('إيصالات الكاشير', $names);
        $this->assertNotContains('موقوفة', $names);
        $this->assertNotContains('من المتصفح', $names);
        $this->assertNotContains('منشأة أخرى', $names);
        $row = collect($list)->firstWhere('id', $bar->id);
        $this->assertSame(['192.168.1.50', 9100, 'thermal80'], [$row['host'], $row['port'], $row['paper']]);

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/printers')->assertUnauthorized();
    }
}
