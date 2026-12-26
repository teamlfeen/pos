<?php

namespace Tests\Feature;

use App\Http\Controllers\CustomerJoinController;
use App\Models\CashRegister;
use App\Models\Party;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerJoinTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_joins_from_the_display_qr_and_pos_picks_them(): void
    {
        $this->seed(DatabaseSeeder::class);
        $cashier = User::where('email', 'cashier@lfeen.test')->first();
        $register = CashRegister::whereHas('openSession')->whereIn('branch_id', $cashier->branchIds())->first();
        $est = $register->branch->establishment_id;
        $url = CustomerJoinController::url($register);

        // شاشة العميل تعرض الرمز
        $this->actingAs($cashier)->get(route('pos.display', ['register' => $register->id]))->assertOk()->assertSee('data:image/', false)->assertSee(__('سجّل بجوالك'));
        auth()->logout();

        // الرابط بلا توقيع أو بتوقيع لصندوق آخر مرفوض
        $this->get(route('join', ['register' => $register->id]))->assertForbidden();
        $this->get(str_replace('/join/'.$register->public_id, '/join/'.CashRegister::newPublicId(), $url))->assertForbidden();

        // العميل الجديد
        $this->get($url)->assertOk()->assertSee(__('سجّل بياناتك'));
        $this->post($url, ['name' => 'نورة', 'phone' => '0']) ->assertSessionHasErrors('phone');
        $this->post($url, ['name' => 'نورة', 'phone' => '+966 55 000 1122'])->assertSessionHasErrors('consent');
        $this->post($url, ['name' => 'نورة', 'phone' => '+966 55 000 1122', 'birth_date' => '1995-03-10', 'consent' => 1])->assertOk()->assertSee(__('أهلًا :name!', ['name' => 'نورة']));
        $p = Party::where('establishment_id', $est)->where('phone', '0550001122')->firstOrFail();
        $this->assertSame(['نورة', true, '1995-03-10'], [$p->name, (bool) $p->is_customer, $p->birth_date?->format('Y-m-d')]);
        $this->assertStringStartsWith('C-', $p->code);

        // العميل الموجود بجواله: لا يتكرر ولا يتغير اسمه
        $this->post($url, ['name' => 'اسم آخر', 'phone' => '0550001122', 'consent' => 1])->assertOk()->assertSee(__('أهلًا بعودتك يا :name!', ['name' => 'نورة']));
        $this->assertSame(1, Party::where('establishment_id', $est)->where('phone', '0550001122')->count());
        // فخ البوتات
        $this->post($url, ['name' => 'بوت', 'phone' => '0559999999', 'website' => 'x'])->assertSessionHasErrors('website');

        // نقطة البيع تلتقط التسجيلين مرة واحدة
        $r = $this->actingAs($cashier)->getJson(route('pos.signups', ['register' => $register->id]))->assertOk();
        $this->assertSame([[$p->id, true], [$p->id, false]], array_map(fn ($s) => [$s['id'], $s['is_new']], $r->json('signups')));
        $this->getJson(route('pos.signups', ['register' => $register->id]))->assertOk()->assertJsonCount(0, 'signups');
    }

    public function test_join_page_shows_the_store_logo_and_saves_gender_and_birth_date_from_three_lists(): void
    {
        $this->seed(DatabaseSeeder::class);
        $register = CashRegister::with('branch.establishment')->where('is_active', true)->first();
        $est = $register->branch->establishment;
        $url = CustomerJoinController::url($register);

        // بلا شعار: الحرف الأول من العلامة؛ ومع الشعار: صورته
        $settings = $est->settings ?? [];
        unset($settings['invoice']['logo']);
        $est->forceFill(['settings' => $settings])->save();
        $this->get($url)->assertOk()->assertDontSee('/logo?v=', false)->assertSee('name="gender"', false)->assertSee('name="birth_year"', false);
        $settings['invoice']['logo'] = 'logos/test.png';
        $est->forceFill(['settings' => $settings])->save();
        $this->get($url)->assertOk()->assertSee(e($est->fresh()->logoUrl()), false)
            // الوضع الداكن يتبع الجهاز ما لم يختر الزائر وضعًا، وأيقونة الجوال لا تغطي النص (الحقل ltr فالحشوة فعلية لا منطقية)
            ->assertSee("matchMedia('(prefers-color-scheme: dark)')", false)
            ->assertSee('pl-3 pr-10 text-right" dir="ltr"', false);

        // تاريخ ناقص أو غير موجود مرفوض، وجنس غير معروف مرفوض
        $this->post($url, ['name' => 'سارة', 'phone' => '0551112233', 'birth_day' => 10, 'birth_year' => 1990, 'consent' => 1])->assertSessionHasErrors('birth_date');
        $this->post($url, ['name' => 'سارة', 'phone' => '0551112233', 'birth_day' => 31, 'birth_month' => 2, 'birth_year' => 1990, 'consent' => 1])->assertSessionHasErrors('birth_date');
        $this->post($url, ['name' => 'سارة', 'phone' => '0551112233', 'gender' => 'x', 'consent' => 1])->assertSessionHasErrors('gender');

        $this->post($url, ['name' => 'سارة', 'phone' => '0551112233', 'gender' => 'female', 'birth_day' => 5, 'birth_month' => 7, 'birth_year' => 1992, 'consent' => 1])->assertOk();
        $p = Party::where('establishment_id', $est->id)->where('phone', '0551112233')->firstOrFail();
        $this->assertSame(['female', '1992-07-05'], [$p->gender, $p->birth_date?->format('Y-m-d')]);

        // العميل الموجود: يُكمَل الجنس الفارغ ولا يُستبدل الموجود
        $p->update(['gender' => null]);
        $this->post($url, ['name' => 'سارة', 'phone' => '0551112233', 'gender' => 'male', 'consent' => 1])->assertOk();
        $this->assertSame('male', $p->fresh()->gender);
        $this->post($url, ['name' => 'سارة', 'phone' => '0551112233', 'gender' => 'female', 'consent' => 1])->assertOk();
        $this->assertSame('male', $p->fresh()->gender);
    }
}
