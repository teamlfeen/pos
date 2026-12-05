<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\PriceList;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

/**
 * TAS-3039 (طلبات حسن #119–#121): قائمة الأسعار في قائمة «الصندوق» بنقطة البيع وسطر «+ خصم» بلا إطار،
 * وطريقة الدفع في نقطة التأجير حقل اختيار كنقطة البيع، وشاشات «العقود» تُفتح في نافذة داخل نقطة التأجير.
 */
class PosRegisterMenuAndRentalFramesTest extends TestCase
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
        $this->register = CashRegister::whereHas('openSession')->whereIn('branch_id', $this->owner->branchIds())->firstOrFail();
        $this->actingAs($this->owner);
    }

    private function part(string $html, string $from, string $to): string
    {
        $a = strpos($html, $from);
        $this->assertNotFalse($a, $from);
        $b = strpos($html, $to, $a);
        $this->assertNotFalse($b, $to);

        return substr($html, $a, $b - $a);
    }

    public function test_price_list_moves_to_the_register_menu_and_the_discount_row_has_no_card_frame(): void
    {
        PriceList::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'أسعار الجملة', 'code' => 'WHL', 'is_active' => true]);
        $html = $this->get(route('pos', ['register' => $this->register->id]))->assertOk()->getContent();

        $shift = $this->part($html, 'data-pos-menu="shift"', '</details>');
        $this->assertStringContainsString('id="plSel"', $shift);
        $this->assertStringContainsString('أسعار الجملة', $shift);
        // الجوال: نسخة مربوطة في قائمة «الإجراءات»، ولا محدد في الملخص الجانبي
        $this->assertStringContainsString('id="plSelM"', $this->part($html, 'data-pos-actions', '</details>'));
        $adj = $this->part($html, 'id="qAdj"', '</section>');
        $this->assertStringNotContainsString('plSel', $adj);
        $this->assertStringContainsString('id="discBtn"', $adj);
        $this->assertDoesNotMatchRegularExpression('/id="qAdj" class="[^"]*\bborder\b/', $html);
        $this->assertSame(1, substr_count($html, 'id="plSel"'));
    }

    public function test_rental_payment_method_is_a_picker_like_the_pos(): void
    {
        $html = $this->get(route('rentals.pos', ['register' => $this->register->id]))->assertOk()->getContent();
        $pay = $this->part($html, 'id="payDlg"', '</dialog>');

        $this->assertStringContainsString('id="qPick"', $pay);
        $this->assertStringContainsString('aria-haspopup="listbox"', $pay);
        $this->assertMatchesRegularExpression('/id="qKinds"[^>]*role="listbox"/', $pay);
        $this->assertMatchesRegularExpression('/role="option" id="qKind-cash"[^>]*data-kind="cash" data-m="cash"/', $pay);
        $this->assertStringContainsString(__('الدرج'), $pay);
        $this->assertStringNotContainsString('pay-kind', $pay);
        $this->assertStringContainsString('id="qAddPay"', $pay);
    }

    public function test_contracts_menu_opens_its_screens_in_a_frame_dialog(): void
    {
        $html = $this->get(route('rentals.pos', ['register' => $this->register->id]))->assertOk()->getContent();

        $this->assertStringContainsString('id="frameDlg"', $html);
        $this->assertStringContainsString('<iframe id="frameBox"', $html);
        foreach (['rentals.index', 'rentals.calendar', 'rentals.items'] as $r) {
            $this->assertMatchesRegularExpression('#href="'.preg_quote(route($r), '#').'"[^>]*return RP\.frame\(event\)#', $html, $r);
        }
        // الصفحة داخل الإطار تعرف نفسها وتخفي القائمة والرأس
        $page = $this->get(route('rentals.calendar'))->assertOk()->getContent();
        $this->assertStringContainsString("h.classList.add('in-frame')", $page);
    }
}
