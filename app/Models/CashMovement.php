<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** حركة داخل/طالع من الصندوق أو الحساب */
class CashMovement extends Model
{
    use HasPublicId;

    public const METHODS = ['cash' => 'نقد', 'card' => 'شبكة', 'transfer' => 'تحويل'];

    /** طرق سندات القبض والصرف (الشيك للسندات فقط — ما يدخل الدرج ولا نقطة البيع) */
    public const VOUCHER_METHODS = self::METHODS + ['cheque' => 'شيك'];

    /** طرق العرض في الوردية ولوحة التحكم والتقارير (BUG-5123): التحويل إلى حساب مدفوعات إلكترونية «دفع إلكتروني» لا «تحويل» */
    public const REPORT_METHODS = self::METHODS + ['online' => 'دفع إلكتروني'];

    /** حسابات الدفع الإلكتروني من StorePayments::account (بوابة المتجر والمنيو وروابط الدفع والحجوزات): system_key يبدأ بـ store */
    public static function isOnlineAccount(?string $systemKey): bool
    {
        return str_starts_with((string) $systemKey, 'store');
    }

    /** عمود طريقة العرض في استعلام مجمّع: $method عمود الطريقة، و$key عمود financial_accounts.system_key */
    public static function reportMethodSql(string $method, string $key): string
    {
        return "CASE WHEN {$method} = 'transfer' AND {$key} LIKE 'store%' THEN 'online' ELSE {$method} END";
    }

    public const CATEGORIES = [
        'sale' => 'مبيعات',
        'sale_return' => 'مرتجع مبيعات',
        'purchase' => 'مشتريات',
        'expense' => 'مصروف',
        'income' => 'دخل آخر',
        'deposit' => 'إيداع',
        'withdrawal' => 'سحب',
        'transfer' => 'تحويل بين حسابات',
        'customer_deposit' => 'عربون عميل',
        'customer_deposit_refund' => 'رد عربون عميل',
        'rental_security' => 'تأمين عقد إيجار',
        'rental_security_refund' => 'رد تأمين عقد إيجار',
        'prepaid_expense' => 'مصروف مدفوع مقدمًا',
        'customer_payment' => 'سند قبض من عميل',
        'supplier_payment' => 'سند صرف لمورد',
        'supplier_advance' => 'دفعة مقدمة لمورد',
        'supplier_advance_refund' => 'استرداد دفعة مقدمة من مورد',
        'advance' => 'سلفة موظف',
        'asset' => 'أصول ثابتة',
        'vat' => 'ضريبة القيمة المضافة (الهيئة)',
        'eos' => 'مخالصة نهاية خدمة',
        'cash_over_short' => 'عجز/زيادة الصندوق',
        'gift_card' => 'بيع/شحن بطاقة هدية',
        'gift_card_refund' => 'استرداد رصيد بطاقة هدية',
        'loyalty_cashout' => 'صرف نقاط إحالة نقدًا',
    ];

    /** أنواع المصروفات والدخل اليدوي (لتقرير الأقسام) */
    public const EXPENSE_TYPES = [
        'rent' => 'إيجار', 'salaries' => 'رواتب', 'utilities' => 'كهرباء وماء', 'maintenance' => 'صيانة',
        'transport' => 'نقل وتوصيل', 'marketing' => 'تسويق', 'hospitality' => 'ضيافة', 'supplies' => 'مستلزمات تشغيل',
        'government' => 'رسوم حكومية', 'other' => 'أخرى',
    ];

    public const INCOME_TYPES = ['service' => 'خدمات', 'commission' => 'عمولات', 'rent' => 'إيجار', 'other' => 'أخرى'];

    protected $guarded = ['id'];

    protected $hidden = ['voucher_token'];

    protected static function booted(): void
    {
        // القسم الافتراضي = قسم الصندوق
        static::creating(function (CashMovement $m) {
            if (! $m->department_id && $m->cash_register_id) {
                $m->department_id = CashRegister::whereKey($m->cash_register_id)->value('department_id');
            }
        });
        // رصيد الحساب يمشي مع كل حركة
        static::created(function (CashMovement $m) {
            FinancialAccount::whereKey($m->financial_account_id)->increment('balance', $m->signedAmount());
        });
    }

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'allocations' => 'array', 'cancelled_at' => 'datetime', 'details' => 'array'];
    }

    /** مرفقات الدفعة (إيصال التحويل، صورة الشيك…) — طرق الدفع TAS-2696 */
    public function attachments(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(PaymentAttachment::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function cashRegister(): BelongsTo
    {
        return $this->belongsTo(CashRegister::class)->withoutGlobalScope(CashRegister::CHANNEL);
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(RegisterSession::class, 'register_session_id');
    }

    public function financialAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class);
    }

    /** سند تسليم العهدة للصندوق (تحصيل نقدي ميداني تسلّم) */
    public function custodyTransfer(): BelongsTo
    {
        return $this->belongsTo(AccountTransfer::class, 'custody_transfer_id');
    }

    public function terminal(): BelongsTo
    {
        return $this->belongsTo(PaymentTerminal::class, 'payment_terminal_id');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    /** الحركة العكسية لسند ملغي */
    public function reversal(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(self::class, 'reversal_of_id');
    }

    /** الشيك المربوط بالسند */
    public function cheque(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Cheque::class);
    }

    public function methodLabel(): string
    {
        return __(self::VOUCHER_METHODS[$this->method] ?? $this->method);
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /** سند قبض/صرف لطرف (له رقم وطباعة)، مو حركته العكسية */
    public function isVoucher(): bool
    {
        return $this->voucher_number !== null;
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    public function voucherTitle(): string
    {
        return $this->direction === 'in' ? 'سند قبض' : 'سند صرف';
    }

    /** رابط السند العام (للعميل/المورد بدون دخول) */
    public function voucherPublicUrl(): ?string
    {
        return $this->voucher_token ? \App\Support\StoreDomain::route('vouchers.public', $this->voucher_token) : null;
    }

    /** السندات الفعّالة فقط (بدون الملغية وحركاتها العكسية) */
    public function scopeActive($q)
    {
        return $q->whereNull('cancelled_at')->whereNull('reversal_of_id');
    }

    public function signedAmount(): float
    {
        return $this->direction === 'in' ? (float) $this->amount : -(float) $this->amount;
    }
}
