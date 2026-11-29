<?php

namespace App\Services;

use App\Http\Controllers\CustomerJoinController;
use App\Models\CashRegister;
use App\Models\DisplayPairing;
use App\Models\Promotion;
use App\Models\User;
use App\Support\Barcode;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * شاشة العميل على جهاز آخر (جوال أو جهاز لوحي أو تلفاز بمتصفح):
 * 1) نقطة البيع تنشئ رمز ربط (QR برابط /d/{token}) صالحًا خمس دقائق.
 * 2) أول جهاز يفتح الرابط يأخذ رقمًا من 10 إلى 99 ومفتاحًا سريًا لرابط شاشته، ولا يأخذه جهاز آخر بعده.
 * 3) نقطة البيع تعرض ثلاثة أرقام أحدها الصحيح، والكاشير يختار ما يراه على الجهاز الآخر. الاختيار الخطأ يلغي الرمز.
 * 4) بعد الربط ترسل نقطة البيع حالة السلة إلى الخادم (push)، والشاشة تقرؤها (state) بالاستطلاع.
 */
class CustomerScreens
{
    public static function create(CashRegister $register, User $user): DisplayPairing
    {
        // رمز واحد مفتوح لكل صندوق: الرمز السابق الذي لم يكتمل يُلغى
        DisplayPairing::where('cash_register_id', $register->id)->whereIn('status', ['pending', 'scanned'])->update(['status' => 'revoked']);

        return DisplayPairing::create([
            'cash_register_id' => $register->id, 'created_by' => $user->id,
            'token' => Str::random(40), 'expires_at' => now()->addMinutes(DisplayPairing::TTL_MINUTES),
        ]);
    }

    /** الجهاز الآخر مسح الرمز: يأخذ الرقم والمفتاح مرة واحدة فقط (null إن سبقه جهاز أو انتهى الرمز) */
    public static function scan(string $token, ?string $device): ?DisplayPairing
    {
        return DB::transaction(function () use ($token, $device) {
            $p = DisplayPairing::where('token', $token)->lockForUpdate()->first();
            if (! $p || $p->status !== 'pending' || ! $p->isOpen()) {
                return null;
            }
            $code = random_int(10, 99);
            $choices = [$code];
            while (count($choices) < 3) {
                $n = random_int(10, 99);
                if (! in_array($n, $choices, true)) {
                    $choices[] = $n;
                }
            }
            shuffle($choices);
            $p->update(['status' => 'scanned', 'code' => $code, 'choices' => $choices, 'secret' => Str::random(48),
                'device' => $device ? Str::limit($device, 117) : null]);

            return $p;
        });
    }

    /** اختيار الكاشير: الرقم الصحيح يربط الشاشة، والخطأ يلغي الرمز (محاولة واحدة) */
    public static function confirm(DisplayPairing $p, int $code): DisplayPairing
    {
        // الاستثناء بعد المعاملة: إلغاء الرمز عند الخطأ يجب أن يُحفظ
        [$p, $error] = DB::transaction(function () use ($p, $code) {
            $p = DisplayPairing::lockForUpdate()->findOrFail($p->id);
            if ($p->status !== 'scanned' || ! $p->isOpen()) {
                return [$p, __('انتهت صلاحية رمز الربط. أنشئ رمزًا جديدًا.')];
            }
            if ($p->code !== $code) {
                $p->update(['status' => 'revoked']);

                return [$p, __('الرقم غير صحيح، فأُلغي الربط. أنشئ رمزًا جديدًا وامسحه من الجهاز الذي أمامك.')];
            }
            $p->update(['status' => 'paired', 'paired_at' => now(), 'last_seen_at' => now(), 'expires_at' => null]);

            return [$p, null];
        });
        if ($error) {
            throw ValidationException::withMessages(['code' => $error]);
        }

        return $p;
    }

    /** الشاشات المربوطة بالصندوق */
    public static function screens(CashRegister $register): Collection
    {
        return DisplayPairing::where('cash_register_id', $register->id)->where('status', 'paired')->orderByDesc('paired_at')->get();
    }

    public static function hasScreens(CashRegister $register): bool
    {
        return DisplayPairing::where('cash_register_id', $register->id)->where('status', 'paired')->exists();
    }

    /** آخر ما أرسلته نقطة البيع (السلة أو «شكرًا») بنسخة تتغير مع كل إرسال */
    public static function push(CashRegister $register, array $state): int
    {
        $v = (int) floor(microtime(true) * 1000);
        Cache::put(self::key($register->id), ['v' => $v, 'state' => $state], now()->addHours(12));

        return $v;
    }

    public static function state(int $registerId): ?array
    {
        return Cache::get(self::key($registerId));
    }

    /** الشاشة المربوطة تقرأ حالتها؛ آخر ظهور يُحدَّث مرة في الدقيقة على الأكثر */
    public static function seen(DisplayPairing $p): void
    {
        if (! $p->last_seen_at || $p->last_seen_at->lt(now()->subMinute())) {
            $p->forceFill(['last_seen_at' => now()])->saveQuietly();
        }
    }

    /** بيانات صفحة شاشة العميل (pos-display) لنفس الجهاز أو لجهاز مربوط */
    public static function viewData(CashRegister $register, string $host): array
    {
        $register->loadMissing('branch.establishment');
        $est = $register->branch->establishment;
        $promotions = Promotion::where('establishment_id', $est->id)->where('is_active', true)->whereNull('code')
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()))->get()
            ->filter(fn ($p) => ! $p->branch_ids || in_array((int) $register->branch_id, array_map('intval', $p->branch_ids), true))
            ->map(fn ($p) => ['name' => $p->name, 'summary' => $p->summary()])->take(6)->values();
        $join = CustomerJoinController::url($register);

        return ['register' => $register, 'establishment' => $est, 'promotions' => $promotions,
            'joinUrl' => $join, 'joinQr' => Barcode::qrDataUri($join, 220),
            // الرابط على localhost لا يفتح من جوال العميل: افتح الشاشة بعنوان الشبكة أو النطاق
            'joinLocal' => in_array($host, ['localhost', '127.0.0.1', '::1'], true),
            'loyaltyOn' => Loyalty::enabled($est), 'remote' => null];
    }

    private static function key(int $registerId): string
    {
        return 'customer-screen:'.$registerId;
    }
}
