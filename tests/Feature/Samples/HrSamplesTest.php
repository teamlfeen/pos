<?php

namespace Tests\Feature\Samples;

use App\Models\Establishment;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** عيّنات الموارد البشرية والورشة: تُعرض للمعاينة بلا أي حفظ في القاعدة */
class HrSamplesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Establishment $est;

    private const TABLES = ['employees', 'employee_advances', 'employee_advance_recoveries', 'eos_settlements', 'payroll_runs', 'payroll_items',
        'work_orders', 'parties', 'departments', 'financial_accounts'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->est = $this->owner->establishment;
    }

    private function counts(): array
    {
        return collect(self::TABLES)->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()])->all();
    }

    public function test_hr_and_work_order_samples_render_with_logo_without_saving_anything(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('logos/t.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='));
        $s = $this->est->settings ?? [];
        $s['invoice'] = ['logo' => 'logos/t.png', 'footer' => 'رسالة التذييل للتجربة'] + ($s['invoice'] ?? []);
        $this->est->update(['settings' => $s]);

        $before = $this->counts();
        $expect = [
            'advance' => ['ADV-2026-00012', 'أحمد عبدالله السالم', 'مشرف مبيعات', '3,000.00'],
            'eos' => ['EOS-2026-00003', 'أحمد عبدالله السالم', '6,500.00'],
            'payslip' => ['أحمد عبدالله السالم', 'سارة محمد القحطاني', '6,500.00'],
            'work_order' => ['WO-2026-00042', 'شركة الأفق التجارية', 'استبدال الشاشة بقطعة أصلية'],
        ];
        foreach ($expect as $doc => $strings) {
            // أوراق أمر الشغل برأسها الخاص (WorkOrderPrint): الشعار في الرأس
            $res = $this->actingAs($this->owner)->get(route('print-templates.sample', [$doc, 'a4']))->assertOk()->assertSee($doc === 'work_order' ? 'src="data:image/png;base64' : 'class="pb-logo"', false);
            foreach ($strings as $str) {
                $res->assertSee($str);
            }
            if ($doc === 'work_order') {
                $res->assertDontSee('window.print()', false);
            }
        }
        $this->assertSame($before, $this->counts());
    }
}
