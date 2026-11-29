<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\DisplayPairing;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerScreenTest extends TestCase
{
    use RefreshDatabase;

    private function cashier(): array
    {
        $this->seed(DatabaseSeeder::class);
        $cashier = User::where('email', 'cashier@sabeel.test')->first();
        $register = CashRegister::whereHas('openSession')->whereIn('branch_id', $cashier->branchIds())->first();

        return [$cashier, $register];
    }

    public function test_another_device_scans_the_code_and_the_cashier_picks_its_number(): void
    {
        [$cashier, $register] = $this->cashier();

        // نقطة البيع: رمز QR صالح خمس دقائق
        $r = $this->actingAs($cashier)->postJson(route('pos.screens.create'), ['register' => $register->id])->assertOk();
        $this->assertStringStartsWith('data:image/', $r->json('qr'));
        $p = DisplayPairing::where('public_id', $r->json('key'))->firstOrFail();
        $this->getJson(route('pos.screens.show', $p))->assertJson(['status' => 'pending', 'choices' => null]);
        auth()->logout();

        // الجهاز الآخر يمسح الرمز فيظهر عليه رقم، ولا يأخذه جهاز ثانٍ بعده
        $scan = $this->get(route('screens.pair', $p->token))->assertOk()->assertSee(__('اختر هذا الرقم على جهاز الكاشير'));
        $p->refresh();
        $scan->assertSee((string) $p->code)->assertCookie('screen_'.substr($p->token, 0, 12));
        $this->get(route('screens.pair', $p->token))->assertStatus(410)->assertSee(__('رمز الربط غير صالح'));
        $this->getJson(route('screens.pair.status', $p->token))->assertJson(['status' => 'scanned']);

        // نقطة البيع ترى ثلاثة أرقام أحدها الصحيح؛ والاختيار الخطأ يلغي الرمز
        $choices = $this->actingAs($cashier)->getJson(route('pos.screens.show', $p))->assertJson(['status' => 'scanned'])->json('choices');
        $this->assertCount(3, array_unique($choices));
        $this->assertContains($p->code, $choices);
        $wrong = collect($choices)->first(fn ($n) => $n !== $p->code);
        $this->postJson(route('pos.screens.confirm', $p), ['code' => $wrong])->assertStatus(422)->assertJsonValidationErrors('code');
        $this->assertSame('revoked', $p->fresh()->status);
        $this->postJson(route('pos.screens.confirm', $p), ['code' => $p->code])->assertStatus(422);

        // رمز جديد، والاختيار الصحيح يربط الشاشة
        $p = DisplayPairing::where('public_id', $this->postJson(route('pos.screens.create'), ['register' => $register->id])->json('key'))->firstOrFail();
        auth()->logout();
        $this->get(route('screens.pair', $p->token))->assertOk();
        $p->refresh();
        $this->actingAs($cashier)->postJson(route('pos.screens.confirm', $p), ['code' => $p->code])->assertOk()->assertJsonCount(1, 'screens');
        $this->get(route('pos', ['register' => $register->id]))->assertOk()->assertSee('let REMOTE = true', false);
        auth()->logout();

        // الجهاز نفسه (بملف تعريفه) ينتقل إلى الشاشة، والشاشة تعمل بلا دخول
        $this->getJson(route('screens.pair.status', $p->token))->assertJson(['status' => 'paired']);
        $this->withCookie('screen_'.substr($p->token, 0, 12), $p->secret)->get(route('screens.pair', $p->token))->assertRedirect(route('screens.show', $p->secret));
        $this->get(route('screens.show', $p->secret))->assertOk()->assertSee(__('أهلًا بك في'))->assertSee(str_replace('/', '\/', route('screens.state', $p->secret)), false);

        // السلة من نقطة البيع إلى الشاشة: 204 حين لا جديد
        $this->getJson(route('screens.state', $p->secret))->assertNoContent();
        $cart = ['type' => 'cart', 'lines' => [['name' => 'قهوة', 'qty' => 1, 'price' => 10, 'total' => 10]], 'total' => 10];
        $this->actingAs($cashier)->postJson(route('pos.screens.push'), ['register' => $register->id, 'state' => $cart])->assertJson(['screens' => 1]);
        $this->postJson(route('pos.screens.push'), ['register' => $register->id, 'state' => ['type' => 'x']])->assertStatus(422);
        auth()->logout();
        $s = $this->getJson(route('screens.state', $p->secret))->assertOk()->assertJsonPath('state.lines.0.name', 'قهوة');
        $this->getJson(route('screens.state', ['secret' => $p->secret, 'v' => $s->json('v')]))->assertNoContent();

        // فك الربط من نقطة البيع: الشاشة تتوقف، والإرسال لا يُحفظ
        $this->actingAs($cashier)->deleteJson(route('pos.screens.destroy', $p))->assertOk()->assertJsonCount(0, 'screens');
        $this->postJson(route('pos.screens.push'), ['register' => $register->id, 'state' => $cart])->assertJson(['screens' => 0]);
        auth()->logout();
        $this->getJson(route('screens.state', $p->secret))->assertStatus(410);
        $this->get(route('screens.show', $p->secret))->assertStatus(410)->assertSee(__('أُلغي ربط هذه الشاشة'));
    }

    public function test_expired_codes_and_guests_are_refused(): void
    {
        [$cashier, $register] = $this->cashier();
        $key = $this->actingAs($cashier)->postJson(route('pos.screens.create'), ['register' => $register->id])->json('key');
        $p = DisplayPairing::where('public_id', $key)->firstOrFail();

        // رمز جديد يلغي السابق الذي لم يكتمل
        $this->postJson(route('pos.screens.create'), ['register' => $register->id])->assertOk();
        $this->assertSame('revoked', $p->fresh()->status);
        $this->getJson(route('pos.screens.show', $p))->assertJson(['status' => 'expired']);

        $p = DisplayPairing::where('cash_register_id', $register->id)->where('status', 'pending')->firstOrFail();
        $p->update(['expires_at' => now()->subMinute()]);
        auth()->logout();
        $this->get(route('screens.pair', $p->token))->assertStatus(410);
        $this->get(route('screens.pair', str_repeat('a', 40)))->assertNotFound();
        $this->get(route('screens.show', str_repeat('a', 48)))->assertStatus(410);

        // نقاط نقطة البيع تحتاج دخولًا
        $this->postJson(route('pos.screens.create'), ['register' => $register->id])->assertUnauthorized();
        $this->postJson(route('pos.screens.push'), ['register' => $register->id, 'state' => ['type' => 'cart']])->assertUnauthorized();
    }
}
