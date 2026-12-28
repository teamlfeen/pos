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
        'screen_simulator' => 'دفع تجريبي من شاشة العميل (محاكي)',
        'geidea' => 'جيديا Geidea',
        'neoleap' => 'نيوليب NeoLeap',
        'surepay' => 'شور باي SurePay',
        'hala' => 'هلا Hala',
        'stc_pay' => 'STC Pay',
        'nearpay' => 'نير باي NearPay (الدفع بجوال الموظف)',
    ];

    /** الأجهزة التجريبية (موافقة وهمية): للتطوير والاختبار فقط، ولا تظهر ولا تعمل في الإنتاج */
    public const SIMULATORS = ['simulator', 'local_simulator', 'screen_simulator'];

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

    /**
     * الدفع اللاتلامسي (SoftPOS) من خلف شاشة العميل (TAS-3614): نقطة البيع تفتح العملية، وشاشة العميل
     * المربوطة بالصندوق تلتقطها وتستدعي تطبيق المزوّد على جهازها، ثم ترسل النتيجة (config/softpos.php).
     */
    public const SCREEN = ['screen_simulator', 'hala', 'surepay'];

    public function runsOnScreen(PaymentTerminal $terminal): bool
    {
        return $terminal->isIntegrated() && in_array($terminal->driver, self::SCREEN, true) && isset(self::available()[$terminal->driver]);
    }

    /**
     * الدفع بالبطاقة على جوال الموظف (TAS-4030): تطبيق «لفين — الموظف» يقرأ البطاقة بـ NFC عبر Terminal SDK
     * للمزوّد، ثم يرسل النتيجة إلى الخادم (Api\SoftPosController). ومن نقطة البيع على الموقع يقرأ البطاقة تطبيقُ الموظف
     * في وضع شاشة العميل المربوطة بالصندوق (ScreenCard، TAS-4036).
     */
    public const APP = ['nearpay'];

    public function runsOnApp(PaymentTerminal $terminal): bool
    {
        return $terminal->isIntegrated() && in_array($terminal->driver, self::APP, true) && isset(self::available()[$terminal->driver]);
    }

    /** العملية لا يرسلها الخادم: يكملها متصفح الكاشير أو شاشة العميل أو تطبيق الموظف ثم ترجع نتيجتها */
    public function bridged(PaymentTerminal $terminal): bool
    {
        return $this->runsInBrowser($terminal) || $this->runsOnScreen($terminal) || $this->runsOnApp($terminal);
    }

    /** مزوّد SoftPOS ضُبط عقد الـ Intent له (المحاكي جاهز دائمًا) */
    public static function softposReady(string $driver): bool
    {
        return $driver === 'screen_simulator' || filled(config("softpos.providers.$driver.action"));
    }

    /** ما يحتاجه تطبيق شاشة العميل لاستدعاء تطبيق المزوّد */
    public function screenConfig(PaymentTerminal $terminal): array
    {
        $p = config('softpos.providers.'.$terminal->driver) ?? [];

        return [
            'driver' => $terminal->driver,
            'simulator' => $terminal->driver === 'screen_simulator',
            'terminal_id' => $terminal->terminal_id,
            'timeout' => (int) config('softpos.timeout', 120),
            'intent' => $p ? ['package' => $p['package'], 'action' => $p['action'], 'amount_unit' => $p['amount_unit'], 'extras' => $p['extras'], 'result' => $p['result']] : null,
        ];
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
            // نير باي من نقطة البيع على الموقع يقرأ البطاقة على شاشة العميل (TAS-4036)
            'timeout' => $this->runsOnApp($terminal) ? (int) config('nearpay.timeout', 120) : ($this->runsOnScreen($terminal) ? (int) config('softpos.timeout', 120) : (int) ($c['timeout'] ?? 120)),
            'mode' => $this->runsOnScreen($terminal) || $this->runsOnApp($terminal) ? 'screen' : 'browser',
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
