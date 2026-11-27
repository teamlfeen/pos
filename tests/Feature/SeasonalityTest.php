<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\Product;
use App\Models\SalesHistory;
use App\Models\User;
use App\Services\Seasonality;
use App\Services\StockPlanning;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** موسمية المبيعات: المؤشر الشهري، الذروة والركود، الإجراء المقترح، التوقع، ومعامل الموسم في اقتراح الطلب */
class SeasonalityTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->whereNull('parent_id')
            ->where('has_variants', false)->where('name', 'شماغ')->firstOrFail();
        SalesHistory::where('product_id', $this->product->id)->delete();
        DB::table('stock_movements')->where('product_id', $this->product->id)->whereIn('reason', ['sale', 'sale_return'])->delete();
    }

    /** سنتان: 10 قطع شهريًا، و40 في يونيو ويوليو، و2 في ديسمبر */
    private function history(string $until = '2026-10'): void
    {
        $d = CarbonImmutable::createFromFormat('!Y-m', $until)->subMonthsNoOverflow(23);
        for ($i = 0; $i < 24; $i++, $d = $d->addMonthNoOverflow()) {
            $q = match ((int) $d->format('n')) { 6, 7 => 40, 12 => 2, default => 10 };
            SalesHistory::create(['establishment_id' => $this->owner->establishment_id, 'product_id' => $this->product->id, 'month' => $d->format('Y-m'), 'quantity' => $q]);
        }
    }

    private function profile(string $now): array
    {
        $svc = app(Seasonality::class);
        $at = CarbonImmutable::parse($now, config('app.display_timezone'));

        return $svc->profile($svc->series($this->owner->establishment_id, $this->locs(), [$this->product->id], $at)[$this->product->id] ?? [], $at);
    }

    public function test_index_peaks_lows_and_order_month(): void
    {
        $this->history();
        $p = $this->profile('2026-11-15');
        $this->assertSame('ok', $p['status']);
        $this->assertSame(24, $p['span']);
        // المتوسط العام = (10×9 + 40×2 + 2) ÷ 12 = 14.33
        $this->assertEqualsWithDelta(14.33, $p['monthly'], 0.01);
        $this->assertSame([6, 7], $p['peaks']);
        $this->assertContains(12, $p['lows']);
        $this->assertSame('dead', $p['levels'][12]);
        $this->assertSame([5], $p['order_months']);
        $this->assertEqualsWithDelta(2.79, $p['index'][6], 0.01);
        // نوفمبر طبيعي (0.7 = منخفض)، وديسمبر ركود ← خفّض الطلب
        $this->assertSame('low', $p['levels'][11]);
        $this->assertSame('slow', $p['action']);
        // التوقع: المستوى بعد إزالة الموسمية × مؤشر الشهر
        $this->assertCount(3, $p['forecast']);
        $this->assertEqualsWithDelta(2, $p['forecast']['2026-12'], 0.6);
        $this->assertSame(0.0, $p['yoy']);
    }

    public function test_action_before_and_during_peak(): void
    {
        $this->history('2026-03');
        $this->assertSame('prepare', $this->profile('2026-04-10')['action']);
        $this->assertStringContainsString('يونيو', $this->profile('2026-04-10')['action_note']);
        $this->assertSame('prepare', $this->profile('2026-05-10')['action']);
        $this->history('2026-05');
        $june = $this->profile('2026-06-10');
        $this->assertSame('peak', $june['action']);
        $this->assertStringContainsString('يوليو', $june['action_note']);
    }

    public function test_short_history_has_no_seasonality(): void
    {
        foreach (['2026-08' => 6, '2026-09' => 9, '2026-10' => 12] as $m => $q) {
            SalesHistory::create(['establishment_id' => $this->owner->establishment_id, 'product_id' => $this->product->id, 'month' => $m, 'quantity' => $q]);
        }
        $p = $this->profile('2026-11-20');
        $this->assertSame('short', $p['status']);
        $this->assertSame(3, $p['span']);
        $this->assertEqualsWithDelta(9, $p['monthly'], 0.001);
        $this->assertNull($p['index']);
        $this->assertSame('normal', $p['action']);
        $this->assertSame(1.0, app(Seasonality::class)->factor($p, 30, 30));
    }

    public function test_live_sales_count_with_history_and_returns_are_netted(): void
    {
        $loc = Location::find($this->locs()->first());
        Carbon::setTestNow(CarbonImmutable::parse('2026-10-12 12:00', config('app.display_timezone')));
        DB::table('stock_movements')->insert([
            ['location_id' => $loc->id, 'product_id' => $this->product->id, 'quantity' => -5, 'reason' => 'sale', 'created_at' => now()] + $this->movementDefaults(),
            ['location_id' => $loc->id, 'product_id' => $this->product->id, 'quantity' => 1, 'reason' => 'sale_return', 'created_at' => now()] + $this->movementDefaults(),
        ]);
        Carbon::setTestNow();
        SalesHistory::create(['establishment_id' => $this->owner->establishment_id, 'product_id' => $this->product->id, 'month' => '2026-10', 'quantity' => 3]);
        $s = app(Seasonality::class)->series($this->owner->establishment_id, $this->locs(), [$this->product->id], CarbonImmutable::parse('2026-11-05'));
        $this->assertEqualsWithDelta(7, $s[$this->product->id]['2026-10'], 0.001);
    }

    public function test_factor_raises_suggestion_before_peak_and_lowers_it_before_slow_season(): void
    {
        $this->history('2026-04');
        $svc = app(Seasonality::class);
        $may = $this->profile('2026-05-20');
        $this->assertGreaterThan(1.5, $svc->factor($may, 30, 30, CarbonImmutable::parse('2026-05-20')));
        $this->history('2026-10'); // يكمل حتى أكتوبر
        $nov = $this->profile('2026-11-20');
        $this->assertLessThan(1, $svc->factor($nov, 30, 30, CarbonImmutable::parse('2026-11-20')));

        // الاقتراح في تخطيط المخزون يضرب في معامل الموسم (الآن نوفمبر → ديسمبر ركود)
        Carbon::setTestNow(CarbonImmutable::parse('2026-11-20 12:00', config('app.display_timezone')));
        $loc = $this->locs()->first();
        DB::table('stock_movements')->insert(['location_id' => $loc, 'product_id' => $this->product->id, 'quantity' => -30, 'reason' => 'sale', 'created_at' => now()->subDays(3)] + $this->movementDefaults());
        DB::table('stock_levels')->where(['location_id' => $loc, 'product_id' => $this->product->id])->update(['quantity' => 0, 'reorder_level' => 0]);
        $row = StockPlanning::plan($this->owner->establishment_id, collect([$loc]), 30, 30)->firstWhere('product_id', $this->product->id);
        $this->assertLessThan(1, $row->season);
        $this->assertSame(ceil(30 * $row->season), (float) $row->suggested);
        $this->assertStringStartsWith('ركود قادم: الكمية ×', \App\Services\SmartReorder::seasonReason($row));
        $this->assertNull(\App\Services\SmartReorder::seasonReason((object) ['season' => 1.0]));
        Carbon::setTestNow();
    }

    public function test_hijri_shares_and_ramadan_linked_product(): void
    {
        $this->assertSame(1.0, \App\Support\HijriSeasons::share('ramadan', '2025-03'));
        $this->assertEqualsWithDelta(11 / 28, \App\Support\HijriSeasons::share('ramadan', '2026-02'), 0.001);
        $this->assertSame(0.0, \App\Support\HijriSeasons::share('ramadan', '2026-08'));
        $this->assertSame('2027-02-08', \App\Support\HijriSeasons::next('ramadan', CarbonImmutable::parse('2026-11-27'))[0]->toDateString());

        // البيع يتضاعف في أشهر رمضان الفعلية (يتحرك من مارس إلى فبراير) وثابت في الباقي
        $d = CarbonImmutable::parse('2024-01-01');
        for ($i = 0; $i < 35; $i++, $d = $d->addMonthNoOverflow()) {
            $share = \App\Support\HijriSeasons::share('ramadan', $d->format('Y-m'));
            SalesHistory::create(['establishment_id' => $this->owner->establishment_id, 'product_id' => $this->product->id, 'month' => $d->format('Y-m'), 'quantity' => round(20 * (1 + 2 * $share))]);
        }
        $p = $this->profile('2027-01-05');
        $this->assertArrayHasKey('ramadan', $p['hijri']);
        $this->assertGreaterThan(2, $p['hijri']['ramadan']['lift']);
        $this->assertSame('2027-01-09', $p['hijri']['ramadan']['order_by']);
        $this->assertSame('prepare', $p['action']);
        $this->assertStringContainsString('8 فبراير', $p['action_note']);
        $this->assertStringContainsString('اطلب قبل 9 يناير', $p['action_note']);
        // خلال رمضان: ذروة، ومعامل الطلب قبله أكبر من 1
        $this->assertSame('peak', $this->profile('2027-02-20')['action']);
        $this->assertGreaterThan(1.2, app(Seasonality::class)->factor($p, 30, 45, CarbonImmutable::parse('2027-01-05')));
        $this->assertArrayNotHasKey('adha', $p['hijri']);
    }

    public function test_page_lists_products_calendar_and_imports_history(): void
    {
        $this->history();
        $this->actingAs($this->owner)->get(route('seasonality.index'))->assertOk()->assertSee('موسمية المبيعات')->assertSee($this->product->name)
            ->assertSee('data-panel="calendar"', false);
        $this->get(route('seasonality.show', $this->product))->assertOk()->assertSee('يونيو')->assertSee('أشهر الذروة');

        $csv = "sku,month,quantity\n{$this->product->sku},2024-01,7\n{$this->product->sku},2024-02,8\nNOPE,2024-01,3\n{$this->product->sku},bad,1\n";
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('history.csv', $csv);
        $this->post(route('seasonality.import'), ['file' => $file])->assertRedirect()->assertSessionHas('status');
        $this->assertEqualsWithDelta(7, SalesHistory::where(['product_id' => $this->product->id, 'month' => '2024-01'])->value('quantity'), 0.001);
        // إعادة الاستيراد تستبدل الشهر ولا تكرره
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('history.csv', "sku,month,quantity\n{$this->product->sku},2024-01,9\n");
        $this->post(route('seasonality.import'), ['file' => $file])->assertRedirect();
        $this->assertSame(1, SalesHistory::where(['product_id' => $this->product->id, 'month' => '2024-01'])->count());
        $this->assertEqualsWithDelta(9, SalesHistory::where(['product_id' => $this->product->id, 'month' => '2024-01'])->value('quantity'), 0.001);

        $cashier = User::where('email', 'cashier@sabeel.test')->first();
        $this->actingAs($cashier)->get(route('seasonality.index'))->assertForbidden();
    }

    private function movementDefaults(): array
    {
        return ['user_id' => $this->owner->id, 'unit_cost' => 0, 'source_type' => null, 'source_id' => null];
    }

    private function locs(): \Illuminate\Support\Collection
    {
        return DB::table('locations')->whereIn('branch_id', $this->owner->branchIds())->orderBy('id')->pluck('id');
    }
}
