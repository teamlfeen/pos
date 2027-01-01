<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\GiftCard;
use App\Models\User;
use App\Support\GiftCardArt;
use App\Wallet\Strip;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** تصميم بطاقة الهدية حسب النشاط (TAS-3283) */
class GiftCardDesignTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $this->register = CashRegister::with('openSession')->whereHas('openSession')->first();
    }

    private function sell(array $extra = [])
    {
        return $this->actingAs($this->owner)->post(route('gift-cards.store'), [
            'amount' => 100, 'cash_register_id' => $this->register->id, 'method' => 'cash', 'recipient_name' => 'سارة', ...$extra,
        ]);
    }

    private function kind(string $kind): void
    {
        $this->owner->establishment->forceFill(['business_kind' => $kind])->save();
        $this->owner->unsetRelation('establishment');
    }

    public function test_design_follows_the_business_activity(): void
    {
        $this->assertSame('coffee', GiftCardArt::forKind('cafe'));
        $this->assertSame('coffee', GiftCardArt::forKind('roastery'));
        $this->assertSame('carwash', GiftCardArt::forKind('car_wash'));
        $this->assertSame('garage', GiftCardArt::forKind('tires'), 'باقي قطاع السيارات');
        $this->assertSame('fashion', GiftCardArt::forKind('abayas'), 'بالقطاع');
        $this->assertSame('grocery', GiftCardArt::forKind('minimarket'));
        $this->assertSame('restaurant', GiftCardArt::forKind('shawarma'));
        $this->assertSame('classic', GiftCardArt::forKind('pharmacy'));
        $this->assertSame('classic', GiftCardArt::forKind(null));
        $this->assertSame('classic', GiftCardArt::forKind('unknown_kind'));
    }

    public function test_sold_card_keeps_the_suggested_or_chosen_design(): void
    {
        $this->kind('car_wash');
        $this->sell()->assertSessionHasNoErrors();
        $this->assertSame('carwash', GiftCard::latest('id')->first()->design);

        $this->sell(['design' => 'coffee'])->assertSessionHasNoErrors();
        $card = GiftCard::latest('id')->first();
        $this->assertSame('coffee', $card->design);

        // تغيير نشاط المنشأة لا يغيّر بطاقة صدرت
        $this->kind('flowers');
        $this->assertSame('coffee', GiftCardArt::of($card->fresh()));

        $this->sell(['design' => 'rocket'])->assertSessionHasErrors('design');
    }

    public function test_settings_default_design_and_auto(): void
    {
        $this->kind('cafe');
        $this->actingAs($this->owner)->put(route('gift-cards.settings'), ['validity_months' => 12, 'design' => 'gifts'])->assertSessionHasNoErrors();
        $this->assertSame('gifts', GiftCardArt::suggest($this->owner->establishment->fresh()));
        $this->sell()->assertSessionHasNoErrors();
        $this->assertSame('gifts', GiftCard::latest('id')->first()->design);

        $this->actingAs($this->owner)->put(route('gift-cards.settings'), ['validity_months' => 12, 'design' => 'auto'])->assertSessionHasNoErrors();
        $est = $this->owner->establishment->fresh();
        $this->assertNull($est->settings['gift_cards']['design']);
        $this->assertSame('coffee', GiftCardArt::suggest($est));
        $this->actingAs($this->owner)->put(route('gift-cards.settings'), ['validity_months' => 12, 'design' => 'nope'])->assertSessionHasErrors('design');
    }

    /** BUG-4694: البطاقة القديمة بلا تصميم كانت تفتح صفحة 500 لأن GiftCard بلا علاقة establishment */
    public function test_old_card_without_design_opens_with_the_suggested_design(): void
    {
        $this->kind('cafe');
        $this->sell();
        $card = GiftCard::latest('id')->first();
        $card->forceFill(['design' => null])->save();

        $this->assertSame('coffee', GiftCardArt::of($card->fresh()));
        $this->actingAs($this->owner)->get(route('gift-cards.show', $card))->assertOk()->assertSee('dlg-design', false);
        $this->actingAs($this->owner)->get(route('gift-cards.print', $card))->assertOk();
    }

    public function test_change_design_of_an_issued_card(): void
    {
        $this->sell(['design' => 'classic']);
        $card = GiftCard::latest('id')->first();
        $this->actingAs($this->owner)->get(route('gift-cards.show', $card))->assertOk()->assertSee('dlg-design', false);
        $this->actingAs($this->owner)->post(route('gift-cards.design', $card), ['design' => 'carwash'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('carwash', $card->fresh()->design);
        $this->actingAs($this->owner)->post(route('gift-cards.design', $card), ['design' => 'x'])->assertSessionHasErrors('design');

        // منشأة أخرى لا ترى البطاقة
        $other = User::factory()->create(['establishment_id' => \App\Models\Establishment::create(['name' => 'منشأة أخرى'])->id, 'role' => 'owner']);
        $this->actingAs($other)->post(route('gift-cards.design', $card), ['design' => 'coffee'])->assertNotFound();
        $this->assertSame('carwash', $card->fresh()->design);
    }

    public function test_print_public_page_and_pdf_carry_the_artwork(): void
    {
        $this->kind('cafe');
        $this->sell();
        $card = GiftCard::latest('id')->first();
        $mark = 'M38 40h58'; // كوب القهوة السفري في الرسم الرئيسي
        $this->actingAs($this->owner)->get(route('gift-cards.print', $card))->assertOk()->assertSee($mark, false);
        $this->actingAs($this->owner)->get(route('gift-cards.print', [$card, 'format' => '80']))->assertOk()->assertSee($mark, false);
        $this->get(route('gift-cards.public', $card->public_token))->assertOk()->assertSee($mark, false);
        $pdf = $this->actingAs($this->owner)->get(route('gift-cards.print', [$card, 'pdf' => 1]));
        $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_every_design_has_its_png_files_and_wallet_strip_uses_them(): void
    {
        foreach (GiftCardArt::keys() as $k) {
            foreach (['face-left', 'face-right', 'strip', 'hero'] as $v) {
                $this->assertNotNull(GiftCardArt::png($k, $v), "$k-$v.png");
            }
        }
        $c = ['kind' => 'gift', 'balance' => 150.0, 'voided' => false];
        $plain = Strip::png($c);
        $art = Strip::png($c + ['art' => 'carwash']);
        $this->assertNotNull($art);
        $this->assertNotSame(md5($plain), md5($art));
    }
}
