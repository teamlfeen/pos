<?php

namespace Tests\Feature;

use App\Models\Party;
use App\Models\User;
use App\Models\WalletPass;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** بطاقة ولاء لكل عميل: تُصدر للعملاء الحاليين عند تفعيل البرنامج، وللجدد عند إضافتهم من أي مكان، وتظهر في ملف العميل */
class LoyaltyMemberCardTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        WalletPass::query()->delete();
    }

    private function customers()
    {
        return Party::where('establishment_id', $this->owner->establishment_id)->where('is_customer', true);
    }

    private function loyalty(bool $on): void
    {
        $this->actingAs($this->owner)->put(route('loyalty.update'), [
            'enabled' => $on ? 1 : 0, 'earn_rate' => 1, 'point_value' => 0.1, 'min_redeem' => 0, 'max_redeem_pct' => 50, 'expiry_months' => 12,
        ])->assertSessionHasNoErrors();
    }

    public function test_enabling_loyalty_issues_a_card_to_every_existing_customer_once(): void
    {
        $this->loyalty(false);
        $this->assertSame(0, WalletPass::count(), 'البرنامج موقوف: لا بطاقات');

        $this->loyalty(true);
        $n = $this->customers()->count();
        $this->assertGreaterThan(0, $n);
        $this->assertSame($n, WalletPass::where('kind', 'member')->whereIn('party_id', $this->customers()->pluck('id'))->count());
        $this->assertSame(WalletPass::count(), WalletPass::distinct()->count('serial'));

        // الحفظ مرة أخرى لا يكرر البطاقات، والمورد فقط لا يأخذ بطاقة
        $this->loyalty(true);
        $this->assertSame($n, WalletPass::count());
        $this->assertSame(0, WalletPass::whereIn('party_id', Party::where('is_customer', false)->pluck('id'))->count());
    }

    public function test_new_customer_gets_a_card_while_loyalty_is_on_and_profile_shows_it(): void
    {
        $this->loyalty(true);
        $this->actingAs($this->owner)->from(route('customers'))->post(route('parties.store'), [
            'role' => 'customer', 'is_customer' => 1, 'kind' => 'individual', 'name' => 'عميل البطاقة', 'phone' => '0551112233',
        ])->assertSessionHasNoErrors();
        $party = Party::where('name', 'عميل البطاقة')->firstOrFail();
        $pass = WalletPass::where('party_id', $party->id)->first();
        $this->assertNotNull($pass);
        $this->assertSame('member', $pass->kind);

        // من النموذج مباشرة (نقطة البيع، والاستيراد، و/join تمر بالنموذج نفسه)
        $direct = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'name' => 'من الاستيراد', 'is_customer' => true]);
        $this->assertTrue(WalletPass::where('party_id', $direct->id)->exists());

        $this->get(route('parties.show', $party))->assertOk()
            ->assertSee('data-member-card', false)->assertSee('بطاقة الولاء')->assertSee($party->code)
            ->assertSee(route('parties.wallet-card', [$party, 'via' => 'whatsapp']), false);
    }

    public function test_no_card_when_loyalty_is_off(): void
    {
        $this->loyalty(false);
        $p = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'name' => 'بلا ولاء', 'is_customer' => true]);
        $this->assertFalse(WalletPass::where('party_id', $p->id)->exists());
        $this->actingAs($this->owner)->get(route('parties.show', $p))->assertOk()->assertDontSee('data-member-card', false);
    }
}
