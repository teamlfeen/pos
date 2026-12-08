<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Plan;
use App\Models\TableRequest;
use App\Models\User;
use App\Services\TableRequests;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * BUG-3557 (طلب حسن 09/12): إشعار طلب المنيو يفتح نقطة البيع على صندوق فرعه ونافذة الطاولات، وبطاقة الطلب
 * بأسطر منفصلة والموعد محسوب وقت العرض (لا «اليوم» المحفوظ وقت الطلب)، والفائت معلَّم.
 */
class MenuRequestNoticeTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::create(2026, 12, 9, 12, 0, 0, config('app.display_timezone')));
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'مقهى الإشعار', 'owner_name' => 'سالم', 'email' => 'notice@food.test', 'phone' => '0501112299',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ]);
        $this->owner = User::where('email', 'notice@food.test')->firstOrFail();
        $this->register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->firstOrFail();
    }

    private function request(string $at, string $name): TableRequest
    {
        return TableRequest::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'kind' => 'order', 'service' => 'pickup',
            'items' => [['name' => 'كوكيز', 'quantity' => 2, 'price' => 6.5]], 'total' => 13,
            'contact' => ['name' => $name, 'phone' => '0594468637', 'at' => $at, 'time' => 'اليوم '.substr($at, 11), 'point' => 'سوبر ماركت دبي']]);
    }

    public function test_notification_opens_the_pos_on_the_branch_register_with_the_tables_dialog(): void
    {
        $req = $this->request('2026-12-09 14:30', 'حسن');
        app(TableRequests::class)->announce($req, 'طلب استلام من المنيو: حسن', '2 × كوكيز');
        $n = $this->owner->fresh()->notifications()->latest()->firstOrFail();
        $this->actingAs($this->owner)->get(route('my-notifications.open', $n->id))
            ->assertRedirect(route('pos', ['register' => $this->register->id, 'tables' => 1]));
        $this->assertNotNull($n->fresh()->read_at);
    }

    public function test_card_payload_splits_contact_and_computes_the_schedule_now(): void
    {
        $past = TableRequests::payload($this->request('2026-12-07 14:30', 'حسن'));
        $this->assertSame(['حسن', '0594468637'], [$past['name'], $past['phone']]);
        $this->assertTrue($past['when']['late']);
        $this->assertStringNotContainsString('اليوم', $past['when']['label']);
        $this->assertStringContainsString('07/12 14:30', $past['when']['label']);
        $this->assertSame('نقطة الاستلام: سوبر ماركت دبي', $past['details']);
        // طلب الاستلام من نقطة يُسمّى «استلام من نقطة» لا «استلام من المحل»
        $this->assertSame(['استلام من نقطة', 'استلام من نقطة'], [$past['table'], $past['service_label']]);

        $next = TableRequests::payload($this->request('2026-12-10 13:00', 'سارة'));
        $this->assertSame(['غدًا 13:00', false], [$next['when']['label'], $next['when']['late']]);
    }
}
