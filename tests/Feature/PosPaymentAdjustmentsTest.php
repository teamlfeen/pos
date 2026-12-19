<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

/** TAS-3001: الملخص الجانبي مختصر، وخصم الفاتورة وكود الخصم والسائح وقائمة الأسعار والعميل والملاحظة في نافذة الدفع */
class PosPaymentAdjustmentsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->actingAs($this->owner);
    }

    /** جزء الصفحة بين علامتين (الملخص الجانبي أو نافذة الدفع) */
    private function part(string $html, string $from, string $to): string
    {
        $a = strpos($html, $from);
        $this->assertNotFalse($a, $from);
        $b = strpos($html, $to, $a);
        $this->assertNotFalse($b, $to);

        return substr($html, $a, $b - $a);
    }

    public function test_retail_adjustments_sit_under_the_total_and_the_customer_in_the_payment_dialog(): void
    {
        $html = $this->get(route('pos', ['register' => $this->register->id]))->assertOk()->getContent();
        $side = $this->part($html, 'id="posSide"', 'data-pos-bar');
        $pay = $this->part($html, 'id="payDlg"', '</dialog>');

        foreach (['id="qNoteBtn"', 'id="qParty"'] as $id) {
            $this->assertStringContainsString($id, $pay, $id);
            $this->assertStringNotContainsString($id, $side, $id);
        }
        // طلب حسن #91: الخصم وقائمة الأسعار خارج نافذة الدفع في التجزئة، تحت الإجمالي كما كانت
        foreach (['id="discBtn"', 'id="qAdj"'] as $id) {
            $this->assertStringContainsString($id, $side, $id);
            $this->assertStringNotContainsString($id, $pay, $id);
        }
        $this->assertLessThan(strpos($side, 'id="qAdj"'), strpos($side, 'id="tTotal"'));
        // طلب حسن #66: ملاحظة الفاتورة تحت الإجمالي في الملخص، ولا زرّا خصم وملاحظة تحت العميل، والخصم وكوده زر واحد في نافذة الدفع
        $this->assertStringContainsString('id="noteAdd"', $side);
        $this->assertStringNotContainsString('id="sideDisc"', $html);
        $this->assertStringNotContainsString('id="sideNote"', $html);
        $this->assertStringNotContainsString('id="codeBtn"', $html);
        $this->assertStringNotContainsString('id="plToggle"', $html);

        // الملخص: الإجمالي وأزرار الدفع والتعليق، وسطر العميل الصغير، والحقل الأصلي مخفي
        foreach (['id="tTotal"', 'id="payBtn"', 'POS.park()', 'id="sideParty"', 'id="party"'] as $id) {
            $this->assertStringContainsString($id, $side, $id);
        }
        // Alt+D يعمل داخل نافذة الدفع، وF3 يفتح البحث عن العميل
        $this->assertStringContainsString("open.id === 'payDlg' && alt && e.code === 'KeyD'", $html);
        $this->assertStringContainsString('F3: pickParty', $html);
    }

    public function test_availability_badge_sits_on_the_image_corner(): void
    {
        $this->get(route('pos', ['register' => $this->register->id]))->assertOk()
            ->assertSee("badge.replace('ptile-st', 'ptile-st ptile-st-on')", false)
            ->assertSee('class="ptile-foot"', false);
    }
}
