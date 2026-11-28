<?php

namespace Tests\Feature;

use App\Models\Party;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PartyQuickAddTest extends TestCase
{
    use RefreshDatabase;

    public function test_quick_add_from_picker_creates_customer_or_supplier_and_blocks_duplicate_phone(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'admin@sabeel.test')->first();

        $r = $this->actingAs($owner)->postJson(route('parties.quick'), ['type' => 'customer', 'kind' => 'individual', 'name' => 'سالم الجديد', 'phone' => '+966501112233'])
            ->assertCreated()->assertJsonPath('party.name', 'سالم الجديد')->assertJsonPath('party.phone', '0501112233')->assertJsonPath('party.label', 'سالم الجديد · 0501112233');
        $p = Party::findOrFail($r->json('party.id'));
        $this->assertTrue((bool) $p->is_customer);
        $this->assertFalse((bool) $p->is_supplier);
        $this->assertStringStartsWith('C-', $p->code);
        $this->assertSame($owner->establishment_id, $p->establishment_id);

        // نفس الجوال: يرفض ويرجّع الموجود ليختاره
        $this->postJson(route('parties.quick'), ['type' => 'customer', 'kind' => 'individual', 'name' => 'تكرار', 'phone' => '0501112233'])
            ->assertStatus(422)->assertJsonPath('existing.id', $p->id)->assertJsonValidationErrors('phone');

        // الشركة تحتاج رقم ضريبي، والمورد يأخذ S-
        $this->postJson(route('parties.quick'), ['type' => 'supplier', 'kind' => 'company', 'name' => 'مورد سريع'])->assertJsonValidationErrors('vat_number');
        $s = $this->postJson(route('parties.quick'), ['type' => 'supplier', 'kind' => 'company', 'name' => 'مورد سريع', 'vat_number' => '311111111111113'])->assertCreated();
        $this->assertTrue((bool) Party::find($s->json('party.id'))->is_supplier);
        $this->assertStringStartsWith('S-', Party::find($s->json('party.id'))->code);

        $this->get(route('pos', ['register' => \App\Models\CashRegister::whereHas('openSession')->value('id')]))->assertOk()->assertSee('data-picker="customer"', false);
        $this->get(route('quotations.create'))->assertOk()->assertSee('data-picker="customer"', false)->assertSee('name="csrf-token"', false);
    }
}
