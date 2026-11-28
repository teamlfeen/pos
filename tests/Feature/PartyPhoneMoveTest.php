<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Party;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PartyPhoneMoveTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Party $first;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->first = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'name' => 'العميل الأول', 'phone' => '0551496768', 'is_customer' => true, 'notes' => 'عميل قديم']);
    }

    public function test_quick_add_with_taken_phone_offers_the_owner_and_moves_on_request(): void
    {
        $body = ['type' => 'customer', 'kind' => 'individual', 'name' => 'العميل الجديد', 'phone' => '+966 55 149 6768'];
        $this->actingAs($this->owner)->postJson(route('parties.quick'), $body)->assertStatus(422)
            ->assertJsonPath('existing.id', $this->first->id)->assertJsonValidationErrors('phone');

        $new = $this->postJson(route('parties.quick'), $body + ['move_phone' => true])->assertCreated()->json('party');

        $this->assertSame('0551496768', Party::find($new['id'])->phone);
        $first = $this->first->fresh();
        $this->assertNull($first->phone);
        $this->assertStringStartsWith('عميل قديم', $first->notes);
        foreach (['0551496768', 'العميل الجديد', $new['code'], $this->owner->name] as $part) {
            $this->assertStringContainsString($part, $first->notes);
        }
    }

    public function test_quick_edit_updates_details_and_can_take_another_partys_phone(): void
    {
        $second = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'name' => 'عميل ثانٍ', 'is_customer' => true]);

        $this->actingAs($this->owner)->getJson(route('parties.quick.show', $second))->assertOk()->assertJsonPath('party.name', 'عميل ثانٍ');
        $body = ['kind' => 'individual', 'name' => 'عميل ثانٍ معدل', 'phone' => '٠٥٥١٤٩٦٧٦٨', 'email' => 'a@b.co'];
        $this->putJson(route('parties.quick.update', $second), $body)->assertStatus(422)->assertJsonPath('existing.id', $this->first->id);
        $this->assertSame('عميل ثانٍ', $second->fresh()->name); // لا يُحفظ شيء قبل قرار النقل

        $this->putJson(route('parties.quick.update', $second), $body + ['move_phone' => true])->assertOk()->assertJsonPath('party.phone', '0551496768');
        $this->assertSame(['عميل ثانٍ معدل', '0551496768', 'a@b.co'], [$second->fresh()->name, $second->fresh()->phone, $second->fresh()->email]);
        $this->assertNull($this->first->fresh()->phone);
        $this->assertStringContainsString('عميل ثانٍ معدل', $this->first->fresh()->notes);
    }

    public function test_full_form_rejects_taken_phone_until_move_is_checked(): void
    {
        $base = ['role' => 'customer', 'is_customer' => 1, 'kind' => 'individual', 'name' => 'من النافذة', 'phone' => '551496768'];
        $this->actingAs($this->owner)->from(route('customers'))->post(route('parties.store'), $base)
            ->assertSessionHasErrors('phone')->assertSessionHas('phone_owner');
        $this->assertNotNull($this->first->fresh()->phone);

        $this->post(route('parties.store'), $base + ['move_phone' => 1])->assertSessionHasNoErrors();
        $this->assertSame('0551496768', Party::where('name', 'من النافذة')->value('phone'));
        $this->assertNull($this->first->fresh()->phone);

        // التعديل إلى رقمه نفسه ليس تكرارًا
        $moved = Party::where('name', 'من النافذة')->first();
        $this->put(route('parties.update', $moved), $base + ['name' => 'من النافذة 2'])->assertSessionHasNoErrors();
    }

    public function test_pos_customer_options_carry_the_phone(): void
    {
        $register = CashRegister::whereHas('openSession')->first();
        $this->actingAs($this->owner)->get(route('pos', ['register' => $register->id]))->assertOk()
            ->assertSee('data-phone="0551496768"', false);
    }
}
