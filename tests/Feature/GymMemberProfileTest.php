<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CustomerGroup;
use App\Models\Establishment;
use App\Models\GymMembership;
use App\Models\GymPlan;
use App\Models\GymWaiver;
use App\Models\Party;
use App\Models\User;
use App\Platform\DemoAccounts;
use App\Services\GymMemberships;
use App\Services\PriceLists;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** ملف عضو النادي (TAS-3620): نموذج العضو، وصورة الوجه عند الاستقبال، وخصم جهة العمل، وإقرار التنازل */
class GymMemberProfileTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Establishment $est;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $r = app(DemoAccounts::class)->create('gym', 'Secret123', ['as' => 'member-profile']);
        $this->owner = User::where('email', $r['email'])->sole();
        $this->est = $this->owner->establishment;
    }

    private function membership(Party $party): GymMembership
    {
        $plan = GymPlan::where('establishment_id', $this->est->id)->where('category', 'رجال')->where('name', 'شهري')->sole();

        return app(GymMemberships::class)->subscribe($plan, $party, ['source' => 'manual', 'note' => 'اختبار'], $this->owner);
    }

    public function test_a_club_adds_a_member_without_company_or_address_and_with_id_nationality_photo_branch_and_status(): void
    {
        Storage::fake('local');
        $this->assertTrue(GymMemberships::club($this->est));
        $page = $this->actingAs($this->owner)->get(route('customers'))->assertOk();
        $page->assertSee('name="nationality"', false)->assertSee('name="photo"', false)->assertSee('name="is_lead"', false)
            ->assertDontSee('value="company"', false)->assertDontSee('primary[label]', false)->assertSee(__('جهة العمل'));
        $this->get(route('gym.index'))->assertOk()->assertSee(__('عضو جديد'))->assertSee('name="member" value="1"', false);

        $branch = Branch::where('establishment_id', $this->est->id)->firstOrFail();
        $this->post(route('parties.store'), ['role' => 'customer', 'is_customer' => 1, 'member' => 1, 'kind' => 'company', 'name' => 'سعد القحطاني الاختباري',
            'phone' => '0551234567', 'national_id' => '1234567890', 'nationality' => 'SA', 'gender' => 'male', 'birth_date' => '1995-03-01',
            'branch_id' => $branch->id, 'is_lead' => 1, 'vat_number' => '300000000000003', 'photo' => UploadedFile::fake()->image('face.jpg', 800, 800),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $p = Party::where('establishment_id', $this->est->id)->where('phone', '0551234567')->sole();
        $this->assertSame(['individual', '1234567890', 'SA', $branch->id, true, null], [$p->kind, $p->national_id, $p->identity['nationality'], $p->branch_id, $p->is_lead, $p->vat_number]);
        $this->assertStringStartsWith('members/'.$this->est->id.'/', $p->photo);
        Storage::disk('local')->assertExists($p->photo);
        $this->assertSame(['nationality' => 'SA', 'branch_id' => $branch->id, 'is_lead' => 1], array_intersect_key($p->formValues('customer'), array_flip(['nationality', 'branch_id', 'is_lead'])));

        // الصورة لموظف المنشأة وحده، وتظهر في نتيجة الاستقبال وملف العضوية
        $this->get($p->photoUrl())->assertOk()->assertHeader('Content-Type', 'image/webp');
        $m = $this->membership($p);
        $this->postJson(route('gym.scan'), ['code' => 'القحطاني الاختباري'])->assertOk()->assertJsonPath('matches.0.photo', $p->photoUrl())->assertJsonPath('matches.0.waiver', null);
        $this->get(route('gym.show', $m))->assertOk()->assertSee($p->photoUrl(), false)->assertSee(__('عميل محتمل'))->assertSee(__('سعودي'));
        $other = User::where('email', 'admin@sabeel.test')->sole();
        $this->actingAs($other)->get($p->photoUrl())->assertNotFound();

        // حذف الصورة من التعديل، والجنسية غير المعروفة مرفوضة
        $this->actingAs($this->owner)->put(route('parties.update', $p), ['role' => 'customer', 'is_customer' => 1, 'member' => 1, 'name' => $p->name, 'nationality' => 'ZZ'])
            ->assertSessionHasErrors('nationality');
        $old = $p->photo;
        $this->put(route('parties.update', $p), ['role' => 'customer', 'is_customer' => 1, 'member' => 1, 'name' => $p->name, 'phone' => $p->phone, 'remove_photo' => 1, 'is_lead' => 0])
            ->assertSessionHasNoErrors();
        $this->assertSame([null, false], [$p->refresh()->photo, $p->is_lead]);
        Storage::disk('local')->assertMissing($old);
    }

    public function test_a_shop_keeps_the_customer_form_with_company_and_address(): void
    {
        $shop = User::where('email', 'admin@sabeel.test')->sole();
        $this->assertFalse(GymMemberships::club($shop->establishment));
        $this->actingAs($shop)->get(route('customers'))->assertOk()->assertSee('value="company"', false)->assertSee('primary[label]', false)->assertDontSee('name="nationality"', false);
    }

    public function test_employer_discount_is_a_customer_group_with_a_discount_price_list_and_removing_it_unlinks_members(): void
    {
        $this->actingAs($this->owner)->post(route('gym.corporate'), ['name' => 'أرامكو', 'pct' => 15])->assertRedirect()->assertSessionHasNoErrors();
        $g = CustomerGroup::where('establishment_id', $this->est->id)->where('name', 'أرامكو')->sole();
        $this->assertEquals(-15, $g->priceList->adjust_pct);
        $this->post(route('gym.corporate'), ['name' => 'أرامكو', 'pct' => 20])->assertSessionHasNoErrors();
        $this->assertEquals(-20, $g->refresh()->priceList->adjust_pct);
        $this->assertSame(1, CustomerGroup::where('establishment_id', $this->est->id)->where('name', 'أرامكو')->count());
        $this->get(route('gym.plans'))->assertOk()->assertSee('أرامكو')->assertSee(__('خصم :pct%', ['pct' => 20]));

        $p = Party::create(['establishment_id' => $this->est->id, 'name' => 'موظف أرامكو', 'is_customer' => true, 'customer_group_id' => $g->id]);
        $branch = Branch::where('establishment_id', $this->est->id)->firstOrFail();
        $this->assertSame($g->price_list_id, PriceLists::resolve($this->est->id, $p, $branch->id)?->id);

        $this->delete(route('gym.corporate.remove', $g))->assertRedirect();
        $this->assertNull($p->refresh()->customer_group_id);
        $this->assertNull(CustomerGroup::find($g->id));
    }

    public function test_waiver_is_accepted_at_reception_or_on_the_portal_with_its_text_time_and_channel_and_a_new_text_asks_again(): void
    {
        $p = Party::create(['establishment_id' => $this->est->id, 'name' => 'زياد المحمدي الاختباري', 'phone' => '0557776655', 'is_customer' => true]);
        $m = $this->membership($p);
        $this->actingAs($this->owner)->put(route('gym.waiver'), ['body' => 'أقرّ بأنني لائق صحيًا.', 'body_en' => 'I confirm I am fit to exercise.'])->assertSessionHasNoErrors();
        $this->postJson(route('gym.scan'), ['code' => 'المحمدي الاختباري'])->assertOk()->assertJsonPath('matches.0.waiver', false);
        $this->get(route('gym.reception'))->assertOk()->assertSee('أقرّ بأنني لائق صحيًا.')->assertSee('id="dlg-waiver"', false);
        $this->get(route('gym.show', $m))->assertSee(__('سجّل موافقته'));

        $this->postJson(route('gym.waiver.accept', $m))->assertOk()->assertJsonPath('ok', true);
        $w = GymWaiver::where('party_id', $p->id)->sole();
        $this->assertSame(['reception', $this->owner->id], [$w->channel, $w->user_id]);
        $this->assertStringContainsString('أقرّ بأنني لائق صحيًا.', $w->body);
        $this->postJson(route('gym.waiver.accept', $m))->assertOk();
        $this->assertSame(1, GymWaiver::where('party_id', $p->id)->count()); // لا تكرار للنسخة نفسها
        $this->postJson(route('gym.scan'), ['code' => 'المحمدي الاختباري'])->assertJsonPath('matches.0.waiver', true);

        // نص جديد يطلب موافقة جديدة
        $this->put(route('gym.waiver'), ['body' => 'نص محدّث للإقرار.'])->assertSessionHasNoErrors();
        $this->assertNull(GymMemberships::waiverSigned($p->refresh()));

        // من البوابة: يظهر النص ويُشترط قبل الدفع، ويُسجَّل بقناة البوابة
        $slug = GymMemberships::portal($this->est)->slug;
        $plan = GymPlan::where('establishment_id', $this->est->id)->where('category', 'رجال')->where('name', 'شهري')->sole();
        auth()->logout();
        $this->postJson(route('store.login.code', [$slug], false), ['phone' => '0557776655'])->assertOk();
        $this->postJson(route('store.login.verify', [$slug], false), ['phone' => '0557776655', 'code' => '111111'])->assertOk();
        $this->get(route('store.membership.join', [$slug, $plan->public_id], false))->assertOk()->assertSee('نص محدّث للإقرار.')->assertSee('name="waiver"', false);
        $this->post(route('store.membership.subscribe', [$slug, $plan->public_id], false), ['payment' => 'card', 'consent' => 1])->assertSessionHasErrors('waiver');
        $this->post(route('store.membership.subscribe', [$slug, $plan->public_id], false), ['payment' => 'card', 'consent' => 1, 'waiver' => 1])->assertSessionHasNoErrors();
        $this->assertSame('portal', GymMemberships::waiverSigned($p->refresh())?->channel);
        $this->get(route('store.membership.join', [$slug, $plan->public_id], false))->assertDontSee('name="waiver"', false);

        // إيقاف الإقرار: لا يُطلب
        $this->actingAs($this->owner)->put(route('gym.waiver'), ['body' => ''])->assertSessionHasNoErrors();
        $this->assertNull(GymMemberships::waiverVersion($this->est->refresh()));
    }

    public function test_students_and_people_with_disabilities_are_category_audiences_with_their_own_badge(): void
    {
        $this->actingAs($this->owner)->post(route('gym.plans.store'), ['name' => 'شهري', 'name_en' => 'Monthly', 'category' => 'ذوو الإعاقة', 'category_en' => 'People with disabilities',
            'gender' => 'any', 'period' => 1, 'period_unit' => 'month', 'price' => 100, 'is_active' => 1, 'online' => 1])->assertSessionHasNoErrors();
        $this->post(route('gym.portal.category'), ['category' => 'ذوو الإعاقة', 'audience' => 'disabled', 'tagline' => 'مرافق مهيأة ومدرب مختص'])->assertSessionHasNoErrors();
        $this->assertSame('disabled', GymMemberships::look($this->est->refresh())['categories']['ذوو الإعاقة']['audience']);
        $this->get(route('store.membership', [GymMemberships::portal($this->est)->slug], false))->assertOk()->assertSee('ذوو الإعاقة')->assertSee(__('لذوي الإعاقة'));
    }
}
