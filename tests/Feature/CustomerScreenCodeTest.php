<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\DisplayPairing;
use App\Models\User;
use App\Services\CustomerScreens;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** ربط شاشة العميل بكود قصير من الرابط الموحد /cs (TAS-3406) */
class CustomerScreenCodeTest extends TestCase
{
    use RefreshDatabase;

    private function cashier(): array
    {
        $this->seed(DatabaseSeeder::class);
        $cashier = User::where('email', 'cashier@sabeel.test')->first();
        $register = CashRegister::whereHas('openSession')->whereIn('branch_id', $cashier->branchIds())->first();

        return [$cashier, $register];
    }

    /** الشاشة تفتح الرابط الموحد فيظهر كودها */
    private function screenCode(): DisplayPairing
    {
        $r = $this->get(route('screens.code'))->assertOk()->assertSee(__('اكتب هذا الكود في نقطة البيع'));
        $p = DisplayPairing::where('origin', 'screen')->latest('id')->firstOrFail();
        $r->assertSee(substr($p->short_code, 0, 3))->assertCookie('cs_wait');
        $this->assertNull($p->cash_register_id);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $p->short_code);

        return $p;
    }

    public function test_the_screen_shows_a_code_the_cashier_types_in_the_pos(): void
    {
        [$cashier, $register] = $this->cashier();
        $p = $this->screenCode();

        // إعادة تحميل الصفحة على الجهاز نفسه تُبقي الكود نفسه
        $this->withCookie('cs_wait', $p->secret)->get(route('screens.code'))->assertOk()->assertSee(substr($p->short_code, 3));
        $this->assertSame(1, DisplayPairing::where('origin', 'screen')->count());
        $this->getJson(route('screens.pair.status', $p->token))->assertJson(['status' => 'pending']);

        // الكاشير يكتب الكود (بمسافة أو بأرقام عربية) فتُربط الشاشة بصندوقه
        $arabic = strtr(substr($p->short_code, 0, 3).' '.substr($p->short_code, 3), ['0' => '٠', '1' => '١', '2' => '٢', '3' => '٣', '4' => '٤', '5' => '٥', '6' => '٦', '7' => '٧', '8' => '٨', '9' => '٩']);
        $this->actingAs($cashier)->postJson(route('pos.screens.claim'), ['register' => $register->id, 'code' => $arabic])
            ->assertOk()->assertJsonCount(1, 'screens')->assertJsonPath('message', __('رُبطت الشاشة بهذا الصندوق.'));
        $p->refresh();
        $this->assertSame(['paired', $register->id, $cashier->id], [$p->status, $p->cash_register_id, $p->created_by]);
        auth()->logout();

        // الشاشة تنتقل إليها، ويبقى الربط محفوظًا على الجهاز: الرابط الموحد يعيده إلى شاشته
        $this->getJson(route('screens.pair.status', $p->token))->assertJson(['status' => 'paired']);
        $this->withCookie('cs_wait', $p->secret)->get(route('screens.code'))->assertRedirect(route('screens.show', $p->secret));
        $this->get(route('screens.show', $p->secret))->assertOk()->assertCookie('cs_screen', $p->secret);
        $this->withCookie('cs_screen', $p->secret)->get(route('screens.code'))->assertRedirect(route('screens.show', $p->secret));

        // الكود استُخدم فلا يربط صندوقًا آخر
        $this->actingAs($cashier)->postJson(route('pos.screens.claim'), ['register' => $register->id, 'code' => $p->short_code])->assertStatus(422);

        // فك الربط من نقطة البيع: الرابط الموحد يعرض كودًا جديدًا
        $this->deleteJson(route('pos.screens.destroy', $p))->assertOk();
        auth()->logout();
        $this->withCookie('cs_screen', $p->secret)->get(route('screens.code'))->assertOk()->assertSee(__('اكتب هذا الكود في نقطة البيع'));
        $this->assertSame(2, DisplayPairing::where('origin', 'screen')->count());
    }

    public function test_busy_cart_pushes_do_not_block_pairing_and_the_limit_message_is_arabic(): void
    {
        // BUG-3999: كل حدود throttle غير المسماة كانت تتشارك عدّاد المستخدم، فإرسال السلة للشاشة (240 في الدقيقة)
        // يملأ عدّاد «ربط الكود» (20) فيُرفض بـ «Too Many Attempts.» الإنجليزية
        [$cashier, $register] = $this->cashier();
        $p = $this->screenCode();
        $this->actingAs($cashier);
        for ($i = 0; $i < 25; $i++) {
            $this->postJson(route('pos.screens.push'), ['register' => $register->id, 'state' => ['type' => 'cart', 'items' => []]])->assertOk();
        }
        $this->postJson(route('pos.screens.claim'), ['register' => $register->id, 'code' => $p->short_code])->assertOk();

        // الحد نفسه ما زال قائمًا لكل مسار، ورسالته عربية بوقت الانتظار
        for ($i = 0; $i < 19; $i++) {
            $this->postJson(route('pos.screens.claim'), ['register' => $register->id, 'code' => '12']);
        }
        $r = $this->postJson(route('pos.screens.claim'), ['register' => $register->id, 'code' => '12'])->assertStatus(429);
        $this->assertStringStartsWith('محاولات كثيرة في وقت قصير. أعد المحاولة بعد', $r->json('message'));
        $this->assertStringNotContainsString('Too Many', $r->getContent());
        $this->postJson(route('pos.screens.push'), ['register' => $register->id, 'state' => ['type' => 'cart', 'items' => []]])->assertOk();
    }

    public function test_wrong_codes_are_limited_and_codes_expire(): void
    {
        [$cashier, $register] = $this->cashier();
        $p = $this->screenCode();
        $wrong = $p->short_code === '123456' ? '654321' : '123456';

        $this->actingAs($cashier);
        $this->postJson(route('pos.screens.claim'), ['register' => $register->id, 'code' => '12'])->assertStatus(422)->assertJsonValidationErrors('code');
        for ($i = 0; $i < CustomerScreens::CODE_ATTEMPTS; $i++) {
            $this->postJson(route('pos.screens.claim'), ['register' => $register->id, 'code' => $wrong])
                ->assertStatus(422)->assertJsonPath('errors.code.0', __('الكود غير صحيح أو انتهت صلاحيته. اكتب الكود الظاهر الآن على شاشة العميل.'));
        }
        // بعد المحاولات الخاطئة يُرفض حتى الكود الصحيح إلى أن تمضي المدة
        $this->postJson(route('pos.screens.claim'), ['register' => $register->id, 'code' => $p->short_code])->assertStatus(422);
        $this->assertSame('pending', $p->fresh()->status);
        $this->travel(DisplayPairing::TTL_MINUTES + 1)->minutes();

        // ... وقد انتهت صلاحية الكود نفسه، فالشاشة تأخذ كودًا جديدًا
        $this->postJson(route('pos.screens.claim'), ['register' => $register->id, 'code' => $p->short_code])->assertStatus(422);
        $this->getJson(route('screens.pair.status', $p->token))->assertJson(['status' => 'expired']);
        auth()->logout();
        $this->withCookie('cs_wait', $p->secret)->get(route('screens.code'))->assertOk();
        $fresh = DisplayPairing::where('origin', 'screen')->latest('id')->first();
        $this->assertNotSame($p->id, $fresh->id);
        $this->actingAs($cashier)->postJson(route('pos.screens.claim'), ['register' => $register->id, 'code' => $fresh->short_code])->assertOk();
    }

    public function test_the_screen_types_the_register_code_and_the_cashier_approves_by_the_check_number(): void
    {
        [$cashier, $register] = $this->cashier();

        // نقطة البيع تعرض كود الصندوق مع رمز QR والرابط الموحد
        $r = $this->actingAs($cashier)->postJson(route('pos.screens.create'), ['register' => $register->id])->assertOk()
            ->assertJsonPath('link', route('screens.code'));
        $p = DisplayPairing::where('public_id', $r->json('key'))->firstOrFail();
        $this->assertSame([$p->short_code, 'pos'], [$r->json('code'), $p->origin]);
        auth()->logout();

        // كود خاطئ يعود إلى الصفحة بخطأ
        $this->from(route('screens.code'))->post(route('screens.request'), ['code' => $p->short_code === '111111' ? '222222' : '111111'])
            ->assertRedirect(route('screens.code'))->assertSessionHasErrors('code');

        // الكود الصحيح يرسل طلب ربط: على الشاشة رقم تحقق، وفي نقطة البيع ثلاثة أرقام أحدها
        $send = $this->post(route('screens.request'), ['code' => $p->short_code])->assertRedirect(route('screens.pair', $p->token));
        $p->refresh();
        $this->assertSame('scanned', $p->status);
        $cookie = 'screen_'.substr($p->token, 0, 12);
        $send->assertCookie($cookie, $p->secret);
        $this->withCookie($cookie, $p->secret)->get(route('screens.pair', $p->token))->assertOk()->assertSee((string) $p->code);
        // والكود لا يُستخدم من جهاز ثانٍ
        $this->from(route('screens.code'))->post(route('screens.request'), ['code' => $p->short_code])->assertSessionHasErrors('code');

        $choices = $this->actingAs($cashier)->getJson(route('pos.screens.show', $p))->assertJson(['status' => 'scanned'])->json('choices');
        $this->assertContains($p->code, $choices);
        $this->postJson(route('pos.screens.confirm', $p), ['code' => $p->code])->assertOk()->assertJsonCount(1, 'screens');
        auth()->logout();
        $this->getJson(route('screens.pair.status', $p->token))->assertJson(['status' => 'paired']);
        $this->get(route('screens.show', $p->secret))->assertOk()->assertCookie('cs_screen', $p->secret);
    }

    public function test_the_cashier_rejects_a_request_and_expired_register_codes_are_refused(): void
    {
        [$cashier, $register] = $this->cashier();
        $p = DisplayPairing::where('public_id', $this->actingAs($cashier)->postJson(route('pos.screens.create'), ['register' => $register->id])->json('key'))->firstOrFail();
        auth()->logout();
        $this->post(route('screens.request'), ['code' => $p->short_code])->assertRedirect();

        // الرفض يلغي الطلب، والشاشة ترى أن الكاشير رفضه فتطلب كتابة الكود لا مسح رمز (BUG-4430)
        $this->actingAs($cashier)->deleteJson(route('pos.screens.destroy', $p->fresh()))->assertOk()->assertJsonCount(0, 'screens');
        auth()->logout();
        $this->getJson(route('screens.pair.status', $p->token))->assertJson(['status' => 'rejected']);
        $this->get(route('screens.pair', $p->token))->assertDontSee('امسح');

        // كود صندوق انتهت صلاحيته لا يقبل
        $p = DisplayPairing::where('public_id', $this->actingAs($cashier)->postJson(route('pos.screens.create'), ['register' => $register->id])->json('key'))->firstOrFail();
        auth()->logout();
        $this->travel(DisplayPairing::TTL_MINUTES + 1)->minutes();
        $this->from(route('screens.code'))->post(route('screens.request'), ['code' => $p->short_code])->assertSessionHasErrors('code');
        $this->assertSame('pending', $p->fresh()->status);

        // محاولات الشاشة محدودة: بعد عشر محاولات في الدقيقة يُرفض الطلب
        for ($i = 0; $i < 10; $i++) {
            $this->post(route('screens.request'), ['code' => '000000']);
        }
        $this->post(route('screens.request'), ['code' => '000000'])->assertStatus(429);
    }

    /** BUG-4265: كود شاشة لم يُكتب بعد لا صندوق له، فطلبه من نقطة البيع 404 لا خطأ في الخادم */
    public function test_an_unclaimed_screen_code_is_not_found_from_the_pos(): void
    {
        [$cashier, $register] = $this->cashier();
        $p = $this->screenCode();
        $this->assertNull($p->cash_register_id);

        $this->actingAs($cashier);
        $this->getJson(route('pos.screens.show', $p->public_id))->assertNotFound();
        $this->postJson(route('pos.screens.confirm', $p->public_id), ['code' => 42])->assertNotFound();
        $this->deleteJson(route('pos.screens.destroy', $p->public_id))->assertNotFound();
        $this->assertSame('pending', $p->fresh()->status);

        // وبعد أن يكتبه الكاشير يصير لصندوقه
        $this->postJson(route('pos.screens.claim'), ['register' => $register->id, 'code' => $p->short_code])->assertOk();
        $this->getJson(route('pos.screens.show', $p->public_id))->assertOk()->assertJson(['status' => 'paired']);
    }
}
