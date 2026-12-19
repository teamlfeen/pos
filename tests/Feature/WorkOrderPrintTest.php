<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\User;
use App\Models\WorkOrder;
use App\Support\WorkOrderPrint;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** أوراق أمر الشغل بهوية المنشأة وتخصيص التاجر (TAS-3145) */
class WorkOrderPrintTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private int $branch;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->branch = $this->owner->branchIds()->first();
        Storage::disk('local')->put('logos/t.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='));
        $est = $this->owner->establishment;
        $s = $est->settings ?? [];
        $s['invoice'] = ['logo' => 'logos/t.png'] + ($s['invoice'] ?? []);
        $est->update(['settings' => $s]);
    }

    private function order(string $kind, array $extra = []): WorkOrder
    {
        $this->actingAs($this->owner)->post(route('work-orders.store'), [
            'branch_id' => $this->branch, 'customer_name' => 'سالم', 'customer_phone' => '0551112233', 'item' => 'قطعة '.$kind, 'kind' => $kind,
            'problem' => 'طلب العميل', 'tasks' => [['type' => 'repair', 'text' => 'بند الإصلاح']],
        ] + $extra)->assertSessionHasNoErrors();

        return WorkOrder::latest('id')->firstOrFail();
    }

    public function test_sheets_carry_logo_brand_color_and_all_sections_by_default(): void
    {
        foreach (['vehicle', 'device', 'general'] as $kind) {
            $wo = $this->order($kind);
            foreach (['print', 'approval', 'label'] as $sheet) {
                $this->get(route('work-orders.'.$sheet, $wo))->assertOk()->assertSee('src="data:image/png;base64', false)->assertSee($wo->number)->assertSee($sheet === 'label' ? 'solid #09090b' : '--wo: #09090b', false);
            }
            $this->get(route('work-orders.print', $wo))->assertSee('بند الإصلاح')->assertSee('توقيع العميل')->assertSee('امسح لمتابعة حالة الأمر');
        }
        $this->get(route('work-orders.approval', $wo))->assertSee('شروط المركز')->assertSee('size: A4', false);
    }

    public function test_sheets_fit_the_phone_screen(): void
    {
        $wo = $this->order('device');
        foreach (['print', 'approval', 'report', 'label'] as $sheet) {
            $this->get(route('work-orders.'.$sheet, $wo))->assertOk()->assertSee('name="viewport" content="width=device-width, initial-scale=1"', false);
        }
        $this->get(route('work-orders.approval', $wo))->assertSee('.wo-paper > .wo-bg:first-child { margin: -12px', false)->assertSee('footer svg { max-width: 100%; }', false);
    }

    public function test_owner_customizes_sections_texts_paper_color_and_language(): void
    {
        $wo = $this->order('vehicle');
        $this->get(route('work-orders.print-settings'))->assertOk()->assertSee('أوراق أمر الشغل')->assertSee($wo->number);

        $this->put(route('work-orders.print-settings.save'), [
            'sections' => ['intake' => 1, 'items' => 1], 'header' => 'شارع الملك فهد', 'header_en' => 'King Fahd Rd', 'footer' => 'شكرًا لثقتكم', 'footer_en' => 'Thank you',
            'terms' => "1. الشرط الأول\n- الشرط الثاني", 'terms_en' => 'First term', 'paper' => '80', 'lang' => 'ar', 'color' => '#1D4ED8',
        ])->assertSessionHasNoErrors();
        $s = WorkOrderPrint::settings($this->owner->establishment->fresh(), false);
        $this->assertSame(['80', '#1d4ed8', false, true], [$s['paper'], $s['color'], $s['sections']['signatures'], $s['sections']['items']]);
        $this->assertSame(['الشرط الأول', 'الشرط الثاني'], WorkOrder::terms($this->owner->establishment->fresh()));

        $this->get(route('work-orders.print', $wo))->assertOk()->assertSee('size: 80mm auto', false)->assertSee('--wo: #1d4ed8', false)
            ->assertSee('شارع الملك فهد')->assertSee('شكرًا لثقتكم')->assertSee('بند الإصلاح')
            ->assertDontSee('توقيع العميل')->assertDontSee('امسح لمتابعة حالة الأمر')->assertDontSee('الشرط الأول');
        // ورقة الموافقة لا تُطبع على الحراري
        $this->get(route('work-orders.approval', $wo))->assertSee('size: A4', false);

        // الإنجليزية: النصوص والشروط الإنجليزية واتجاه الورقة
        $this->put(route('work-orders.print-settings.save'), ['sections' => ['terms' => 1], 'paper' => 'a5', 'lang' => 'en', 'header_en' => 'King Fahd Rd', 'terms' => 'الشرط', 'terms_en' => 'First term'])->assertSessionHasNoErrors();
        $this->get(route('work-orders.approval', $wo))->assertOk()->assertSee('dir="ltr"', false)->assertSee('size: A5', false)->assertSee('King Fahd Rd')->assertSee('First term')->assertDontSee('الشرط');

        // تحقق المدخلات
        $this->put(route('work-orders.print-settings.save'), ['paper' => 'a3', 'lang' => 'fr', 'color' => 'red'])->assertSessionHasErrors(['paper', 'lang', 'color']);
    }

    public function test_live_preview_overrides_only_for_settings_users_and_does_not_save(): void
    {
        $wo = $this->order('device');
        $q = ['preview' => ['sections' => ['items' => 1, '_' => 0], 'paper' => 'a5', 'lang' => 'ar', 'header' => 'نص المعاينة', 'color' => '#be123c']];
        $this->get(route('work-orders.print', $wo).'?'.http_build_query($q))->assertOk()->assertSee('نص المعاينة')->assertSee('--wo: #be123c', false)
            ->assertDontSee('توقيع العميل')->assertDontSee('window.print()', false);
        $this->assertArrayNotHasKey('print', $this->owner->establishment->fresh()->settings['work_orders'] ?? []);

        $cashier = User::where('email', 'cashier@sabeel.test')->first();
        $this->assertFalse($cashier->can('settings'));
        $wo->update(['branch_id' => $cashier->branchIds()->first()]);
        $this->actingAs($cashier)->get(route('work-orders.print', $wo).'?'.http_build_query($q))->assertOk()->assertDontSee('نص المعاينة')->assertSee('توقيع العميل');
        $this->get(route('work-orders.print-settings'))->assertForbidden();
        $this->put(route('work-orders.print-settings.save'), ['paper' => 'a4', 'lang' => 'ar'])->assertForbidden();
    }

    public function test_branch_identity_logo_name_and_color_lead_the_sheet(): void
    {
        $est = $this->owner->establishment;
        $est->forceFill(['branch_brands' => ['on' => true]])->save();
        Storage::disk('local')->put('logos/b.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
        Branch::whereKey($this->branch)->update(['brand' => ['on' => true, 'name' => 'علامة الفرع', 'logo' => 'logos/b.png', 'color' => '#15803d']]);
        $wo = $this->order('device');
        $this->get(route('work-orders.print', $wo))->assertOk()->assertSee('علامة الفرع')->assertSee('--wo: #15803d', false)
            ->assertSee(base64_encode(Storage::disk('local')->get('logos/b.png')), false);
    }

    public function test_delivery_report_and_public_tracking_page(): void
    {
        $wo = $this->order('vehicle', ['promised_on' => now()->addDays(2)->toDateString()]);
        $this->put(route('work-orders.update', $wo), ['report' => 'تغيير الفحمات والزيت'])->assertSessionHasNoErrors();
        $this->get(route('work-orders.report', $wo))->assertOk()->assertSee('تقرير التسليم')->assertSee('تغيير الفحمات والزيت');

        $url = WorkOrderPrint::trackUrl($wo);
        auth()->logout();
        $this->get($url)->assertOk()->assertSee($wo->number)->assertSee('جديد')->assertSee('موعد التسليم المتوقع')->assertDontSee('0551112233');
        $this->get(route('work-orders.track', $wo->public_id))->assertForbidden();
        $this->get(route('work-orders.report', $wo))->assertRedirect();
    }

    public function test_tailoring_receipt_keeps_its_wording(): void
    {
        $est = $this->owner->establishment;
        $est->update(['addons' => null, 'business_kind' => \App\Support\Tailoring::KINDS[0]]);
        $wo = $this->order('tailoring', ['intake' => ['pieces' => 2]]);
        $this->get(route('work-orders.print', $wo))->assertOk()->assertSee('إيصال أمر تفصيل')->assertSee('احتفظ بهذا الإيصال للاستلام والبروفة');
    }
}
