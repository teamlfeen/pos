<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\PaymentTerminal;
use App\Models\TerminalTransaction;
use App\Payments\Terminals\TerminalManager;
use App\Payments\Terminals\TerminalPaymentService;
use App\Payments\Terminals\TerminalResult;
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
        abort_unless($manager->runsInBrowser($terminal), 422, __('هذا الجهاز لا يعمل عبر المتصفح.'));

        $data = $request->validate([
            'cash_register_id' => ['required', 'integer', Rule::exists('cash_registers', 'id')->where('branch_id', $terminal->branch_id)],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999'],
            'purpose' => ['nullable', Rule::in(['sale', 'deposit'])], // deposit = إرسال مبلغ من صفحة الصناديق بلا فاتورة
        ]);
        $register = CashRegister::findOrFail($data['cash_register_id']);
        if ($terminal->cash_register_id && $terminal->cash_register_id !== $register->id) {
            throw ValidationException::withMessages(['amount' => __('الجهاز مخصص لصندوق آخر.')]);
        }

        $tx = $payments->start($terminal, $register, (float) $data['amount'], $request->user(),
            category: ($data['purpose'] ?? null) === 'deposit' ? 'deposit' : null);

        return response()->json([
            'uuid' => $tx->uuid,
            'amount' => (float) $tx->amount,
            'minor' => (int) round($tx->amount * 100), // بالهللة كما تطلبه الأجهزة
            'reference' => substr(str_replace('-', '', $tx->uuid), 0, 12),
            'result_url' => route('terminals.bridge.result', $tx->uuid),
            'terminal' => $manager->bridgeConfig($terminal),
        ]);
    }

    public function result(Request $request, string $uuid, TerminalPaymentService $payments): JsonResponse
    {
        $tx = TerminalTransaction::where('uuid', $uuid)->firstOrFail();
        $this->authorizeTerminal($request, $tx->terminal);
        abort_unless($tx->user_id === $request->user()->id, 403);

        $data = $request->validate([
            'status' => ['required', Rule::in(['approved', 'declined', 'cancelled', 'timeout', 'failed'])],
            'rrn' => ['nullable', 'required_if:status,approved', 'string', 'max:20'],
            'auth_code' => ['nullable', 'string', 'max:12'],
            'card_scheme' => ['nullable', 'string', 'max:20'],
            'masked_pan' => ['nullable', 'string', 'max:25'],
            'response_code' => ['nullable', 'string', 'max:10'],
            'message' => ['nullable', 'string', 'max:255'],
            'amount' => ['nullable', 'numeric'],
            'raw' => ['nullable', 'array'],
        ], ['rrn.required_if' => __('لم يرجع الجهاز رقم العملية (RRN).')]);

        if ($tx->status !== 'pending') {
            return $this->payload($tx); // إعادة إرسال النتيجة نفسها بعد انقطاع لا تكرر الحركة
        }
        if ($tx->created_at->lt(now()->subMinutes(self::TTL_MINUTES))) {
            $data = ['status' => 'timeout', 'message' => 'وصلت النتيجة بعد انتهاء مهلة العملية — راجع الجهاز وألغِ الخصم إن تم.', 'raw' => $data];
        } elseif ($data['status'] === 'approved' && isset($data['amount']) && abs((float) $data['amount'] - (float) $tx->amount) > 0.004) {
            // الجهاز خصم مبلغًا غير المطلوب: لا نسجلها مقبولة
            $data = ['status' => 'failed', 'message' => 'المبلغ المخصوم في الجهاز ('.$data['amount'].') يختلف عن المطلوب.', 'raw' => $data];
        }

        try {
            $tx = $payments->complete($tx, new TerminalResult(
                $data['status'],
                rrn: $data['rrn'] ?? null,
                authCode: $data['auth_code'] ?? null,
                cardScheme: isset($data['card_scheme']) ? strtolower($data['card_scheme']) : null,
                maskedPan: $data['masked_pan'] ?? null,
                responseCode: $data['response_code'] ?? null,
                message: $data['message'] ?? TerminalTransaction::STATUSES[$data['status']],
                raw: ($data['raw'] ?? []) + ['via' => 'browser'],
            ));
        } catch (InvalidArgumentException) {
            $tx->refresh();
        }

        return $this->payload($tx);
    }

    private function payload(TerminalTransaction $tx): JsonResponse
    {
        return response()->json([
            'uuid' => $tx->uuid,
            'status' => $tx->status,
            'approved' => $tx->status === 'approved',
            'rrn' => $tx->rrn,
            'auth_code' => $tx->auth_code,
            'message' => $tx->message,
        ]);
    }

    private function authorizeTerminal(Request $request, PaymentTerminal $terminal): void
    {
        $branchIds = Branch::where('establishment_id', $request->user()->establishment_id)->pluck('id');
        abort_unless($branchIds->contains($terminal->branch_id), 404);
    }
}
