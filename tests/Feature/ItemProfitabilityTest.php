<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Plan;
use App\Models\Product;
use App\Models\User;
use App\Reports\Finance\ItemProfitability;
use App\Reports\ReportContext;
use App\Reports\Stock\SalesForecast;
use App\Services\BranchCosts;
use App\Services\RegisterSessionService;
use App\Services\StockService;
use App\Support\DateRange;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Tests\TestCase;

/** التكلفة الكاملة لكل صنف وتوقع المبيعات (TAS-3967، طلب حسن 26/12): الخامات والتغليف ونصيب الرواتب والإيجار، والأيام المماثلة والخامات المطلوبة */
class ItemProfitabilityTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Product $latte;

    private Product $tea;

    private Product $beans;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'مقهى الربحية', 'owner_name' => 'سارة', 'email' => 'profit@cafe.test', 'phone' => '0501113377',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect();
        auth()->logout();
        $this->owner = User::where('email', 'profit@cafe.test')->first();
        $this->owner->establishment->update(['prices_include_vat' => false]);
        $this->register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->first();
        app(RegisterSessionService::class)->open($this->register, 0, $this->owner);
        $this->beans = $this->add('BEAN', ['name' => 'بن مختص', 'type' => 'stock', 'is_sellable' => 0, 'unit' => 'جرام', 'cost' => 0.1, 'material_kind' => 'ingredient']);
        $leaf = $this->add('LEAF', ['name' => 'ورق شاي', 'type' => 'stock', 'is_sellable' => 0, 'unit' => 'جرام', 'cost' => 0.05, 'material_kind' => 'ingredient']);
        $cup = $this->add('CUP', ['name' => 'كوب ورقي', 'type' => 'stock', 'is_sellable' => 0, 'cost' => 0.5, 'material_kind' => 'packaging']);
        foreach ([[$this->beans, 180], [$leaf, 1000], [$cup, 500]] as [$p, $q]) {
            app(StockService::class)->move($this->register->location_id, $p, $q, 'manual_fill', null, $this->owner, (float) $p->cost);
        }
        $this->latte = $this->add('LAT', ['name' => 'لاتيه', 'type' => 'made', 'price' => 15, 'prep_minutes' => 3,
            'components' => [['component_id' => $this->beans->id, 'quantity' => 18], ['component_id' => $cup->id, 'quantity' => 1]]]);
        $this->tea = $this->add('TEA', ['name' => 'شاي', 'type' => 'made', 'price' => 5, 'prep_minutes' => 1,
            'components' => [['component_id' => $leaf->id, 'quantity' => 2], ['component_id' => $cup->id, 'quantity' => 1]]]);
    }

    private function add(string $sku, array $p): Product
    {
        $this->actingAs($this->owner)->post(route('products.store'), $p + ['sku' => $sku, 'unit' => 'حبة', 'price' => 0, 'is_active' => 1])->assertSessionHasNoErrors();

        return Product::where(['establishment_id' => $this->owner->establishment_id, 'sku' => $sku])->firstOrFail();
    }

    private function sell(array $items): void
    {
        $this->actingAs($this->owner)->postJson(route('pos.store'), ['cash_register_id' => $this->register->id, 'allow_negative' => 1,
            'items' => array_map(fn ($i) => ['product_id' => $i[0]->id, 'quantity' => $i[1]], $items), 'payments' => [['method' => 'cash', 'amount' => 500]]])->assertSuccessful();
    }

    private function report(string $class, array $query): Collection
    {
        $request = Request::create('/', 'GET', $query);
        $ctx = new ReportContext($request, $this->owner, DateRange::fromRequest($request));
        $report = new $class;

        $rows = $report->rows($ctx);

        return isset($rows->first()['name']) ? $rows->keyBy('name') : $rows;
    }

    /** مصروفات الفرع في الفترة كما في تقرير ربح الفروع: رواتب 100، وإيجار 40 وخدمات 10، وأخرى 20 */
    private function overheads(): void
    {
        $branchId = (string) $this->register->branch_id;
        $this->partialMock(BranchCosts::class, fn ($m) => $m->shouldReceive('profit')->andReturn(['branches' => [
            $branchId => ['salaries' => 100, 'rent' => 40, 'utilities' => 10, 'depreciation' => 0, 'other_opex' => 20, 'bank' => 0],
        ]]));
    }

    public function test_full_cost_splits_materials_packaging_and_allocates_overheads_by_the_chosen_basis(): void
    {
        $this->sell([[$this->latte, 2], [$this->tea, 2]]);
        $this->overheads();

        $units = $this->report(ItemProfitability::class, ['range' => 'today', 'alloc_basis' => 'units']);
        $l = $units['لاتيه'];
        $this->assertEqualsWithDelta(30, $l['net'], 0.01);
        $this->assertEqualsWithDelta(3.6, $l['materials'], 0.01); // 2 × 18 جرام × 0.10
        $this->assertEqualsWithDelta(1.0, $l['packaging'], 0.01); // كوبان
        $this->assertEqualsWithDelta(2.3, $l['unit_cost'], 0.01);
        $this->assertEqualsWithDelta(15.3, $l['food_cost'], 0.05); // 4.6 ÷ 30
        $this->assertEqualsWithDelta(50, $l['salaries'], 0.01); // نصف الوحدات
        $this->assertEqualsWithDelta(25, $l['rent'], 0.01); // (40 + 10) ÷ 2
        $this->assertEqualsWithDelta(10, $l['other'], 0.01);
        $this->assertEqualsWithDelta(89.6, $l['full_cost'], 0.01);
        $this->assertEqualsWithDelta(44.8, $l['full_unit'], 0.01);
        $this->assertEqualsWithDelta(-59.6, $l['profit'], 0.01);
        $this->assertEqualsWithDelta(0.2, $units['شاي']['materials'], 0.01);

        // نسبة من المبيعات: اللاتيه 30 من 40 = ثلاثة أرباع المصروفات
        $sales = $this->report(ItemProfitability::class, ['range' => 'today', 'alloc_basis' => 'sales']);
        $this->assertEqualsWithDelta(75, $sales['لاتيه']['salaries'], 0.01);
        $this->assertEqualsWithDelta(25, $sales['شاي']['salaries'], 0.01);
        $this->assertEqualsWithDelta(170, $sales->sum('salaries') + $sales->sum('rent') + $sales->sum('other'), 0.01); // التوزيع يحفظ المجموع

        // وقت التحضير: 2 × 3 دقائق مقابل 2 × دقيقة
        $prep = $this->report(ItemProfitability::class, ['range' => 'today', 'alloc_basis' => 'prep']);
        $this->assertEqualsWithDelta(75, $prep['لاتيه']['salaries'], 0.01);
        $this->assertEquals(3.0, (float) $this->latte->fresh()->prep_minutes);
    }

    public function test_report_page_renders_with_basis_filter_and_needs_finance_permission(): void
    {
        $this->sell([[$this->latte, 1]]);
        $this->actingAs($this->owner)->get(route('reports.show', ['item-profitability', 'range' => 'today']))->assertOk()
            ->assertSee('ربحية الأصناف')->assertSee('لاتيه')->assertSee('نصيب الرواتب')->assertSee('حسب وقت التحضير');
        $this->get(route('reports.show', ['item-profitability', 'range' => 'today', 'export' => 'csv']))->assertOk();
        $this->get(route('reports.export', ['item-profitability', 'csv', 'range' => 'today']))->assertOk();
        $this->get(route('reports.index'))->assertOk()->assertSee('ربحية الأصناف')->assertSee('توقع المبيعات');
    }

    public function test_forecast_uses_the_same_weekday_weighted_and_turns_into_raw_material_needs(): void
    {
        $tomorrow = Carbon::now(config('app.display_timezone'))->startOfDay()->addDay();
        foreach ([7, 14] as $back) {
            $this->travelTo($tomorrow->copy()->subDays($back)->setTime(12, 0));
            $this->sell([[$this->latte, 4]]);
        }
        $this->travelBack();

        $items = $this->report(SalesForecast::class, ['forecast_weeks' => '4', 'forecast_days' => '7']);
        $row = $items['لاتيه'];
        $this->assertEqualsWithDelta(2.8, $row['d'.$tomorrow->format('md')], 0.01); // (4×4 + 4×3) ÷ 10
        $this->assertEqualsWithDelta(2.8, $row['qty'], 0.01); // بقية أيام الأسبوع بلا بيع
        $this->assertEqualsWithDelta(42, $row['net'], 0.01);

        $materials = $this->report(SalesForecast::class, ['forecast_weeks' => '4', 'forecast_view' => 'materials']);
        $beans = $materials['بن مختص'];
        $this->assertEqualsWithDelta(50.4, $beans['need'], 0.01); // 2.8 × 18 جرام
        $this->assertEqualsWithDelta(180 - 8 * 18, $beans['stock'], 0.01); // 30 ناقص ما بيع
        $this->assertStringStartsWith('15 ', $beans['buy']); // 50.4 − 36 = 14.4 ← 15
        $this->assertArrayHasKey('كوب ورقي', $materials->all());

        $days = $this->report(SalesForecast::class, ['forecast_view' => 'days', 'forecast_weeks' => '4'])->values();
        $this->assertCount(7, $days);
        $this->assertEquals(1.0, $days[0]['factor']);

        $this->actingAs($this->owner)->get(route('reports.show', ['sales-forecast', 'forecast_weeks' => '4']))->assertOk()->assertSee('توقع المبيعات')->assertSee('لاتيه');
        $this->get(route('reports.show', ['sales-forecast', 'forecast_view' => 'materials']))->assertOk()->assertSee('بن مختص')->assertSee('المقترح شراؤه');
    }

    public function test_ramadan_days_take_their_factor_from_last_ramadan(): void
    {
        // يوم 17/02/2026: الغد أول رمضان 1447 (18/02)، ومقابله أول رمضان 1446 (01/03/2025)
        $at = fn (string $d) => Carbon::parse($d.' 12:00', config('app.display_timezone'));
        $this->travelTo($at('2025-01-28'));
        $this->sell([[$this->tea, 1]]);
        foreach (range(0, 4) as $i) {
            $this->travelTo($at('2025-02-28')->addDays($i));
            $this->sell([[$this->tea, 10]]);
        }
        foreach ([7, 14] as $back) {
            $this->travelTo($at('2026-02-18')->subDays($back));
            $this->sell([[$this->tea, 2]]);
        }
        $this->travelTo($at('2026-02-17'));

        $days = $this->report(SalesForecast::class, ['forecast_view' => 'days', 'forecast_weeks' => '4'])->values();
        $this->assertStringContainsString('رمضان', $days[0]['occasion']);
        $this->assertEquals(2.5, $days[0]['factor']); // 10 في اليوم مقابل أقل من واحد قبله، والحد الأعلى 2.5
        $items = $this->report(SalesForecast::class, ['forecast_weeks' => '4']);
        $this->assertEqualsWithDelta(1.4 * 2.5, $items['شاي']['d0218'], 0.01); // (2×4 + 2×3) ÷ 10 × 2.5
    }

    public function test_raw_material_usage_compares_recipes_with_waste_and_counts(): void
    {
        $this->sell([[$this->latte, 2]]); // 36 جرامًا بالوصفة
        app(StockService::class)->move($this->register->location_id, $this->beans, -5, 'waste', null, $this->owner, 0.1, true);
        app(StockService::class)->move($this->register->location_id, $this->beans, -3, 'count', null, $this->owner, 0.1, true);

        $b = $this->report(\App\Reports\Stock\MaterialUsage::class, ['range' => 'today'])['بن مختص'];
        $this->assertEquals([36.0, 36.0, 5.0, 3.0, 44.0], [$b['recipe'], $b['theoretical'], $b['waste'], $b['count'], $b['actual']]);
        $this->assertEqualsWithDelta(22.2, $b['variance'], 0.05);
        $this->assertEqualsWithDelta(0.8, $b['cost'], 0.001);
        $this->actingAs($this->owner)->get(route('reports.show', ['material-usage', 'range' => 'today']))->assertOk()->assertSee('الاستهلاك النظري')->assertSee('بن مختص');
    }
}
