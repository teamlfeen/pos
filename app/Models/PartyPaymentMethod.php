<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** طريقة دفع للعميل أو المورد: الحقول حسب النوع، والبنك يتطلب الآيبان */
class PartyPaymentMethod extends Model
{
    use HasPublicId;

    public const TYPES = ['bank' => 'تحويل بنكي', 'wallet' => 'محفظة إلكترونية', 'cheque' => 'شيك', 'cash' => 'نقدًا', 'card' => 'بطاقة / شبكة'];

    public const FIELDS = ['type', 'provider', 'account_name', 'iban', 'account_number', 'notes'];

    /** الحقول التي يستخدمها كل نوع (وما سواها يُفرَّغ عند الحفظ) */
    public const TYPE_FIELDS = [
        'bank' => ['provider', 'account_name', 'iban', 'account_number'],
        'wallet' => ['provider', 'account_name', 'account_number'],
        'cheque' => ['account_name'],
        'cash' => [],
        'card' => [],
    ];

    /** رمز البنك في الآيبان السعودي (الخانتان 5 و6) */
    public const SA_BANKS = [
        '05' => 'مصرف الإنماء', '10' => 'البنك الأهلي السعودي', '15' => 'بنك البلاد', '20' => 'بنك الرياض', '30' => 'البنك العربي الوطني',
        '45' => 'البنك السعودي الأول', '55' => 'البنك السعودي الفرنسي', '60' => 'بنك الجزيرة', '65' => 'البنك السعودي للاستثمار', '80' => 'مصرف الراجحي',
    ];

    public static function bankFromIban(?string $iban): ?string
    {
        return $iban && preg_match('/^SA\d{2}(\d{2})/', $iban, $m) ? (self::SA_BANKS[$m[1]] ?? null) : null;
    }

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function typeLabel(): string
    {
        return __(self::TYPES[$this->type] ?? $this->type);
    }

    /** سطر مختصر: البنك · الآيبان (مقسّمًا) · رقم الحساب */
    public function line(): string
    {
        return collect([
            $this->provider,
            $this->iban ? trim(chunk_split($this->iban, 4, ' ')) : null,
            $this->account_number,
        ])->filter()->implode(' · ');
    }
}
