<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/** «تذكرني» في لوحة التحكم: 90 يومًا، مفعّل افتراضيًا، ويتمدد مع كل عودة */
class RememberLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_remember_is_checked_by_default_and_lasts_ninety_days(): void
    {
        $this->get('/login')->assertOk()->assertSee('name="remember" class="rounded" checked', false);

        $res = $this->post('/login', ['email' => 'admin@sabeel.test', 'password' => 'Admin@123', 'remember' => 'on'])->assertRedirect('/');
        $cookie = collect($res->headers->getCookies())->first(fn ($c) => $c->getName() === Auth::guard('web')->getRecallerName());
        $this->assertNotNull($cookie);
        $this->assertEqualsWithDelta(90, now()->diffInDays(\Illuminate\Support\Carbon::createFromTimestamp($cookie->getExpiresTime())), 0.01);
    }

    public function test_returning_within_ninety_days_signs_in_and_renews_the_cookie(): void
    {
        $user = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $user->forceFill(['remember_token' => 'rt-'.str_repeat('a', 56)])->save();
        $name = Auth::guard('web')->getRecallerName();
        $value = $user->id.'|'.$user->remember_token.'|'.hash_hmac('sha256', $user->getAuthPassword(), config('app.key'));

        $this->travel(80)->days();
        $res = $this->withCookie($name, $value)->get('/');
        $this->assertAuthenticatedAs($user);
        $cookie = collect($res->headers->getCookies())->first(fn ($c) => $c->getName() === $name);
        $this->assertNotNull($cookie, 'الكوكي يُجدَّد');
        $this->assertEqualsWithDelta(90, now()->diffInDays(\Illuminate\Support\Carbon::createFromTimestamp($cookie->getExpiresTime())), 0.01);
    }
}
