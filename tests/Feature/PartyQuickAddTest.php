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

        // الرقم الضريبي اختياري للشركة لكنه 15 رقمًا إن كُتب، والمورد يأخذ S-
        $this->postJson(route('parties.quick'), ['type' => 'supplier', 'kind' => 'company', 'name' => 'مورد سريع', 'vat_number' => '123'])->assertJsonValidationErrors('vat_number');
        $s = $this->postJson(route('parties.quick'), ['type' => 'supplier', 'kind' => 'company', 'name' => 'مورد سريع', 'vat_number' => '311111111111113'])->assertCreated();
        $this->assertTrue((bool) Party::find($s->json('party.id'))->is_supplier);
        $this->assertStringStartsWith('S-', Party::find($s->json('party.id'))->code);

        $this->get(route('pos', ['register' => \App\Models\CashRegister::whereHas('openSession')->value('id')]))->assertOk()->assertSee('data-picker="customer"', false);
        $this->get(route('quotations.create'))->assertOk()->assertSee('data-picker="customer"', false)->assertSee('name="csrf-token"', false);
    }
    public function test_quick_add_saves_advanced_data_and_drops_vat_for_individuals(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'admin@sabeel.test')->first();

        // الفرد: الرقم الضريبي يُتجاهل، والبيانات المتقدمة (البريد والهوية والعنوان والملاحظات) تُحفظ، والعنوان يصير الافتراضي
        $r = $this->actingAs($owner)->postJson(route('parties.quick'), [
            'type' => 'customer', 'kind' => 'individual', 'name' => 'عميل متقدم', 'vat_number' => '311111111111113',
            'email' => 'adv@mail.com', 'national_id' => '1012345678', 'notes' => 'يفضّل التوصيل مساءً',
            'primary' => ['city' => 'الرياض', 'district' => 'العليا', 'street' => null, 'details' => null],
        ])->assertCreated();
        $p = Party::findOrFail($r->json('party.id'));
        $this->assertNull($p->vat_number);
        $this->assertSame('adv@mail.com', $p->email);
        $this->assertSame('1012345678', $p->national_id);
        $a = $p->addresses()->where('is_default', true)->first();
        $this->assertSame('address', $a->kind);
        $this->assertSame('الرياض', $a->city);
        $this->assertSame('العليا', $a->district);

        // بلا بيانات متقدمة: لا عنوان فارغ
        $r = $this->postJson(route('parties.quick'), ['type' => 'customer', 'kind' => 'individual', 'name' => 'عميل بسيط', 'primary' => ['city' => null]])->assertCreated();
        $this->assertSame(0, Party::find($r->json('party.id'))->addresses()->count());

        // الشركة: السجل التجاري يُحفظ مع الرقم الضريبي
        $r = $this->postJson(route('parties.quick'), ['type' => 'customer', 'kind' => 'company', 'name' => 'شركة سريعة', 'vat_number' => '322222222222223', 'cr_number' => '1010101010'])->assertCreated();
        $this->assertSame('1010101010', Party::find($r->json('party.id'))->cr_number);

        // الرمز التالي مستخدم مسبقًا (حذف أو إدخال يدوي): يتخطاه بدل خطأ التكرار
        $est = $owner->establishment_id;
        $next = Party::nextCode($est, 'C-');
        Party::create(['establishment_id' => $est, 'kind' => 'individual', 'name' => 'رمز يدوي', 'code' => $next, 'is_customer' => true]);
        Party::where('establishment_id', $est)->where('code', 'like', 'C-%')->where('code', '!=', $next)->orderBy('id')->first()->delete();
        $r = $this->postJson(route('parties.quick'), ['type' => 'customer', 'kind' => 'individual', 'name' => 'بعد الحذف'])->assertCreated();
        $this->assertNotSame($next, Party::find($r->json('party.id'))->code);
    }
}
