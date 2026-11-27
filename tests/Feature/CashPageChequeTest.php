<?php

namespace Tests\Feature;

use App\Models\CashMovement;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CashPageChequeTest extends TestCase
{
    use RefreshDatabase;

    // حركة بشيك (تحويل الشيكات بين الحسابات) كانت تكسر صفحة الصندوق: Undefined array key "cheque"
    public function test_cash_page_lists_cheque_movements(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'admin@sabeel.test')->first();
        $m = CashMovement::where('establishment_id', $owner->establishment_id)->latest('id')->firstOrFail();
        $m->forceFill(['method' => 'cheque'])->save();

        $this->actingAs($owner)->get(route('cash.index'))->assertOk()->assertSee('شيك');
    }
}
