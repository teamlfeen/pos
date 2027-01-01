<?php

namespace Tests\Feature;

use App\Models\Establishment;
use App\Models\PlatformSetting;
use App\Payments\Bnpl;
use App\Payments\HyperPay;
use App\Payments\LfeenPayments\Settings as LfeenSettings;
use App\Platform\PaymentEnv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** خادم التجربة (PLATFORM_SANDBOX، TAS-3100): كل البوابات على بيئة التجربة، وشارة ظاهرة، وnoindex */
class SandboxEnvironmentTest extends TestCase
{
    use RefreshDatabase;

    private function live(Bnpl $provider): bool
    {
        return (fn () => $this->creds['live'])->call($provider);
    }

    public function test_production_keeps_live_gateways_and_shows_no_badge(): void
    {
        $this->assertTrue($this->live(Bnpl::make('tamara', ['token' => 't'])));
        $this->assertTrue($this->live(Bnpl::make('tabby', ['secret_key' => 's'])));
        $this->assertSame('live', app(HyperPay::class)->using(['live' => true])->mode());
        PlatformSetting::put(LfeenSettings::KEY, ['mode' => 'live']);
        $this->assertSame('live', LfeenSettings::mode());
        $this->assertSame(['live'], PaymentEnv::envs(new Establishment));

        $r = $this->get('/login')->assertOk();
        $this->assertFalse($r->headers->has('X-Robots-Tag'));
        $this->assertStringNotContainsString('data-sandbox-badge', $r->getContent());
    }

    public function test_sandbox_server_forces_every_gateway_to_test_and_marks_every_page(): void
    {
        config(['platform.sandbox' => true]);

        $this->assertFalse($this->live(Bnpl::make('tamara', ['token' => 't'])));
        $this->assertFalse($this->live(Bnpl::make('tabby', ['secret_key' => 's'])));
        $this->assertSame('test', app(HyperPay::class)->using(['live' => true])->mode());
        PlatformSetting::put(LfeenSettings::KEY, ['mode' => 'live']);
        $this->assertSame('test', LfeenSettings::mode());
        PlatformSetting::put(LfeenSettings::KEY, ['mode' => 'mock']);
        $this->assertSame('mock', LfeenSettings::mode());
        $this->assertSame(['test'], PaymentEnv::envs(new Establishment(['settings' => ['payment_env' => ['kind' => 'live']]])));

        $r = $this->get('/login')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->assertStringContainsString('data-sandbox-badge', $r->getContent());
        // وفوق شريط التنقل السفلي للمتجر في الجوال (chat:59859)
        $this->assertStringContainsString('body:has(>[data-bnav]) [data-sandbox-badge]{bottom:calc(var(--bnav-h) + 8px)!important}', $r->getContent());
        $this->assertStringContainsString('بيئة التجربة', $r->getContent());
        $this->getJson('/api/v1/ping')->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertDontSee('data-sandbox-badge', false);
    }
}
