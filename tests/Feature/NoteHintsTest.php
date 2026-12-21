<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\CashRegister;
use App\Models\Plan;
use App\Models\User;
use App\Support\NoteHints;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** تلميح ملاحظة الصنف واقتراحاتها حسب نوع النشاط (TAS-3690): محل الحلويات لا يُقترح عليه «بدون بصل» */
class NoteHintsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_item_note_hint_follows_the_branch_activity_kind_in_the_menu_and_the_pos(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'مطعم التلميح', 'owner_name' => 'سالم', 'email' => 'hint@food.test', 'phone' => '0501112290',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect(route('onboarding', 'identity'));
        $owner = User::where('email', 'hint@food.test')->first();
        $register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $owner->establishment_id))->first();
        $branch = $register->branch;
        $activity = $branch->activity ?? Activity::where('establishment_id', $owner->establishment_id)->where('is_primary', true)->first();
        auth()->logout();
        $this->withHeader('Accept-Language', 'ar-SA,ar;q=0.9');

        // المطعم: «بدون بصل» يناسبه
        $activity->update(['kind' => 'restaurant']);
        $this->get(route('branch.menu', $branch->menu_token))->assertOk()->assertSee('placeholder="مثال: بدون بصل، أو الصوص على الجانب"', false);

        // الحلويات: تغليف وإهداء، ولا بصل في المنيو ولا في نقطة البيع
        $activity->update(['kind' => 'sweets']);
        $this->get(route('branch.menu', $branch->menu_token))->assertOk()->assertSee('placeholder="مثال: تغليف هدية، أو عبارة على البطاقة"', false)->assertDontSee('بدون بصل');
        $this->actingAs($owner)->get(route('pos', ['register' => $register->id]))->assertOk()
            ->assertSee('ملاحظة للتجهيز: تغليف هدية، علبة منفصلة…')->assertSee('data-chip="تغليف هدية"', false)->assertDontSee('data-chip="بدون بصل"', false);

        // المقهى بالإنجليزية، والنوع غير المعروف تلميح عام لا يذكر مكوّنًا
        app()->setLocale('en');
        $this->assertSame('e.g. less sugar, or oat milk', NoteHints::for('cafe')['menu']);
        app()->setLocale('ar');
        $this->assertSame('مثال: طلب خاص بهذا الصنف أو بتغليفه', NoteHints::for('supermarket')['menu']);
        $this->assertSame('مثال: طلب خاص بهذا الصنف أو بتغليفه', NoteHints::for(null)['menu']);
    }

    public function test_the_staff_app_gets_the_kitchen_note_hint_of_the_register_branch_in_the_request_language(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'مقهى التلميح', 'owner_name' => 'رشا', 'email' => 'hint@cafe.test', 'phone' => '0501112291',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect(route('onboarding', 'identity'));
        $owner = User::where('email', 'hint@cafe.test')->first();
        $register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $owner->establishment_id))->first();
        $activity = $register->branch->activity ?? Activity::where('establishment_id', $owner->establishment_id)->where('is_primary', true)->first();
        $activity->update(['kind' => 'cafe']);
        auth()->logout();
        Sanctum::actingAs($owner);

        $row = collect($this->withHeader('X-Locale', 'ar')->getJson('/api/v1/registers')->assertOk()->json('data'))->firstWhere('id', $register->id);
        $this->assertTrue($row['restaurant']);
        $this->assertSame('ملاحظة للباريستا: سكر خفيف، ثلج قليل…', $row['note_hint']['kitchen']);
        $this->assertSame(['سكر خفيف', 'بدون سكر', 'ثلج قليل', 'ساخن جدًا', 'تغليف منفصل'], $row['note_hint']['chips']);
        $this->assertStringNotContainsString('بصل', json_encode($row['note_hint'], JSON_UNESCAPED_UNICODE));

        $en = collect($this->withHeader('X-Locale', 'en')->getJson('/api/v1/registers')->assertOk()->json('data'))->firstWhere('id', $register->id);
        $this->assertSame(__('ملاحظة للباريستا: سكر خفيف، ثلج قليل…', [], 'en'), $en['note_hint']['kitchen']);
        $this->assertNotSame($row['note_hint']['kitchen'], $en['note_hint']['kitchen']);

        // صندوق التجزئة بلا وضع المطعم: لا تلميح
        $retail = User::where('email', 'cashier@lfeen.test')->firstOrFail();
        Sanctum::actingAs($retail);
        $rows = collect($this->getJson('/api/v1/registers')->assertOk()->json('data'))->where('restaurant', false);
        $this->assertTrue($rows->isNotEmpty());
        $this->assertNull($rows->first()['note_hint']);
    }
}
