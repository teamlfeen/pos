<?php

namespace Tests\Feature\Samples;

use App\Models\Establishment;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** عيّنات المشتريات والمخزون لمعاينة القوالب: تُعرض قبل أي مستند حقيقي ولا تكتب شيئًا في القاعدة */
class PurchaseSamplesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Establishment $est;

    private const TABLES = ['purchase_orders', 'purchase_order_items', 'purchases', 'purchase_items', 'cash_movements', 'transfer_requests',
        'transfer_request_items', 'stock_transfers', 'stock_counts', 'stock_count_items', 'products', 'parties', 'categories', 'locations', 'stock_levels'];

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

    public function test_every_purchase_and_stock_sample_renders_with_the_logo_and_saves_nothing(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('logos/t.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='));
        $s = $this->est->settings ?? [];
        $s['invoice'] = ['logo' => 'logos/t.png'] + ($s['invoice'] ?? []);
        $this->est->update(['settings' => $s]);

        $before = $this->counts();
        $expect = [
            'purchase_order' => ['PO-2026-000045', 'مؤسسة الريادة للتوريدات'],
            'purchase_voucher' => ['PUR-2026-000078', 'دلّة ستانلس 1 لتر'],
            'transfer_request' => ['TR-2026-000031', 'تمر سكري فاخر 1 كغ'],
            'stock_transfer' => ['TRF-2026-000052', 'قهوة عربية فاخرة 500 غ'],
            'stock_count' => ['SC-2026-000012', 'دلّة ستانلس 1 لتر'],
        ];
        foreach ($expect as $doc => [$number, $text]) {
            $this->actingAs($this->owner)->get(route('print-templates.sample', [$doc, 'a4']))->assertOk()
                ->assertSee($number)->assertSee($text)->assertSee('class="pb-logo"', false);
        }
        $this->assertSame($before, $this->counts());
    }
}
