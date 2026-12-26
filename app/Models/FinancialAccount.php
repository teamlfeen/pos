<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** حساب يستلم أو يصرف الفلوس: نقدية، بنك، محفظة */
class FinancialAccount extends Model
{
    use HasPublicId, SoftDeletes;

    /** network: مستحقات أجهزة الشبكة (مدى والبطاقات) حتى تسويتها، وbnpl: مستحقات تابي وتمارا وأمثالهما، وdelivery: مستحقات تطبيقات التوصيل حتى تسويتها (TAS-3065) */
    public const TYPES = ['cash' => 'نقدية', 'bank' => 'بنك', 'wallet' => 'محفظة', 'network' => 'شبكة', 'bnpl' => 'اشتر الآن وادفع لاحقًا', 'delivery' => 'تطبيقات التوصيل'];

    /** مزودو «اشتر الآن وادفع لاحقًا» المقترحون */
    public const BNPL_PROVIDERS = ['تابي', 'تمارا'];

    /** حسابات النظام الوسيطة للشيكات (تنشأ تلقائيًا، ما تنختار في الدفع ولا التحويل اليدوي) */
    public const CHEQUE_TYPES = ['cheque_in' => 'شيكات تحت التحصيل', 'cheque_out' => 'شيكات صادرة'];

    public const LABELS = self::TYPES + self::CHEQUE_TYPES;

    /** حسابات التحويل (بنك ومحفظة، واشتر الآن وادفع لاحقًا يُختار عند البيع به) */
    public const TRANSFER_TYPES = ['bank', 'wallet', 'bnpl', 'delivery'];

    protected $guarded = ['id'];

    /** روابط الصفحات بالرقم كما كانت، وpublic_id للواجهة البرمجية العامة (TAS-3371) */
    public function getRouteKeyName(): string
    {
        return 'id';
    }

    protected static function booted(): void
    {
        static::saved(fn (self $a) => PaymentTerminal::ensureManualFor($a));
    }

    protected function casts(): array
    {
        return ['balance' => 'decimal:2', 'is_active' => 'boolean', 'all_branches' => 'boolean', 'requirements' => 'array'];
    }

    /** حساب الشيكات الوسيط للمنشأة (مستلمة in / صادرة out) */
    public static function chequeAccount(int $establishmentId, string $direction): self
    {
        $type = $direction === 'in' ? 'cheque_in' : 'cheque_out';

        return self::firstOrCreate(['establishment_id' => $establishmentId, 'type' => $type], ['name' => self::CHEQUE_TYPES[$type], 'is_active' => true]);
    }

    /** الحسابات اللي تنختار للدفع والقبض (بدون حسابات الشيكات الوسيطة) */
    public function scopeSelectable($q)
    {
        return $q->whereNotIn('type', array_keys(self::CHEQUE_TYPES));
    }

    /** حسابات فروع معيّنة: بلا فرع، أو متاحة لكل الفروع، أو مرتبطة بأحد هذه الفروع */
    public function scopeForBranches($q, iterable $branchIds)
    {
        return $q->where(fn ($w) => $w->whereNull('branch_id')->orWhere('all_branches', true)->orWhereIn('branch_id', collect($branchIds)->all()));
    }

    /** الحسابات التي يراها المستخدم: المالك كلها، والباقي حسابات فروعه والمشتركة */
    public function scopeVisibleTo($q, User $user)
    {
        return $user->isOwner() ? $q : $q->forBranches($user->branchIds());
    }

    /** نطاق الحساب للعرض: خاص بفرع، أو فرع ومتاح للكل، أو للمنشأة كلها */
    public function branchScopeLabel(): string
    {
        if (! $this->branch) {
            return __('كل الفروع');
        }

        return $this->all_branches ? __(':branch · مشترك مع كل الفروع', ['branch' => $this->branch->name]) : $this->branch->name;
    }

    public function isCheque(): bool
    {
        return isset(self::CHEQUE_TYPES[$this->type]);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** حساب عهدة باسم موظف (مندوب التوصيل) */
    public function custodian(): BelongsTo
    {
        return $this->belongsTo(User::class, 'custodian_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(CashMovement::class);
    }
}
