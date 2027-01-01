<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\ModifierOption;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Platform\DemoAccounts;
use App\Services\SmartReorder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** TAS-3963: خامات المقهى بوحداتها، وخصمها بالوصفة عند البيع، وأمر الشراء للمورد المفضل عند النقص */
class CafeRawMaterialsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seed(DatabaseSeeder::class);
        $this->artisan('demo:accounts', ['keys' => ['cafe']])->assertSuccessful();
    }

    private function level(Product $p, int $location): float
    {
        return (float) DB::table('stock_levels')->where(['location_id' => $location, 'product_id' => $p->id])->value('quantity');
    }

    public function test_the_cafe_preview_sells_from_raw_materials_and_orders_them_from_the_supplier(): void
    {
        $owner = User::where('email', DemoAccounts::email('cafe'))->firstOrFail();
        $est = $owner->establishment;
        $raw = fn (string $sku) => Product::where(['establishment_id' => $est->id, 'sku' => $sku])->firstOrFail();
        [$beans, $milk, $oat, $ice] = [$raw('R01'), $raw('R03'), $raw('R05'), $raw('R08')];

        // الخامات: غير معروضة للبيع، بأصغر وحدة، ووحدة شراء افتراضية، ومورد مفضل، وحد طلب
        $this->assertFalse($milk->is_sellable);
        $this->assertSame('مل', $milk->unit);
        $this->assertSame(['كرتون 12 لتر', 12000.0], [$milk->units()->where('is_default_purchase', true)->value('name'), (float) $milk->units()->value('factor')]);
        $this->assertSame('مؤسسة الألبان الطازجة', $milk->preferredSupplier?->name ?? \App\Models\Party::find($milk->preferred_supplier_id)?->name);
        $register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $est->id))->firstOrFail();
        $this->assertEquals(12000, DB::table('stock_levels')->where(['location_id' => $register->location_id, 'product_id' => $milk->id])->value('reorder_level'));

        // الوصفة وتكلفتها، و«حليب الشوفان» يحل محل الطازج
        $iced = Product::where(['establishment_id' => $est->id, 'name_en' => 'Iced latte'])->firstOrFail();
        $this->assertEquals(['R01' => 18, 'R03' => 200, 'R08' => 150, 'R16' => 1, 'R17' => 1], $iced->components->mapWithKeys(fn ($c) => [$c->sku => (float) $c->pivot->quantity])->sortKeys()->all());
        $this->assertEquals($iced->bundleCost(), (float) $iced->cost);
        $oatOpt = ModifierOption::where('name', 'حليب الشوفان')->whereHas('group', fn ($g) => $g->where('establishment_id', $est->id))->firstOrFail();
        $this->assertSame([$oat->id, $milk->id], [$oatOpt->product_id, $oatOpt->replaces_id]);
        $this->assertSame('send', SmartReorder::settings($est->fresh())['mode']);

        // البيع: آيس لاتيه بالشوفان يخصم البن والشوفان والثلج، ولا يمس الطازج
        $loc = $register->location_id;
        [$b0, $m0, $o0, $i0] = [$this->level($beans, $loc), $this->level($milk, $loc), $this->level($oat, $loc), $this->level($ice, $loc)];
        $full = ModifierOption::where('name', 'حليب كامل الدسم')->whereHas('group', fn ($g) => $g->where('establishment_id', $est->id))->value('id');
        $this->actingAs($owner)->postJson(route('pos.store'), ['cash_register_id' => $register->id, 'items' => [
            ['product_id' => $iced->id, 'quantity' => 2, 'modifiers' => [$oatOpt->id]],
            ['product_id' => $iced->id, 'quantity' => 1, 'modifiers' => [$full]],
        ], 'payments' => [['method' => 'cash', 'amount' => 200]]])->assertCreated();
        $this->assertEquals([$b0 - 54, $m0 - 200, $o0 - 400, $i0 - 450], [$this->level($beans, $loc), $this->level($milk, $loc), $this->level($oat, $loc), $this->level($ice, $loc)]);

        // النقص: البن تحت حد الطلب ← الطلبيات الذكية تقترحه للمحمصة بوحدة الشراء، وأمر الشراء يُنشأ ويُرسل لها
        DB::table('stock_levels')->where(['location_id' => $loc, 'product_id' => $beans->id])->update(['quantity' => 1500]);
        $group = app(SmartReorder::class)->proposals($est->id, collect([$loc]))['groups']->first(fn ($g) => $g['supplier']?->name === 'محمصة البن الذهبي');
        $this->assertNotNull($group);
        $line = collect($group['lines'])->firstWhere('product_id', $beans->id);
        $this->assertNotNull($line);
        $this->assertSame('كيس 1 كجم', \App\Models\ProductUnit::find($line['unit_id'])?->name);
        [$items, , $created] = app(SmartReorder::class)->runDaily($est->fresh());
        $this->assertGreaterThan(0, $items);
        $po = PurchaseOrder::where('establishment_id', $est->id)->where('party_id', $group['supplier']->id)->latest('id')->firstOrFail();
        $this->assertTrue($po->items->contains('product_id', $beans->id));
        $this->assertStringStartsWith('https://wa.me/966551200302', (string) app(SmartReorder::class)->send($po->fresh()));
        $this->actingAs($owner)->get(route('smart-reorder.index'))->assertOk(); // الإضافة مفعّلة للمقهى، والبن في المسودة فلا يُقترح مرة ثانية

        // إيقاف الإضافة يوقف الإرسال اليومي ولو بقي الوضع «إرسال»
        $est->refresh()->update(['addons' => array_values(array_diff($est->addons ?? [], ['smart_purchasing']))]);
        $this->assertSame([0, 0, 0], app(SmartReorder::class)->runDaily($est->fresh()));
    }

    public function test_the_cafe_preview_shows_each_drink_with_its_share_of_salaries_and_rent(): void
    {
        // TAS-3967: مصروفات الشهر على فرع المقهى، ووقت التحضير للمشروبات، فيظهر نصيب كل صنف وصافي ربحه
        $owner = User::where('email', DemoAccounts::email('cafe'))->firstOrFail();
        $est = $owner->establishment;
        $this->assertTrue((bool) ($est->settings['demo_overheads'] ?? false));
        $expenses = fn () => \App\Models\CashMovement::where(['establishment_id' => $est->id, 'category' => 'expense'])->pluck('amount', 'expense_type')->map(fn ($v) => (float) $v)->all();
        $paid = $expenses();
        $this->assertEqualsWithDelta($paid['salaries'] * 8 / 22, $paid['rent'], 0.05); // رواتب 22% وإيجار 8% من مبيعات الشهر
        $this->assertGreaterThan(0, $paid['utilities']);
        $this->assertGreaterThan(0, Product::where('establishment_id', $est->id)->where('is_sellable', true)->whereNotNull('prep_minutes')->count());
        $this->artisan('demo:accounts', ['keys' => ['cafe']])->assertSuccessful(); // التكرار لا يضاعف المصروفات
        $this->assertSame($paid, $expenses());
        // طريقة الدفع معروفة، فلوحة التحكم تعرض آخر الحركات المالية بلا خطأ
        $this->assertSame([], \App\Models\CashMovement::where('establishment_id', $est->id)->whereNotIn('method', array_keys(\App\Models\CashMovement::VOUCHER_METHODS))->pluck('method')->all());
        $this->actingAs($owner)->get(route('dashboard'))->assertOk()->assertSee('رواتب الموظفين');

        $this->actingAs($owner)->get(route('reports.show', ['item-profitability', 'range' => 'month', 'alloc_basis' => 'prep']))->assertOk()
            ->assertSee('نصيب الرواتب')->assertSee('تغليف')->assertSee('صافي الربح');
        $request = \Illuminate\Http\Request::create('/', 'GET', ['range' => 'month']);
        $rows = (new \App\Reports\Finance\ItemProfitability)->rows(new \App\Reports\ReportContext($request, $owner, \App\Support\DateRange::fromRequest($request)));
        $this->assertNotEmpty($rows);
        $this->assertEqualsWithDelta($paid['salaries'], $rows->sum('salaries'), 0.05);
        $this->assertGreaterThan(0, $rows->sum('packaging'));
    }
}
