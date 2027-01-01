<?php

namespace App\Platform;

use App\Models\Establishment;
use App\Models\OnlinePayment;
use App\Models\PlatformAdmin;
use App\Models\PlatformServicePackage;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Notifications\ServiceOrderUpdate;
use App\Payments\LfeenPayments\Payments as LfeenPayments;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * طلبات خدمات المنصة (TAS-3147): التاجر يملأ الطلب ثم يدفعه (App\Payments\Billing بغرض service)،
 * وفريق المنصة يبدأ التنفيذ ثم ينهيه أو يرفضه، والرفض بعد الدفع يسترد المبلغ كاملًا.
 */
class ServiceOrders
{
    /** ينشئ طلبًا بانتظار الدفع بنسخة من الباقة وقت الطلب */
    public static function create(Establishment $est, User $user, PlatformServicePackage $package, array $brief): ServiceOrder
    {
        return ServiceOrder::create([
            'establishment_id' => $est->id, 'platform_service_id' => $package->platform_service_id, 'platform_service_package_id' => $package->id,
            'package_name' => $package->name, 'price' => $package->price, 'quantity' => $package->quantity,
            'status' => 'awaiting_payment', 'brief' => array_filter($brief, fn ($v) => filled($v)), 'user_id' => $user->id,
        ]);
    }

    /** من Billing عند تأكيد الدفع (داخل معاملته): يدخل الطلب طابور فريق المنصة */
    public static function paid(OnlinePayment $p): void
    {
        $order = ServiceOrder::query()->lockForUpdate()->find($p->service_order_id);
        if ($order && in_array($order->status, ['awaiting_payment', 'cancelled'], true)) {
            $order->update(['status' => 'new', 'paid_at' => now()]);
        }
    }

    /** التاجر يلغي طلبًا لم يُدفع بعد */
    public static function cancel(ServiceOrder $order): bool
    {
        // بعد القفل: دفع تأكد في اللحظة نفسها يبقى طلبًا مدفوعًا ولا يُلغى (BUG-4339)
        $done = DB::transaction(function () use ($order) {
            $locked = ServiceOrder::query()->lockForUpdate()->find($order->id);
            if (! $locked || $locked->status !== 'awaiting_payment') {
                return false;
            }
            $locked->update(['status' => 'cancelled']);

            return true;
        });
        $order->refresh();

        return $done;
    }

    /**
     * قرار فريق المنصة: in_progress أو done أو rejected. الرفض بعد الدفع يسترد المبلغ: عبر لفين تلقائيًا،
     * وغيره (HyperPay) يُسجَّل للاسترداد اليدوي بمرجعه.
     *
     * @return string|null رسالة خطأ إن تعذّر
     */
    public static function decide(ServiceOrder $order, string $status, ?string $note, ?string $adminNote, ?string $refundReference, PlatformAdmin $admin): ?string
    {
        // قفل الطلب (BUG-4289): قراران متزامنان (نقرتان أو مديران) لا يستردان المبلغ مرتين، ولا يُقبل «تم» و«رفض» معًا
        [$error, $order, $was] = DB::transaction(function () use ($order, $status, $note, $adminNote, $refundReference, $admin) {
            $order = ServiceOrder::query()->lockForUpdate()->findOrFail($order->id);
            $was = $order->status;

            return [self::apply($order, $status, $note, $adminNote, $refundReference, $admin), $order, $was];
        });
        if (! $error && $was !== $status) {
            self::notify($order->fresh(['service', 'package']));
        }

        return $error;
    }

    private static function apply(ServiceOrder $order, string $status, ?string $note, ?string $adminNote, ?string $refundReference, PlatformAdmin $admin): ?string
    {
        if (! $order->isOpen() && ! ($order->status === 'rejected' && $order->refund_status === 'manual' && $status === 'rejected')) {
            return __('هذا الطلب مغلق.');
        }
        if ($status === 'rejected' && blank($note) && $order->status !== 'rejected') {
            return __('اكتب سبب الرفض ليصل إلى التاجر.');
        }
        $was = $order->status;
        $fields = ['status' => $status, 'result_note' => $note, 'admin_note' => $adminNote, 'platform_admin_id' => $admin->id];
        $fields += match ($status) {
            'in_progress' => ['started_at' => $order->started_at ?? now()],
            'done' => ['started_at' => $order->started_at ?? now(), 'finished_at' => now()],
            default => ['finished_at' => now()],
        };

        if ($status === 'rejected') {
            if ($was === 'rejected') { // تسجيل مرجع استرداد يدوي لاحقًا
                $order->update(['admin_note' => $adminNote, 'refund_reference' => $refundReference ?: $order->refund_reference,
                    'refund_status' => filled($refundReference) ? 'refunded' : 'manual', 'refunded_amount' => filled($refundReference) ? $order->price : 0]);
                self::syncPaymentRefund($order);

                return null;
            }
            $fields += self::refund($order, $refundReference);
        }
        $order->update($fields);
        self::syncPaymentRefund($order);

        return null;
    }

    /** الاسترداد اليدوي بمرجع يُسجَّل على الدفعة أيضًا، فتظهر فاتورتها «مستردة» ومعها إشعار دائن (TAS-3147) */
    private static function syncPaymentRefund(ServiceOrder $order): void
    {
        $p = $order->payment;
        if ($order->refund_status !== 'refunded' || ! $p || (float) $p->refunded_amount >= (float) $p->amount - 0.004) {
            return;
        }
        $p->update(['refunded_amount' => $p->amount, 'refunded_at' => $p->refunded_at ?? now()]);
    }

    /** يسترد المبلغ كاملًا من دفعة الطلب */
    private static function refund(ServiceOrder $order, ?string $reference): array
    {
        $p = $order->payment;
        if (! $p || (float) $p->amount <= 0) {
            return [];
        }
        if ($p->gateway === 'lfeen' && $p->gateway_id) {
            try {
                $r = app(LfeenPayments::class)->refund($p, (float) $p->amount, 'رفض طلب الخدمة '.$order->public_id, 'requested_by_customer');
                $p->update(['refunded_amount' => (float) $p->refunded_amount + ($r->status === 'succeeded' ? (float) $p->amount : 0), 'refunded_at' => $r->status === 'succeeded' ? now() : $p->refunded_at]);

                return ['refund_status' => $r->status === 'succeeded' ? 'refunded' : 'pending', 'refunded_amount' => $r->status === 'succeeded' ? $p->amount : 0, 'refund_reference' => Str::limit((string) $r->refund_id, 100, '')];
            } catch (\Throwable $e) {
                report($e);

                return ['refund_status' => 'manual', 'admin_note' => Str::limit(trim(__('تعذّر الاسترداد التلقائي: :e', ['e' => $e->getMessage()])), 1000, '')];
            }
        }

        if (in_array($p->provider, \App\Payments\Billing::BNPL, true)) { // تابي أو تمارا (TAS-3178)
            return app(\App\Payments\Billing::class)->refund($p, (float) $p->amount, 'رفض طلب الخدمة '.$order->public_id)
                ? ['refund_status' => 'refunded', 'refunded_amount' => $p->amount, 'refund_reference' => Str::limit((string) $p->gateway_id, 100, '')]
                : ['refund_status' => 'manual', 'admin_note' => __('تعذّر الاسترداد التلقائي من :provider.', ['provider' => __(\App\Payments\Bnpl::NAMES[$p->provider])])];
        }

        return filled($reference)
            ? ['refund_status' => 'refunded', 'refunded_amount' => $p->amount, 'refund_reference' => $reference]
            : ['refund_status' => 'manual'];
    }

    private static function notify(ServiceOrder $order): void
    {
        $owners = User::query()->where('establishment_id', $order->establishment_id)->where('role', 'owner')->where('is_active', true)->get();
        $owners->isNotEmpty() && rescue(fn () => Notification::send($owners, new ServiceOrderUpdate($order)));
    }

    /** أرقام لوحة المنصة: الطلبات المفتوحة وإيراد الخدمات */
    public static function summary(): array
    {
        $paid = ServiceOrder::query()->whereNotNull('paid_at');

        return [
            'new' => ServiceOrder::where('status', 'new')->count(),
            'in_progress' => ServiceOrder::where('status', 'in_progress')->count(),
            'revenue' => (float) (clone $paid)->sum('price') - (float) (clone $paid)->sum('refunded_amount'),
            'to_refund' => ServiceOrder::where('status', 'rejected')->where('refund_status', 'manual')->count(),
        ];
    }
}
