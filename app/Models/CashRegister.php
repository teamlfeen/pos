<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class CashRegister extends Model
{
    use HasPublicId;

    /** صناديق المستخدم: صناديق فروعه، ومنها المسموحة له فقط إن رُبط بصناديق محددة */
    public function scopeForUser(Builder $query, User $user): Builder
    {
        $query->whereIn('branch_id', $user->branchIds());
        if ($ids = $user->allowedRegisterIds()) {
            $query->whereIn('id', $ids);
        }

        return $query;
    }

    use SoftDeletes;

    protected $guarded = ['id'];

    /** طرق الدفع التي يبدأ بها الصندوق (TAS-3280): المفتاح كما في نافذة الدفع بنقطة البيع */
    public const DEFAULT_PAYS = ['cash' => 'نقد', 'card' => 'شبكة', 'bank' => 'تحويل بنكي', 'wallet' => 'محفظة إلكترونية'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_channel' => 'boolean', 'is_locked' => 'boolean', 'auto_print' => 'boolean', 'locked_at' => 'datetime', 'print_settings' => 'array'];
    }

    public function locker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'locked_by');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** قالب طباعة الجهاز (لنوع طابعته)، وإلا الافتراضي للمنشأة */
    public function printTemplate(): BelongsTo
    {
        return $this->belongsTo(PrintTemplate::class);
    }

    /** قالب ملصقات الباركود لهذا الجهاز (LabelTemplates)، وnull = افتراضي المنشأة */
    public function labelTemplate(): BelongsTo
    {
        return $this->belongsTo(PrintTemplate::class, 'label_template_id');
    }

    /** نوع طباعة الجهاز: a4 أو 80 أو 58 */
    public function printFormat(): string
    {
        return ['a4' => 'a4', 'thermal58' => '58'][$this->printer_type] ?? '80';
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function cashAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'cash_account_id');
    }

    public function terminals(): HasMany
    {
        return $this->hasMany(PaymentTerminal::class);
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(RegisterSession::class);
    }

    public function openSession(): HasOne
    {
        return $this->hasOne(RegisterSession::class)->whereNull('closed_at')->latestOfMany();
    }

    /** صندوق القناة (TAS-3923) لا يظهر للتاجر: كل استعلام عن الصناديق يستثنيه، وعلاقات المستندات تصل إليه (CHANNEL) */
    public const CHANNEL = 'channel';

    protected static function booted(): void
    {
        static::addGlobalScope(self::CHANNEL, fn (Builder $q) => $q->where($q->qualifyColumn('is_channel'), false));
    }

    /**
     * صندوق قناة الفرع: تصدر عليه فواتير طلبات المتجر الإلكتروني والمنيو في فرع بلا محل، بلا وردية، ويُنشأ عند أول طلب.
     * نقده (نادر بلا محل) في نقدية الفرع.
     */
    public static function channel(Branch $branch): self
    {
        return self::withoutGlobalScope(self::CHANNEL)->where(['branch_id' => $branch->id, 'is_channel' => true])->first()
            ?? self::withoutGlobalScope(self::CHANNEL)->create([
                'branch_id' => $branch->id, 'is_channel' => true, 'is_active' => true, 'code' => 'CH', 'name' => 'البيع الإلكتروني',
                'location_id' => Location::where('branch_id', $branch->id)->orderBy('id')->value('id'),
                'cash_account_id' => FinancialAccount::where(['establishment_id' => $branch->establishment_id, 'branch_id' => $branch->id, 'type' => 'cash'])
                    ->whereNull('custodian_id')->orderBy('id')->value('id')
                    ?? FinancialAccount::create(['establishment_id' => $branch->establishment_id, 'branch_id' => $branch->id, 'type' => 'cash', 'name' => 'نقدية '.$branch->name])->id,
            ]);
    }

    /** صندوق فواتير الطلبات في فرع بلا محل (صندوق القناة)، وnull لفرع فيه محل فتصدر من صناديقه بوردية كما كانت */
    public static function forOrders(?Branch $branch): ?self
    {
        return $branch && ! $branch->hasChannel('shop') ? self::channel($branch) : null;
    }
}
