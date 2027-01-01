<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\PaymentTerminal;
use App\Models\TerminalTransaction;
use App\Payments\Terminals\NearPay;
use App\Payments\Terminals\TerminalManager;
use App\Payments\Terminals\TerminalPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * الدفع بالبطاقة على جوال الموظف (نير باي Terminal SDK، TAS-4030). التطبيق يفتح العملية هنا ويأخذ إعداد الجهاز
 * (البيئة، وTID، وJWT الدخول)، ثم يقرأ البطاقة بـ NFC ويرسل النتيجة، ثم يبيع بالدفعة {method: card، terminal_transaction}
 * فتتحقق منها SaleService كما تتحقق من الأجهزة المربوطة. وإن لم تصدر الفاتورة يعكسها التطبيق في الجهاز ويبلغ هنا.
 */
class SoftPosController extends Controller
{
    /** دقائق صلاحية العملية المفتوحة قبل أن تُرفض نتيجتها */
    public const TTL_MINUTES = 15;

    public function start(Request $request, PaymentTerminal $terminal, TerminalManager $manager, TerminalPaymentService $payments): JsonResponse
    {
        abort_unless($request->user()->can('sell'), 403);
        $this->authorizeTerminal($request, $terminal);
        abort_unless($terminal->is_active && $manager->runsOnApp($terminal), 422, __('هذا الجهاز لا يقبل الدفع من الجوال.'));
        $data = $request->validate([
            'cash_register_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999'],
        ]);
        $register = CashRegister::forUser($request->user())->where('branch_id', $terminal->branch_id)->find($data['cash_register_id']);
        if (! $register || ($terminal->cash_register_id && $terminal->cash_register_id !== $register->id)) {
            throw ValidationException::withMessages(['amount' => __('الجهاز مخصص لصندوق آخر.')]);
        }
        if (! NearPay::ready($terminal)) {
            throw ValidationException::withMessages(['amount' => __('ربط نير باي لهذا الجهاز ناقص: أكمل معرّف اللوحة ومفتاح التوقيع في إعداد جهاز الشبكة، أو اختر طريقة دفع أخرى.')]);
        }

        $tx = $payments->start($terminal, $register, (float) $data['amount'], $request->user())->refresh();

        return response()->json(['data' => $this->payload($tx) + [
            'minor' => (int) round($tx->amount * 100), // بالهللة كما يطلبها Terminal SDK
            'reference' => $tx->reference(),
            'nearpay' => NearPay::appConfig($terminal),
        ]]);
    }

    /** نتيجة القراءة من التطبيق (الحقول الموحدة)، والمكررة بعد انقطاع لا تكرر الحركة */
    public function result(Request $request, string $uuid, TerminalPaymentService $payments): JsonResponse
    {
        $tx = $this->own($request, $uuid);
        $data = $request->validate(TerminalPaymentService::RESULT_RULES, ['rrn.required_if' => __('لم يرجع الجهاز رقم العملية (RRN).')]);

        return response()->json(['data' => $this->payload($payments->bridgeResult($tx, $data, 'app', self::TTL_MINUTES))]);
    }

    /** عكسها التطبيق في الجهاز لأن الفاتورة لم تصدر (أو ألغاها الكاشير خلال مهلة العكس) */
    public function reverse(Request $request, string $uuid, TerminalPaymentService $payments): JsonResponse
    {
        $tx = $this->own($request, $uuid);
        $data = $request->validate(['message' => ['nullable', 'string', 'max:255'], 'raw' => ['nullable', 'array']]);
        try {
            $tx = $payments->reverse($tx, $data['message'] ?? null, $data['raw'] ?? []);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['uuid' => __($e->getMessage())]);
        }

        return response()->json(['data' => $this->payload($tx)]);
    }

    /** استرداد على البطاقة من عملية صدرت بها فاتورة: صلاحية الاعتماد، ثم يقرأ التطبيق البطاقة ويرسل النتيجة إلى result */
    public function refund(Request $request, string $uuid, TerminalPaymentService $payments): JsonResponse
    {
        abort_unless($request->user()->can('approve'), 403);
        $purchase = TerminalTransaction::where('uuid', $uuid)->firstOrFail();
        $this->authorizeTerminal($request, $purchase->terminal);
        abort_unless(app(TerminalManager::class)->runsOnApp($purchase->terminal), 422, __('هذا الجهاز لا يقبل الدفع من الجوال.'));
        $data = $request->validate(['amount' => ['nullable', 'numeric', 'gt:0', 'max:999999']]);
        try {
            $tx = $payments->startRefund($purchase, (float) ($data['amount'] ?? $purchase->amount), $request->user())->refresh();
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['amount' => __($e->getMessage())]);
        }

        return response()->json(['data' => $this->payload($tx) + [
            'minor' => (int) round($tx->amount * 100),
            'reference' => $tx->reference(),
            'refund_of' => $purchase->uuid, // intentUUID لعملية الشراء في نير باي
            'nearpay' => NearPay::appConfig($purchase->terminal),
        ]]);
    }

    private function own(Request $request, string $uuid): TerminalTransaction
    {
        $tx = TerminalTransaction::where('uuid', $uuid)->firstOrFail();
        $this->authorizeTerminal($request, $tx->terminal);
        abort_unless($tx->user_id === $request->user()->id, 403);
        abort_unless(app(TerminalManager::class)->runsOnApp($tx->terminal), 422, __('هذا الجهاز لا يقبل الدفع من الجوال.'));

        return $tx;
    }

    private function payload(TerminalTransaction $tx): array
    {
        return [
            'uuid' => $tx->uuid,
            'type' => $tx->type,
            'amount' => (float) $tx->amount,
            'status' => $tx->status,
            'approved' => $tx->status === 'approved',
            'rrn' => $tx->rrn,
            'auth_code' => $tx->auth_code,
            'card_scheme' => $tx->card_scheme,
            'card_label' => TerminalTransaction::schemeLabel($tx->card_scheme),
            'masked_pan' => $tx->masked_pan,
            'message' => $tx->message ? __($tx->message) : null,
        ];
    }

    private function authorizeTerminal(Request $request, PaymentTerminal $terminal): void
    {
        abort_unless(Branch::where('establishment_id', $request->user()->establishment_id)->whereKey($terminal->branch_id)->exists(), 404);
    }
}
