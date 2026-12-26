<?php

namespace App\Models;

use App\Payments\IbanVerification;
use App\Support\Iban;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * حساب التسوية للمدفوعات الإلكترونية (TAS-2953): حساب واحد لكل منشأة، تراجعه المنصة (pending → approved | rejected)
 * وتغييره يعيده إلى المراجعة. لا تُنشأ تسوية إلا لحساب معتمد. financial_account_id هو الحساب البنكي في دفاتر المنشأة.
 */
class StorePayoutAccount extends Model
{
    protected $guarded = ['id'];

    public const STATUSES = ['pending' => ['بانتظار مراجعة المنصة', 'badge-warn'], 'approved' => ['معتمد من المنصة', 'badge-good'], 'rejected' => ['مرفوض', 'badge-bad']];

    /** نتيجة التحقق من البنك (TAS-2960) → [للتاجر, للمراجع, الشارة] */
    public const VERIFY = [
        'verified' => ['تحقق البنك من أن الآيبان يخص المنشأة', 'تحقق البنك: الآيبان يخص رقم المنشأة', 'badge-good'],
        'unavailable' => ['لم يكتمل التحقق من البنك، وتراجع المنصة الشهادة', 'لم يُتحقق آليًا: خدمة التحقق لم تستجب', 'badge-warn'],
        'mismatch' => ['لم يؤكد البنك أن الآيبان يخص المنشأة', 'رفض البنك: الآيبان لا يخص رقم المنشأة', 'badge-bad'],
        // التحقق اليدوي بعد فشلين (TAS-3629)
        'manual_review' => ['قيد التحقق اليدوي من فريق المنصة', 'فشل التحقق الآلي مرتين: بانتظار التحقق اليدوي', 'badge-warn'],
        'manual' => ['وثّق فريق المنصة الآيبان يدويًا', 'موثّق يدويًا من فريق المنصة', 'badge-good'],
    ];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'reviewed_at' => 'datetime', 'verified_at' => 'datetime'];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function financialAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class);
    }

    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }

    /** الشهادة مرفقة وملفها موجود في التخزين: بلا ملف لا يظهر رابط يرد 404، ويُطلب من التاجر رفعها من جديد */
    public function hasCertificate(): bool
    {
        return $this->certificate_path && Storage::disk('local')->exists($this->certificate_path);
    }

    /** مسار الشهادة مسجّل لكن ملفها غير موجود */
    public function certificateMissing(): bool
    {
        return $this->certificate_path && ! $this->hasCertificate();
    }

    public function statusLabel(): string
    {
        return __(self::STATUSES[$this->status][0] ?? $this->status);
    }

    public function statusBadge(): string
    {
        return self::STATUSES[$this->status][1] ?? 'badge';
    }

    public function ibanFormatted(): string
    {
        return Iban::format($this->iban);
    }

    /** اسم صاحب الحساب يطابق اسم المنشأة بالعربية أو الإنجليزية (بلا فرق في المسافات وحالة الأحرف) — للمراجع */
    public function holderMatches(): bool
    {
        $norm = fn (?string $s) => mb_strtolower(preg_replace('/\s+/u', ' ', trim((string) $s)));
        $est = $this->establishment;

        return $est && in_array($norm($this->holder), array_filter([$norm($est->name), $norm($est->name_en)]), true);
    }

    /** نص نتيجة التحقق: $merchant للتاجر، وإلا للمراجع. بلا نتيجة = التحقق الآلي لم يُجرَ */
    public function verifyLabel(bool $merchant = true): string
    {
        return __(self::VERIFY[$this->verify_status][$merchant ? 0 : 1] ?? 'لم يُتحقق آليًا (التحقق غير مفعّل)');
    }

    /** الآيبان موثّق: بتأكيد البنك أو يدويًا من فريق المنصة */
    public function ibanTrusted(): bool
    {
        return in_array($this->verify_status, [IbanVerification::VERIFIED, IbanVerification::MANUAL], true);
    }

    /** طلب التحقق اليدوي المفتوح لهذا الآيبان (TAS-3629) */
    public function manualReview(): ?IbanManualReview
    {
        return IbanManualReview::query()->where('establishment_id', $this->establishment_id)->where('iban', $this->iban)->where('status', 'pending')->latest('id')->first();
    }

    public function verifyBadge(): string
    {
        return self::VERIFY[$this->verify_status][2] ?? 'badge';
    }

    /** اسم صاحب الحساب لدى البنك يطابق الاسم المكتوب أو اسم المنشأة (بعد توحيد الهمزات والتاء المربوطة وحذف «شركة/مؤسسة»…) */
    public function bankNameMatches(): ?bool
    {
        if (blank($this->verify_name)) {
            return null;
        }
        $bank = self::nameKey($this->verify_name);
        foreach (array_filter([$this->holder, $this->establishment?->name, $this->establishment?->name_en, $this->establishment?->legal_id_name]) as $name) {
            $k = self::nameKey($name);
            if ($k !== '' && ($k === $bank || (mb_strlen($k) >= 4 && mb_strlen($bank) >= 4 && (str_contains($bank, $k) || str_contains($k, $bank))))) {
                return true;
            }
        }

        return false;
    }

    private static function nameKey(string $s): string
    {
        $s = mb_strtolower($s);
        $s = preg_replace('/[\x{064B}-\x{0652}\x{0640}]/u', '', $s);
        $s = strtr($s, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ة' => 'ه', 'ى' => 'ي']);
        $s = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $s);
        $s = preg_replace('/(^|\s)(شركه|مؤسسه|موسسه|company|co|est|establishment|ltd|llc|for|trading|للتجاره|التجاريه)(?=\s|$)/u', ' ', $s);

        return trim(preg_replace('/\s+/u', ' ', $s));
    }
}
