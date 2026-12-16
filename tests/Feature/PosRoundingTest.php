<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** BUG-4253: المبالغ المقرّبة لأسفل (القسيمة، وبطاقة الهدية، والكاش باك، ونقاط الولاء ونقاط لفين) لا تفقد هللة بسبب خطأ الكسور */
class PosRoundingTest extends TestCase
{
    use RefreshDatabase;

    public function test_pos_floors_amounts_without_losing_a_halala(): void
    {
        $this->seed(DatabaseSeeder::class);
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $html = $this->actingAs(User::where('email', 'admin@sabeel.test')->firstOrFail())
            ->get(route('pos', ['register' => $register->id]))->assertOk()->getContent();

        $this->assertStringContainsString('const floor2 = n => Math.floor(n * 100 + 1e-6) / 100;', $html);
        // لا تقريب لأسفل مباشر على ×100: ‏71.1 × 100 = 7109.99… فيصير 71.09
        $this->assertDoesNotMatchRegularExpression('/Math\.floor\(Math\.min\([^;]*\* 100\) \/ 100/', $html);
        foreach (['floor2(Math.min(exCredit.balance', 'floor2(Math.min(data.balance', 'floor2(Math.min(cashbackOf()', 'floor2(Math.min(lfeenOf()', 'floor2(Math.min(pointsOf()'] as $use) {
            $this->assertStringContainsString($use, $html);
        }
    }
}
