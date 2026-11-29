<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\SalesTarget;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
    }

    public function test_dashboard_compares_with_previous_period_and_shows_stock_value(): void
    {
        $stockCost = (float) DB::table('stock_levels')->join('products', 'products.id', '=', 'stock_levels.product_id')
            ->where('products.type', 'stock')->where('products.establishment_id', $this->owner->establishment_id)->whereNull('products.deleted_at')->where('stock_levels.quantity', '>', 0)
            ->selectRaw('SUM(stock_levels.quantity * products.cost) v')->value('v');

        $view = $this->actingAs($this->owner)->get(route('dashboard', ['range' => '7d']))->assertOk()
            ->assertSee('صافي الربح')->assertSee('المصروفات')->assertSee('قيمة المخزون الحالية')->assertSee('التحصيل حسب طريقة الدفع');

        $current = $view->viewData('current');
        $previous = $view->viewData('previous');
        foreach (['net', 'count', 'gross', 'expenses', 'net_profit'] as $k) {
            $this->assertArrayHasKey($k, $current);
            $this->assertArrayHasKey($k, $previous);
        }
        $this->assertEqualsWithDelta($current['gross'] + $current['income'] - $current['expenses'], $current['net_profit'], 0.01);
        $this->assertEqualsWithDelta($stockCost, $view->viewData('stock')['cost'], 0.01);
        // الفترة السابقة بنفس الطول وتنتهي قبل بداية الحالية
        [$pf, $pt] = $view->viewData('prevRange');
        $this->assertSame(now()->subDays(13)->toDateString(), $pf);
        $this->assertSame(now()->subDays(7)->toDateString(), $pt);
    }

    public function test_monthly_target_per_branch_drives_progress(): void
    {
        $branches = Branch::where('establishment_id', $this->owner->establishment_id)->get();
        $month = now()->format('Y-m');
        $targets = $branches->mapWithKeys(fn ($b, $i) => [$b->id => $i === 0 ? 10000 : 5000])->all();

        $this->actingAs($this->owner)->post(route('sales-targets.store'), ['month' => $month, 'targets' => $targets])->assertRedirect();
        $this->assertSame($branches->count(), SalesTarget::where('month', $month)->count());

        $target = $this->get(route('dashboard'))->assertOk()->assertSee('تعديل الهدف')->viewData('target');
        $this->assertEqualsWithDelta(array_sum($targets), $target['amount'], 0.01);
        $this->assertEqualsWithDelta(max(0, $target['amount'] - $target['achieved']), $target['remaining'], 0.01);

        // فلتر الفرع = هدف ذلك الفرع فقط
        $first = $branches->first();
        $this->assertEqualsWithDelta(10000, $this->get(route('dashboard', ['branch_id' => $first->id]))->viewData('target')['amount'], 0.01);

        // حقل فاضي يحذف هدف الفرع
        $this->post(route('sales-targets.store'), ['month' => $month, 'targets' => [$first->id => null]])->assertRedirect();
        $this->assertNull($this->get(route('dashboard', ['branch_id' => $first->id]))->viewData('target'));
    }

    public function test_target_requires_settings_permission_and_own_branches(): void
    {
        $cashier = User::where('email', 'cashier@sabeel.test')->first();
        $branch = Branch::first();
        $this->actingAs($cashier)->post(route('sales-targets.store'), ['month' => now()->format('Y-m'), 'targets' => [$branch->id => 100]])->assertForbidden();
        $this->actingAs($cashier)->get(route('dashboard'))->assertOk()->assertDontSee('تحديد هدف');

        $this->actingAs($this->owner)->post(route('sales-targets.store'), ['month' => now()->format('Y-m'), 'targets' => [999999 => 100]])->assertForbidden();
        $this->post(route('sales-targets.store'), ['month' => '2026/11', 'targets' => [$branch->id => 100]])->assertSessionHasErrors('month');
    }
}
