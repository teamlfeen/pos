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
        'geidea' => 'جيديا Geidea',
        'neoleap' => 'نيوليب NeoLeap',
        'surepay' => 'شور باي SurePay',
        'hala' => 'هلا Hala',
        'stc_pay' => 'STC Pay',
    ];

    /** @var array<string, class-string<TerminalDriver>> */
    private array $implemented = [
        'simulator' => SimulatorDriver::class,
    ];

    public function for(PaymentTerminal $terminal): TerminalDriver
    {
        $driver = $terminal->driver;
        if (! $terminal->isIntegrated() || ! isset(self::DRIVERS[$driver])) {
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
