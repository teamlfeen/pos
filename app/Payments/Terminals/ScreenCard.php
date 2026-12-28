<?php

namespace App\Payments\Terminals;

use App\Models\CashRegister;
use App\Models\DisplayPairing;
use App\Models\PaymentTerminal;
use App\Services\CustomerScreens;

/**
 * «شبكة — على شاشة العميل» بنير باي (TAS-4036): تطبيق الموظف في وضع شاشة العميل على جهاز فيه NFC يصير قارئ البطاقات
 * للصندوق المربوط، بجهاز نير باي الفرع (المخصص للصندوق أولًا). نقطة البيع ترسل المبلغ، والشاشة تقرأ البطاقة بـ Terminal SDK
 * وترسل النتيجة. وإن تعذّر شيء تظهر الطريقة معطّلة بسببها، فيختار الكاشير غيرها.
 */
class ScreenCard
{
    /** جهاز نير باي الذي تقرأ به شاشة العميل لهذا الصندوق */
    public static function terminal(CashRegister $register): ?PaymentTerminal
    {
        return PaymentTerminal::where('branch_id', $register->branch_id)->where('is_active', true)
            ->where('integration', 'integrated')->whereIn('driver', TerminalManager::APP)
            ->where(fn ($q) => $q->whereNull('cash_register_id')->orWhere('cash_register_id', $register->id))
            ->orderByRaw('cash_register_id is null')->orderBy('id')->first();
    }

    /** شاشات الصندوق المتصلة الآن */
    public static function online(CashRegister $register)
    {
        return CustomerScreens::screens($register)
            ->filter(fn (DisplayPairing $p) => $p->last_seen_at && $p->last_seen_at->gte(now()->subSeconds((int) config('softpos.screen_online_seconds', 90))));
    }

    /**
     * الطريقة لنقطة البيع: null إن لم يكن للصندوق جهاز نير باي ولا شاشة في تطبيق لفين، وإلا الجهاز وسبب التعطيل (أو null إن كانت جاهزة).
     *
     * @return array{terminal: ?PaymentTerminal, reason: ?string}|null
     */
    public static function status(CashRegister $register): ?array
    {
        $terminal = self::terminal($register);
        $screens = CustomerScreens::screens($register);
        $app = $screens->whereNotNull('card_reader');
        if (! $terminal && $app->isEmpty()) {
            return null;
        }

        return ['terminal' => $terminal, 'reason' => self::reason($register, $terminal)];
    }

    /** سبب تعذّر الدفع الآن (بالترتيب الذي يصلحه التاجر)، أو null */
    public static function reason(CashRegister $register, ?PaymentTerminal $terminal): ?string
    {
        if (! $terminal) {
            return __('فعّل نير باي لهذا الفرع من «طرق الدفع» ← جهاز شبكة، لتقبل شاشة العميل البطاقات.');
        }
        if (NearPay::login($terminal) !== 'jwt' || ! NearPay::ready($terminal)) {
            return __('شاشة العميل تحتاج الدخول التلقائي إلى نير باي: أكمل معرّف اللوحة ومفتاح التوقيع في إعداد الجهاز «:name».', ['name' => $terminal->name]);
        }
        $online = self::online($register);
        if ($online->isEmpty()) {
            return __('شاشة العميل غير متصلة. شغّلها أو اختر طريقة دفع أخرى.');
        }
        if ($online->contains(fn ($p) => $p->card_reader === 'on')) {
            return null;
        }
        if ($online->contains(fn ($p) => $p->card_reader === 'off')) {
            return __('NFC مطفأ في جهاز شاشة العميل. شغّله من إعدادات الجهاز.');
        }

        return $online->whereNotNull('card_reader')->isEmpty()
            ? __('شاشة العميل ليست تطبيق لفين على جهاز أندرويد فيه NFC.')
            : __('جهاز شاشة العميل لا يدعم NFC، فلا يقرأ البطاقات.');
    }

    /** ما تعرضه نقطة البيع: الجهاز (إن وُجد) وسبب التعطيل */
    public static function forPos(CashRegister $register): ?array
    {
        $s = self::status($register);

        return $s === null ? null : [
            'id' => $s['terminal']?->id, 'terminal_id' => $s['terminal']?->terminal_id, 'integration' => 'integrated', 'driver' => 'nearpay', 'screen' => true,
            'name' => __('شبكة — على شاشة العميل'), 'off' => $s['reason'],
        ];
    }
}
