<?php

namespace Tests\Feature;

use App\Http\Controllers\PosController;
use App\Models\CashRegister;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** TAS-3278: نقطة البيع المفتوحة قبل النشر تعرف أنها قديمة من ping وتُحدّث نفسها وهي خاملة، فيصل الإصلاح دون أن يُطلب من الكاشير */
class PosAutoRefreshTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
    }

    public function test_ping_and_page_carry_the_same_build_version(): void
    {
        $register = CashRegister::whereHas('openSession')->first();
        $build = PosController::build();
        $this->assertMatchesRegularExpression('/^[0-9a-f]{12}$/', $build);

        $html = $this->actingAs($this->owner)->get(route('pos', ['register' => $register->id]))->assertOk()->getContent();
        $this->assertStringContainsString('const BUILD = "'.$build.'"', $html);
        $this->assertStringContainsString('function reloadIfIdle()', $html);

        $this->getJson(route('pos.ping', ['register' => $register->id]))->assertOk()->assertJsonPath('build', $build);
        $this->getJson(route('pos.ping'))->assertOk()->assertJsonPath('build', $build);
    }

    public function test_build_changes_when_the_pos_page_is_deployed_again(): void
    {
        $file = resource_path('views/pos.blade.php');
        $before = PosController::build();
        $mtime = filemtime($file);
        try {
            touch($file, $mtime + 60);
            clearstatcache();
            $this->assertNotSame($before, PosController::build());
        } finally {
            touch($file, $mtime);
            clearstatcache();
        }
        $this->assertSame($before, PosController::build());
    }
}
