<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\PaymentTerminal;
use App\Models\TerminalTransaction;
use App\Payments\Terminals\ScreenCard;
use App\Payments\Terminals\TerminalManager;
use App\Payments\Terminals\TerminalPaymentService;
use App\Payments\Terminals\TerminalResult;
use App\Services\CustomerScreens;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * جسر أجهزة الشبكة المحلية: الخادم يفتح العملية، ومتصفح الكاشير يرسل المبلغ للجهاز
 * على شبكة المحل، ثم يرجع بالنتيجة هنا لتُسجَّل على حساب الجهاز.
 */
class TerminalBridgeController extends Controller
{
    /** دقائق صلاحية العملية المفتوحة قبل أن تُرفض نتيجتها */
    public const TTL_MINUTES = 15;

    public function start(Request $request, PaymentTerminal $terminal, TerminalManager $manager, TerminalPaymentService $payments): JsonResponse
    {
        $this->authorizeTerminal($request, $terminal);
        abort_unless($manager->bridged($terminal), 422, __('هذا الجهاز لا يعمل عبر المتصفح.'));

        $data = $request->validate([
            'cash_register_id' => ['required', 'integer', Rule::exists('cash_registers', 'id')->where('branch_id', $terminal->branch_id)],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999'],
            'purpose' => ['nullable', Rule::in(['sale', 'deposit'])], // deposit = إرسال مبلغ من صفحة الصناديق بلا فاتورة
        ]);
        $register = CashRegister::findOrFail($data['cash_register_id']);
        if ($terminal->cash_register_id && $terminal->cash_register_id !== $register->id) {
            throw ValidationException::withMessages(['amount' => __('الجهاز مخصص لصندوق آخر.')]);
        }

        // نير باي من نقطة البيع على الموقع يقرأ البطاقة على شاشة العميل (TAS-4036)
        $nearpay = $manager->runsOnApp($terminal);
        if ($nearpay) {
            $reason = ScreenCard::reason($register, $terminal);
            if ($reason) {
                throw ValidationException::withMessages(['amount' => $reason]);
            }
        } elseif ($manager->runsOnScreen($terminal)) {
            $this->assertScreenReady($terminal, $register);
        }

        // محاولة سابقة على شاشة الصندوق لم تنتهِ تُستعلم أولًا: إن لم يبدأها العميل تُلغى، وإن بدأها تُنتظر نتيجتها فلا يُخصم مرتين
        if ($nearpay || $manager->runsOnScreen($terminal)) {
            foreach (TerminalTransaction::where('cash_register_id', $register->id)->where('status', 'pending')->where('type', 'purchase')
                ->where('created_at', '>=', now()->subMinutes(self::TTL_MINUTES))
                ->where(fn ($q) => $q->whereHas('terminal', fn ($t) => $t->whereIn('driver', TerminalManager::SCREEN))->orWhere('raw->via', 'screen'))->get() as $old) {
                if ($old->screenClaimed()) {
                    return response()->json(['message' => __('العميل يدفع :amount على شاشة العميل من محاولة سابقة. انتظر نتيجتها.', ['amount' => number_format((float) $old->amount, 2)]),
                        'pending' => $this->started($old, $manager)], 409);
                }
                try {
                    $payments->complete($old, new TerminalResult('cancelled', message: __('أُلغيت لأن الكاشير بدأ محاولة جديدة.'), raw: ['via' => 'pos']));
                } catch (InvalidArgumentException) {
                }
            }
        }

        $tx = $payments->start($terminal, $register, (float) $data['amount'], $request->user(),
            category: ($data['purpose'] ?? null) === 'deposit' ? 'deposit' : null);
        if ($nearpay) {
            $tx->forceFill(['raw' => ($tx->raw ?? []) + ['via' => 'screen']])->save();
        }

        return response()->json($this->started($tx, $manager));
    }

    private function started(TerminalTransaction $tx, TerminalManager $manager): array
    {
        return [
            'uuid' => $tx->uuid,
            'amount' => (float) $tx->amount,
            'minor' => (int) round($tx->amount * 100), // بالهللة كما تطلبه الأجهزة
            'reference' => $tx->reference(),
            'result_url' => route('terminals.bridge.result', $tx->uuid),
            // شاشة العميل ترسل النتيجة بنفسها، ونقطة البيع تتابع الحالة وتستطيع الإلغاء قبل أن يبدأ العميل
            'status_url' => route('terminals.bridge.status', $tx->uuid),
            'cancel_url' => route('terminals.bridge.cancel', $tx->uuid),
            'terminal' => $manager->bridgeConfig($tx->terminal),
        ];
    }

    /** SoftPOS من خلف شاشة العميل: المزوّد مفعّل، وللصندوق شاشة متصلة الآن */
    private function assertScreenReady(PaymentTerminal $terminal, CashRegister $register): void
    {
        if (! TerminalManager::softposReady($terminal->driver)) {
            throw ValidationException::withMessages(['amount' => __('ربط «:name» لم يُفعَّل بعد على المنصة. استخدم جهاز شبكة آخر أو سجّل العملية يدويًا.', ['name' => __(TerminalManager::DRIVERS[$terminal->driver])])]);
        }
        $online = CustomerScreens::screens($register)
            ->contains(fn ($p) => $p->last_seen_at && $p->last_seen_at->gte(now()->subSeconds((int) config('softpos.screen_online_seconds', 90))));
        if (! $online) {
            throw ValidationException::withMessages(['amount' => __('لا توجد شاشة عميل متصلة بهذا الصندوق. شغّل شاشة العميل أو اختر طريقة دفع أخرى.')]);
        }
    }

    /** حالة العملية لنقطة البيع أثناء انتظار شاشة العميل */
    public function status(Request $request, string $uuid): JsonResponse
    {
        $tx = $this->own($request, $uuid);

        return $this->payload($tx);
    }

    /** إلغاء من نقطة البيع: قبل أن تبدأ شاشة العميل فقط، وبعدها يُلغى من الشاشة أو تطبيق المزوّد */
    public function cancel(Request $request, string $uuid, TerminalPaymentService $payments): JsonResponse
    {
        $tx = $this->own($request, $uuid);
        if ($tx->status === 'pending') {
            if ($tx->screenClaimed()) {
                return response()->json(['message' => __('بدأ العميل الدفع على شاشة العميل. انتظر النتيجة أو ألغِ من الشاشة.')] + $this->payload($tx)->getData(true), 409);
            }
            try {
                $tx = $payments->complete($tx, new TerminalResult('cancelled', message: __('ألغاها الكاشير قبل الدفع.'), raw: ['via' => 'pos']));
            } catch (InvalidArgumentException) {
                $tx->refresh();
            }
        }

        return $this->payload($tx);
    }

    private function own(Request $request, string $uuid): TerminalTransaction
    {
        $tx = TerminalTransaction::where('uuid', $uuid)->firstOrFail();
        $this->authorizeTerminal($request, $tx->terminal);
        abort_unless($tx->user_id === $request->user()->id, 403);

        return $tx;
    }

    public function result(Request $request, string $uuid, TerminalPaymentService $payments): JsonResponse
    {
        $tx = $this->own($request, $uuid);
        $data = $request->validate(TerminalPaymentService::RESULT_RULES, ['rrn.required_if' => __('لم يرجع الجهاز رقم العملية (RRN).')]);

        return $this->payload($payments->bridgeResult($tx, $data, 'browser', self::TTL_MINUTES));
    }

    private function payload(TerminalTransaction $tx): JsonResponse
    {
        return response()->json([
            'uuid' => $tx->uuid,
            'status' => $tx->status,
            'approved' => $tx->status === 'approved',
            'rrn' => $tx->rrn,
            'auth_code' => $tx->auth_code,
            'card_label' => TerminalTransaction::schemeLabel($tx->card_scheme),
            'message' => $tx->message ? __($tx->message) : null,
            'claimed' => $tx->screenClaimed(),
            'stage' => $tx->status === 'pending' ? ($tx->raw['stage'] ?? null) : null, // مرحلة القراءة على شاشة العميل (TAS-4036)
        ]);
    }

    private function authorizeTerminal(Request $request, PaymentTerminal $terminal): void
    {
        $branchIds = Branch::where('establishment_id', $request->user()->establishment_id)->pluck('id');
        abort_unless($branchIds->contains($terminal->branch_id), 404);
    }
}
