<?php

namespace Tests\Feature;

use App\Models\User;
use App\Platform\ChromeKiosk;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

/** الطباعة المباشرة من Chrome بلا تطبيق سطح المكتب (TAS-3278): ملف التجهيز لكل نظام، وروابطه في الصفحات */
class ChromeDirectPrintTest extends TestCase
{
    use RefreshDatabase;

    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->cashier = User::where('email', 'cashier@sabeel.test')->firstOrFail();
    }

    public function test_windows_file_creates_a_kiosk_printing_shortcut_to_this_stores_pos(): void
    {
        $res = $this->actingAs($this->cashier)->get(route('desktop-app.chrome', ['platform' => 'win32']))->assertOk();
        $this->assertStringContainsString('LFEEN-POS-Chrome.bat', $res->headers->get('Content-Disposition'));
        $bat = $res->getContent();

        // cmd يشغّل جزء PowerShell بعد العلامة الثانية ثم يخرج قبل أن يقرأه
        $this->assertStringStartsWith("@echo off\r\n", $bat);
        $this->assertSame(3, count(explode('::PS::', $bat)));
        $this->assertLessThan(strpos($bat, "\r\n::PS::\r\n"), strpos($bat, "exit /b\r\n"));
        $this->assertStringContainsString("'".route('pos', ['print' => 'direct'])."'", $bat);
        $this->assertStringContainsString('--kiosk-printing', $bat);
        $this->assertStringContainsString('--user-data-dir=`"$dir`"', $bat);
        $this->assertStringContainsString("Join-Path \$env:LOCALAPPDATA 'LFEEN\\Chrome'", $bat);
        $this->assertStringContainsString('msedge.exe', $bat);
        $this->assertStringContainsString(str_replace("'", "''", ChromeKiosk::preferences()), $bat);
    }

    public function test_mac_file_is_an_executable_command_inside_a_zip(): void
    {
        $res = $this->actingAs($this->cashier)->get(route('desktop-app.chrome', ['platform' => 'darwin']))->assertOk();
        $this->assertSame('application/zip', $res->headers->get('Content-Type'));

        $path = tempnam(sys_get_temp_dir(), 'kz');
        file_put_contents($path, $res->getContent());
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        $script = $zip->getFromName('LFEEN POS.command');
        $zip->getExternalAttributesName('LFEEN POS.command', $os, $attr);
        $zip->close();
        unlink($path);

        $this->assertStringStartsWith("#!/bin/bash\n", $script);
        $this->assertSame(0755, ($attr >> 16) & 0777);
        $this->assertStringContainsString('--kiosk-printing', $script);
        $this->assertStringContainsString(route('pos', ['print' => 'direct']), $script);
        $this->assertStringContainsString('Library/Application Support/LFEEN/Chrome', $script);
    }

    public function test_preferences_start_without_headers_and_footers(): void
    {
        $prefs = json_decode(ChromeKiosk::preferences(), true);
        $state = json_decode($prefs['printing']['print_preview_sticky_settings']['appState'], true);
        $this->assertFalse($state['isHeaderFooterEnabled']);
        $this->assertSame(2, $state['version']);
    }

    public function test_platform_defaults_to_the_devices_system_and_needs_a_session(): void
    {
        $this->get(route('desktop-app.chrome'))->assertRedirect(route('login'));
        $this->actingAs($this->cashier)->withHeader('User-Agent', 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) Chrome/131.0')
            ->get(route('desktop-app.chrome'))->assertOk()->assertHeader('Content-Type', 'application/zip');
        $this->get('/desktop-app/chrome/linux')->assertNotFound();
    }

    public function test_pages_link_to_the_setup_file(): void
    {
        $this->actingAs($this->cashier)->get(route('desktop-app'))->assertOk()
            ->assertSee('data-chrome-direct', false)
            ->assertSee(route('desktop-app.chrome', ['platform' => 'win32']), false)
            ->assertSee(route('desktop-app.chrome', ['platform' => 'darwin']), false);

        $admin = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->actingAs($admin)->get(route('printers.index'))->assertOk()
            ->assertSee('data-chrome-setup', false)
            ->assertSee('<a href="https://qz.io/download/"', false);
    }
}
