<?php

namespace Tests\Feature;

use App\Http\Controllers\ReportController;
use App\Mail\ReportMail;
use App\Models\CashRegister;
use App\Models\Category;
use App\Models\ReportDefinition;
use App\Models\User;
use App\Services\ScheduledReports;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** التقارير المخصصة (TAS-3128) */
class CustomReportTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
    }

    private function sell(): void
    {
        $cashier = User::where('email', 'cashier@sabeel.test')->first();
        $register = CashRegister::whereHas('openSession')->first();
        $products = \App\Models\Product::where('type', 'stock')->take(2)->get();
        DB::table('stock_levels')->where('location_id', $register->location_id)->update(['quantity' => 50]);
        foreach ([[3, 1], [1, 2]] as [$q1, $q2]) {
            $this->actingAs($cashier)->postJson(route('pos.store'), [
                'cash_register_id' => $register->id,
                'items' => [['product_id' => $products[0]->id, 'quantity' => $q1], ['product_id' => $products[1]->id, 'quantity' => $q2]],
                'payments' => [['method' => 'cash', 'amount' => 5000]],
            ])->assertSuccessful();
        }
    }

    private function payload(array $over = []): array
    {
        return $over + [
            'name' => 'مبيعاتي حسب التصنيف', 'source' => 'sales_lines', 'cols' => ['d.category', 'm.qty.sum', 'm.net.sum', 'm.profit.sum', 'm.net.avg'],
            'grouped' => '1', 'sort_column' => 'm.net.sum', 'sort_dir' => 'desc', 'visibility' => 'all', 'chart' => 'bar',
        ];
    }

    public function test_index_keeps_the_base_reports_and_offers_the_builder(): void
    {
        $page = $this->actingAs($this->owner)->get(route('reports.index'))->assertOk();
        $page->assertSee('+ تقرير')->assertSee('id="customReport"', false)->assertSee('المبيعات بالأسطر');
        foreach (ReportController::REPORTS as $class) {
            $page->assertSee(route('reports.show', $class::key()), false);
        }
        // «انسخ تقريرًا أساسيًا»: صفحة التقرير الأساسي فيها زر النسخ، والصفحة الرئيسية فيها إعداداته
        $this->get(route('reports.show', 'sales-by-category'))->assertOk()->assertSee(route('reports.index', ['copy' => 'sales-by-category']), false);
        $this->get(route('reports.index', ['copy' => 'sales-by-category']))->assertOk()->assertSee('"sales-by-category"', false);
    }

    public function test_create_run_edit_export_and_delete(): void
    {
        $this->sell();
        $this->actingAs($this->owner)->post(route('reports.custom.store'), $this->payload())->assertRedirect();
        $def = ReportDefinition::firstOrFail();
        $this->assertSame($this->owner->establishment_id, $def->establishment_id);
        $this->assertSame(['d.category', 'm.qty.sum', 'm.net.sum', 'm.profit.sum', 'm.net.avg'], $def->config['columns']);

        $page = $this->get(route('reports.custom.show', $def))->assertOk()->assertSee('مبيعاتي حسب التصنيف')->assertSee('صافي المبيعات (المتوسط)')->assertSee('data-chart', false);
        $page->assertSee(route('reports.custom.export', [$def, 'xlsx']), false);

        // صافي المبيعات بالأسطر يساوي مجموع الفواتير قبل الضريبة
        $report = new \App\Reports\Custom\CustomReport($def);
        $ctx = new \App\Reports\ReportContext(request(), $this->owner, \App\Support\DateRange::fromRequest(request()));
        $rows = $report->rows($ctx);
        $this->assertNotEmpty($rows);
        $subtotal = DB::table('invoices')->where('establishment_id', $this->owner->establishment_id)->where('status', 'issued')->sum('subtotal');
        $this->assertEqualsWithDelta((float) $subtotal, $report->totals($ctx, $rows)['c2'], 0.05);
        $this->assertArrayNotHasKey('c4', $report->totals($ctx, $rows)); // المتوسط لا يُجمع
        $this->assertGreaterThanOrEqual($rows->last()['c2'], $rows->first()['c2']); // الترتيب تنازلي

        foreach (['xlsx', 'csv', 'pdf'] as $f) {
            $this->get(route('reports.custom.export', [$def, $f]))->assertOk();
        }

        // التفصيل بلا تجميع، وفلتر ثابت بالتصنيف
        $cat = Category::where('establishment_id', $this->owner->establishment_id)->first();
        $this->put(route('reports.custom.update', $def), $this->payload(['grouped' => '0', 'cols' => ['d.number', 'd.product', 'm.qty.sum'], 'sort_column' => '', 'filters' => ['category' => $cat->id]]))->assertRedirect();
        $def->refresh();
        $this->assertFalse($def->config['grouped']);
        $this->assertSame(['category' => $cat->id], $def->config['filters']);
        $this->get(route('reports.custom.show', $def))->assertOk()->assertSee('رقم الفاتورة')
            ->assertSee('action="'.route('reports.custom.destroy', $def).'"', false)->assertSee('حذف التقرير');
        // نافذة التعديل في /reports تحمل رابط الحذف وزره
        $this->get(route('reports.index'))->assertOk()->assertSee('form="crDelete"', false)
            ->assertSee(str_replace('/', '\\/', route('reports.custom.destroy', $def)), false);

        $this->delete(route('reports.custom.destroy', $def))->assertRedirect(route('reports.index'));
        $this->assertModelMissing($def);
    }

    public function test_every_source_runs_with_every_column(): void
    {
        $this->sell();
        $this->actingAs($this->owner);
        foreach (\App\Reports\Custom\Sources::all() as $key => $src) {
            $cols = [...array_map(fn ($d) => "d.$d", array_keys($src['dims'])), ...collect($src['measures'])->map(fn ($m, $k) => ($m[3] ?? false) ? "m.$k" : "m.$k.sum")->values()];
            foreach ([true, false] as $grouped) {
                $def = ReportDefinition::create(['establishment_id' => $this->owner->establishment_id, 'user_id' => $this->owner->id, 'name' => "src $key", 'source' => $key,
                    'config' => ['columns' => $cols, 'grouped' => $grouped, 'filters' => [], 'sort' => ['column' => end($cols), 'dir' => 'desc']]]);
                $this->get(route('reports.custom.show', $def))->assertOk();
                $this->get(route('reports.custom.export', [$def, 'csv']))->assertOk();
            }
        }
    }

    public function test_only_listed_columns_are_accepted(): void
    {
        $this->actingAs($this->owner)->from(route('reports.index'));
        $this->post(route('reports.custom.store'), $this->payload(['cols' => ['d.category', 'm.net.sum; DROP TABLE users']]))->assertSessionHasErrors('cols.1');
        $this->post(route('reports.custom.store'), $this->payload(['cols' => ['d.supplier']]))->assertSessionHasErrors('cols.0'); // بُعد من مصدر آخر
        $this->post(route('reports.custom.store'), $this->payload(['cols' => ['m.lines.sum']]))->assertSessionHasErrors('cols.0'); // العدّ بلا طريقة تجميع
        $this->post(route('reports.custom.store'), $this->payload(['sort_column' => 'm.cost.sum']))->assertSessionHasErrors('sort_column');
        $this->post(route('reports.custom.store'), $this->payload(['source' => 'raw']))->assertSessionHasErrors('source');
        $this->post(route('reports.custom.store'), $this->payload(['schedule' => 'daily', 'emails' => '']))->assertSessionHasErrors('emails');
        $other = User::where('email', 'restaurant@sabeel.test')->first();
        $this->post(route('reports.custom.store'), $this->payload(['filters' => ['party' => \App\Models\Party::where('establishment_id', $other->establishment_id)->value('id') ?? 999999]]))->assertSessionHasErrors('filters.party');
        $this->assertSame(0, ReportDefinition::count());
    }

    public function test_establishments_and_permissions_are_isolated(): void
    {
        $this->actingAs($this->owner)->post(route('reports.custom.store'), $this->payload())->assertRedirect();
        $this->post(route('reports.custom.store'), $this->payload(['name' => 'خاص بي', 'visibility' => 'me']))->assertRedirect();
        [$shared, $private] = [ReportDefinition::where('visibility', 'all')->first(), ReportDefinition::where('visibility', 'me')->first()];

        $other = User::where('email', 'restaurant@sabeel.test')->first();
        $this->actingAs($other)->get(route('reports.custom.show', $shared))->assertNotFound();
        $this->get(route('reports.custom.export', [$shared, 'csv']))->assertNotFound();
        $this->put(route('reports.custom.update', $shared), $this->payload())->assertForbidden();
        $this->delete(route('reports.custom.destroy', $shared))->assertForbidden();
        $this->get(route('reports.index'))->assertOk()->assertDontSee('مبيعاتي حسب التصنيف');

        // المدير يرى المشترك ولا يعدّله، ولا يرى الخاص
        $manager = User::where('email', 'manager@sabeel.test')->first();
        if ($manager->can('reports-sales') && ! $manager->can('settings')) {
            $this->actingAs($manager)->get(route('reports.custom.show', $shared))->assertOk()->assertDontSee('حذف التقرير');
            $this->put(route('reports.custom.update', $shared), $this->payload())->assertForbidden();
        }
        $this->actingAs($manager)->get(route('reports.custom.show', $private))->assertNotFound();
        $this->get(route('reports.index'))->assertDontSee('خاص بي');

        // من لا يملك صلاحية التقارير لا ينشئ
        $cashier = User::where('email', 'cashier@sabeel.test')->first();
        $this->assertFalse($cashier->can('reports'));
        $this->actingAs($cashier)->post(route('reports.custom.store'), $this->payload())->assertForbidden();
        $this->assertContains($this->get(route('reports.custom.show', $shared))->status(), [403, 404]);
    }

    public function test_scheduled_reports_are_mailed_once_per_due_day(): void
    {
        Mail::fake();
        $this->sell();
        $this->actingAs($this->owner)->post(route('reports.custom.store'), $this->payload(['schedule' => 'daily', 'emails' => 'a@example.com، b@example.com']))->assertRedirect();
        $this->post(route('reports.custom.store'), $this->payload(['name' => 'أسبوعي', 'schedule' => 'weekly', 'emails' => 'c@example.com']))->assertRedirect();
        $this->assertSame(['a@example.com', 'b@example.com'], ReportDefinition::where('schedule', 'daily')->first()->emails);

        $monday = CarbonImmutable::parse('next monday', config('app.display_timezone'))->startOfDay();
        $this->assertSame(1, app(ScheduledReports::class)->sendDue($monday));
        $this->assertSame(0, app(ScheduledReports::class)->sendDue($monday)); // مرة واحدة في اليوم
        Mail::assertSent(ReportMail::class, fn ($m) => $m->hasTo('a@example.com') && $m->hasTo('b@example.com') && count($m->attachments()) === 1);

        $sunday = $monday->addDays(6);
        $this->assertSame(2, app(ScheduledReports::class)->sendDue($sunday));
        $this->assertSame([$sunday->subDays(7)->toDateString(), $sunday->subDay()->toDateString()], array_map(fn ($d) => $d->toDateString(), ScheduledReports::range('weekly', $sunday)));
        $this->assertNull(ScheduledReports::range('monthly', $monday->day === 1 ? $monday->addDay() : $monday));

        $this->artisan('reports:send-scheduled')->assertSuccessful();
    }
}
