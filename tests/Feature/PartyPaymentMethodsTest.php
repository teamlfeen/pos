<?php

namespace Tests\Feature;

use App\Models\Party;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PartyPaymentMethodsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->actingAs($this->owner);
    }

    private function supplier(): Party
    {
        return Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'company', 'name' => 'مورد طرق الدفع', 'is_supplier' => true, 'is_customer' => false]);
    }

    public function test_supplier_dialog_has_no_iban_and_page_offers_payment_methods(): void
    {
        $this->get(route('suppliers'))->assertOk()->assertDontSee('name="iban"', false);
        $p = $this->supplier();
        $this->get(route('parties.show', $p))->assertOk()->assertSee('طرق الدفع')->assertSee('لا توجد طرق دفع بعد.');
    }

    public function test_bank_requires_iban_and_several_methods_with_one_default(): void
    {
        $p = $this->supplier();
        $this->post(route('parties.payment-methods.store', $p), ['type' => 'bank'])->assertSessionHasErrors('iban');
        $this->post(route('parties.payment-methods.store', $p), ['type' => 'bank', 'iban' => 'SA12'])->assertSessionHasErrors('iban');
        $this->post(route('parties.payment-methods.store', $p), ['type' => 'wallet'])->assertSessionHasErrors('account_number');

        // الأولى تصير الافتراضية، والمسافات تُزال، واسم البنك يُعرف من الآيبان
        $this->post(route('parties.payment-methods.store', $p), ['type' => 'bank', 'iban' => 'sa03 8000 0000 6080 1016 7519', 'account_number' => '123'])->assertSessionHasNoErrors()->assertRedirectContains('payment-methods');
        $bank = $p->paymentMethods()->sole();
        $this->assertSame(['SA0380000000608010167519', 'مصرف الراجحي', true], [$bank->iban, $bank->provider, $bank->is_default]);
        $this->assertSame('SA0380000000608010167519', $p->fresh()->iban);
        $this->post(route('parties.payment-methods.store', $p), ['type' => 'bank', 'iban' => 'SA0380000000608010167519'])->assertSessionHasErrors('iban'); // لا يتكرر
        $this->put(route('parties.payment-methods.update', [$p, $bank]), ['type' => 'bank', 'iban' => 'SA0380000000608010167519', 'account_number' => '456'])->assertSessionHasNoErrors();

        // الثانية افتراضية ⇒ الأولى تفقدها
        $this->post(route('parties.payment-methods.store', $p), ['type' => 'wallet', 'provider' => 'STC Pay', 'account_number' => '0551234567', 'iban' => 'SA0380000000608010167519', 'is_default' => 1])->assertSessionHasNoErrors();
        $wallet = $p->paymentMethods()->where('type', 'wallet')->sole();
        $this->assertNull($wallet->iban); // ما لا يخص المحفظة لا يُحفظ
        $this->assertTrue($wallet->is_default);
        $this->assertFalse($bank->fresh()->is_default);
        $this->assertSame(2, $p->paymentMethods()->count());

        // تغيير النوع إلى نقدًا يمسح الحقول البنكية
        $this->put(route('parties.payment-methods.update', [$p, $bank]), ['type' => 'cash', 'iban' => 'SA0380000000608010167519'])->assertSessionHasNoErrors();
        $this->assertNull($bank->fresh()->iban);
        $this->assertNull($p->fresh()->iban);

        // حذف الافتراضية ينقلها للباقية
        $this->delete(route('parties.payment-methods.destroy', [$p, $wallet]))->assertSessionHasNoErrors();
        $this->assertTrue($bank->fresh()->is_default);
        $this->get(route('parties.show', $p))->assertOk()->assertSee('نقدًا');
    }

    public function test_iban_from_import_becomes_a_bank_method_and_other_store_is_blocked(): void
    {
        $p = $this->supplier();
        $p->update(['iban' => 'SA4420000001234567891234']);
        $m = $p->paymentMethods()->sole();
        $this->assertSame(['bank', 'بنك الرياض', true], [$m->type, $m->provider, $m->is_default]);
        $p->update(['notes' => 'x']); // حفظ آخر لا يكرر
        $this->assertSame(1, $p->paymentMethods()->count());

        $other = User::where('email', 'qa@sabeel.test')->first();
        if ($other && $other->establishment_id !== $p->establishment_id) {
            $this->actingAs($other)->post(route('parties.payment-methods.store', $p), ['type' => 'cash'])->assertNotFound();
            $this->actingAs($other)->delete(route('parties.payment-methods.destroy', [$p, $m]))->assertNotFound();
        }
    }
}
