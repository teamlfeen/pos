<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Models\Concerns\HasPublicId;
use App\Services\Loyalty;
use App\Support\StoreDomain;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/** عميل أو مورد (فرد أو شركة) */
class Party extends Model
{
    use HasPublicId, SoftDeletes;

    public const KINDS = ['individual' => 'فرد', 'company' => 'شركة'];

    public const GENDERS = ['male' => 'ذكر', 'female' => 'أنثى'];

    /** كل عميل/مورد له رمز يولّده النظام عند إضافته من أي مكان (النافذة، والإضافة السريعة، والمتجر، والاستيراد) */
    protected static function booted(): void
    {
        static::creating(function (Party $p) {
            if (blank($p->code)) {
                $p->code = static::nextCode((int) $p->establishment_id, $p->is_supplier && ! $p->is_customer ? 'S-' : 'C-');
            }
        });
        // آيبان وصل من الاستيراد أو الـ API يصير طريقة دفع «تحويل بنكي» (طرق الدفع تُدار من صفحة الطرف)
        static::saved(function (Party $p) {
            if ($p->wasChanged('iban') || $p->wasRecentlyCreated) {
                if ($p->iban && ! $p->paymentMethods()->where('iban', $p->iban)->exists()) {
                    $p->paymentMethods()->create(['type' => 'bank', 'provider' => PartyPaymentMethod::bankFromIban($p->iban), 'account_name' => $p->name, 'iban' => $p->iban, 'is_default' => ! $p->paymentMethods()->where('is_default', true)->exists()]);
                }
            }
        });
        // بطاقة ولاء لكل عميل يُضاف (من النافذة، ونقطة البيع، والاستيراد، و/join، والمتجر) ما دام برنامج الولاء مفعّلًا
        static::saved(function (Party $p) {
            if ($p->is_customer && ($p->wasRecentlyCreated || $p->wasChanged('is_customer')) && $p->establishment && Loyalty::enabled($p->establishment)) {
                WalletPass::for($p);
            }
        });
    }

    /** الرمز التالي (C-0001 / S-0001): يبدأ من العدد + 1 ويتخطى أي رمز مستخدم (ولو لطرف محذوف، أو بالإدخال اليدوي) */
    public static function nextCode(int $estId, string $prefix): string
    {
        // المحذوف حذفًا ناعمًا يبقى برمزه في الجدول (والرمز فريد في المنشأة)، فيُحسب ولا يُعاد استعماله
        $n = static::withTrashed()->where('establishment_id', $estId)->where('code', 'like', $prefix.'%')->count() + 1;
        do {
            $code = $prefix.str_pad((string) $n++, 4, '0', STR_PAD_LEFT);
        } while (static::withTrashed()->where('establishment_id', $estId)->where('code', $code)->exists());

        return $code;
    }

    protected $guarded = ['id'];

    protected $hidden = ['statement_token'];

    protected function casts(): array
    {
        return [
            'is_customer' => 'boolean',
            'is_supplier' => 'boolean',
            'is_lead' => 'boolean',
            'address' => 'array',
            'custom_fields' => 'array',
            'identity' => 'array',
            'marketing_opt_in_at' => 'datetime',
            'referred_at' => 'datetime',
            'credit_limit' => 'decimal:2',
            'payment_terms_days' => 'integer',
            'balance' => 'decimal:2',
            'opening_balance' => 'decimal:2',
            'opening_balance_on' => DateOnly::class,
            'birth_date' => DateOnly::class,
        ];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    /** الفرع المتاح لعضو النادي (TAS-3620) */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** صورة وجه العضو للمطابقة عند الاستقبال: ملف خاص لا يُعرض إلا لموظف المنشأة */
    public function photoUrl(): ?string
    {
        return $this->photo ? route('parties.photo', [$this, 'v' => substr(md5($this->photo), 0, 8)]) : null;
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(CustomerGroup::class, 'customer_group_id');
    }

    public function priceList(): BelongsTo
    {
        return $this->belongsTo(PriceList::class);
    }

    /** قائمة أسعار العميل: الخاصة به، وإلا قائمة مجموعته */
    public function priceListId(): ?int
    {
        return $this->price_list_id ?: ($this->customer_group_id ? CustomerGroup::whereKey($this->customer_group_id)->value('price_list_id') : null);
    }

    /** رابط كشف الحساب العام، أو null لو ما انشارك */
    public function statementUrl(): ?string
    {
        return $this->statement_token ? StoreDomain::route('parties.public-statement', $this->statement_token) : null;
    }

    /** ينشئ رابط الكشف (أو يبدّله برمز جديد فيبطل القديم) */
    public function issueStatementToken(): string
    {
        $this->forceFill(['statement_token' => Str::random(40)])->save();

        return $this->statementUrl();
    }

    /** طرق الدفع (تحويل بنكي، محفظة، شيك…)، الافتراضية أولًا */
    public function paymentMethods(): HasMany
    {
        return $this->hasMany(PartyPaymentMethod::class)->orderByDesc('is_default')->orderBy('id');
    }

    /** عناوين التوصيل (عميل) والفروع (مورد)، الافتراضي أولًا */
    /** الملف الطبي (TAS-2979) */
    public function patientProfile(): HasOne
    {
        return $this->hasOne(PatientProfile::class);
    }

    /** الطرف حساب شركة تأمين طبي */
    public function insuranceCompany(): HasOne
    {
        return $this->hasOne(InsuranceCompany::class);
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(PartyAddress::class)->orderByDesc('is_default')->orderBy('label');
    }

    public function deliveryAddresses(): HasMany
    {
        return $this->addresses()->where('kind', 'address');
    }

    public function branches(): HasMany
    {
        return $this->addresses()->where('kind', 'branch');
    }

    /** قيم نافذة التعديل (customer|supplier): البيانات + العنوان الوطني + العنوان/الفرع الافتراضي */
    public function formValues(string $role): array
    {
        $kind = $role === 'supplier' ? 'branch' : 'address';
        $main = $this->addresses->where('kind', $kind)->firstWhere('is_default', true);

        $o = (float) $this->opening_balance;

        return ['opening_amount' => $o ? abs($o) : null, 'opening_side' => $o < 0 ? 'credit' : 'debit', 'opening_balance_on' => $this->opening_balance_on?->toDateString(), 'birth_date' => $this->birth_date?->toDateString(),
            'nationality' => $this->identity['nationality'] ?? null, 'branch_id' => $this->branch_id, 'is_lead' => (int) $this->is_lead]
            + $this->only(['national_id', 'gender', 'kind', 'code', 'legacy_code', 'name', 'phone', 'email', 'vat_number', 'cr_number', 'iban', 'credit_limit', 'payment_terms_days', 'notes', 'customer_group_id', 'price_list_id', $role === 'supplier' ? 'is_customer' : 'is_supplier'])
            + collect($this->address ?? [])->mapWithKeys(fn ($v, $k) => ["address[$k]" => $v])->all()
            + collect($main?->only(PartyAddress::FIELDS) ?? [])->mapWithKeys(fn ($v, $k) => ["primary[$k]" => $v])->all()
            + CustomField::formValues(CustomField::for($this->establishment_id, $role === 'supplier' ? 'supplier' : 'customer'), $this->custom_fields);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class);
    }
}
