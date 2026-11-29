<?php

namespace Tests\Feature\Samples;

use App\Models\Establishment;
use App\Models\User;
use App\Support\PrintTemplates;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** عيّنات المبيعات (عرض السعر، وورقة الفسح، وحساب الطاولة، وقائمة الأسعار) تُعرض بكل مقاس دون أن يُحفظ شيء */
class SalesSamplesTest extends TestCase
{
    use RefreshDatabase;

    private const DOCS = [
        'quotation' => 'QT-2026-000045',
        'release_slip' => 'RS-2026-000017',
        'restaurant_bill' => 'طاولة 5',
        'price_list' => 'أسعار الجملة',
    ];

    private const TABLES = ['quotations', 'quotation_items', 'release_slips', 'restaurant_orders', 'price_lists', 'price_list_items',
        'invoices', 'invoice_items', 'parties', 'products', 'locations', 'dining_tables', 'document_sequences'];

    private User $owner;

    private Establishment $est;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->est = $this->owner->establishment;
    }

    private function counts(): array
    {
        return collect(self::TABLES)->filter(fn ($t) => DB::getSchemaBuilder()->hasTable($t))->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()])->all();
    }

    public function test_every_sales_sample_renders_every_format_without_saving_anything(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('logos/t.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='));
        $s = $this->est->settings ?? [];
        $s['invoice'] = ['logo' => 'logos/t.png'] + ($s['invoice'] ?? []);
        $this->est->update(['settings' => $s]);

        $before = $this->counts();
        foreach (self::DOCS as $doc => $marker) {
            $formats = array_keys(PrintTemplates::formatsOf($doc));
            $this->assertNotEmpty($formats, $doc);
            foreach ($formats as $f) {
                $this->actingAs($this->owner)->get(route('print-templates.sample', [$doc, (string) $f]))->assertOk()
                    ->assertSee($marker)->assertSee('class="pb-logo"', false);
            }
        }
        $this->assertSame($before, $this->counts());
    }

    public function test_samples_show_the_sample_customer_and_products(): void
    {
        $this->actingAs($this->owner);
        $this->get(route('print-templates.sample', ['quotation', 'a4']))->assertOk()->assertSee('شركة الأفق التجارية')->assertSee('دلّة ستانلس 1 لتر');
        $this->get(route('print-templates.sample', ['release_slip', '58']))->assertOk()->assertSee('المستودع الرئيسي')->assertSee('تمر سكري فاخر 1 كغ');
        $this->get(route('print-templates.sample', ['restaurant_bill', '80']))->assertOk()->assertSee('قهوة عربية فاخرة 500 غ')->assertSee('ليست فاتورة');
        $this->get(route('print-templates.sample', ['price_list', 'a4']))->assertOk()->assertSee('CF-500')->assertSee('التمور');
    }
}
