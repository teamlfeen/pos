<?php

namespace App\Payments\Terminals;

use App\Models\PaymentTerminal;
use App\Payments\Terminals\Drivers\PendingProviderDriver;
use App\Payments\Terminals\Drivers\SimulatorDriver;
use InvalidArgumentException;

class TerminalManager
{
    /** المزودين المعروفين — اللي ما له driver حقيقي يستخدم PendingProviderDriver */
    public const DRIVERS = [
        'simulator' => 'جهاز تجريبي (محاكي)',
        'local_simulator' => 'جهاز تجريبي عبر المتصفح',
        'geidea' => 'جيديا Geidea',
        'neoleap' => 'نيوليب NeoLeap',
        'surepay' => 'شور باي SurePay',
        'hala' => 'هلا Hala',
        'stc_pay' => 'STC Pay',
    ];

    /** الأجهزة التجريبية (موافقة وهمية): للتطوير والاختبار فقط، ولا تظهر ولا تعمل في الإنتاج */
    public const SIMULATORS = ['simulator', 'local_simulator'];

    /** المزودون المتاحون في هذه البيئة @return array<string, string> */
    public static function available(): array
    {
        return (app()->environment('local', 'testing') || config('platform.sandbox')) ? self::DRIVERS : array_diff_key(self::DRIVERS, array_flip(self::SIMULATORS));
    }

    /**
     * أجهزة على شبكة المحل: الخادم لا يصل إليها، فمتصفح الكاشير يكلّم الجهاز (أو وكيله المحلي)
     * ثم يرسل النتيجة. الرسائل لكل مزود في resources/js/terminals.js.
     */
    public const LOCAL = ['local_simulator', 'geidea', 'neoleap'];

    public function runsInBrowser(PaymentTerminal $terminal): bool
    {
        return $terminal->isIntegrated() && in_array($terminal->driver, self::LOCAL, true) && isset(self::available()[$terminal->driver]);
    }

    /** ما يحتاجه المتصفح للاتصال بالجهاز (بلا أسرار المزود) */
    public function bridgeConfig(PaymentTerminal $terminal): array
    {
        $c = $terminal->connection ?? [];

        return [
            'driver' => $terminal->driver,
            'host' => $c['host'] ?? '127.0.0.1',
            'port' => isset($c['port']) ? (int) $c['port'] : null,
            'path' => $c['path'] ?? '',
            'secure' => (bool) ($c['secure'] ?? false),
            'terminal_id' => $terminal->terminal_id,
            'timeout' => (int) ($c['timeout'] ?? 120),
        ];
    }

    /** @var array<string, class-string<TerminalDriver>> */
    private array $implemented = [
        'simulator' => SimulatorDriver::class,
    ];

    public function for(PaymentTerminal $terminal): TerminalDriver
    {
        $driver = $terminal->driver;
        if (! $terminal->isIntegrated() || ! isset(self::available()[$driver])) {
            throw new InvalidArgumentException('الجهاز غير مربوط بالصندوق.');
        }

        return isset($this->implemented[$driver])
            ? app($this->implemented[$driver])
            : new PendingProviderDriver(self::DRIVERS[$driver]);
    }

    /** يسجّل driver جديد (مثلًا من ServiceProvider لما نضيف جيديا) */
    public function extend(string $driver, string $class): void
    {
        $this->implemented[$driver] = $class;
    }
}
