<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** مؤثر أو مسوّق بالعمولة (TAS-2848): كود خصم من العروض، ورابط تتبع ‎?ref=، وعمولة نسبة من الصافي أو مبلغ لكل طلب */
class Influencer extends Model
{
    use HasPublicId;

    public const COMMISSION = ['percent' => 'نسبة من صافي المبيعات', 'fixed' => 'مبلغ ثابت لكل طلب'];

    public const PLATFORMS = ['instagram' => 'Instagram', 'snapchat' => 'Snapchat', 'tiktok' => 'TikTok', 'x' => 'X', 'youtube' => 'YouTube'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['accounts' => 'array', 'commission_value' => 'float', 'is_active' => 'boolean'];
    }

    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class);
    }

    public function campaigns(): HasMany
    {
        return $this->hasMany(InfluencerCampaign::class)->orderByDesc('starts_on');
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(InfluencerPayout::class)->orderByDesc('paid_on')->orderByDesc('id');
    }

    /** وصف العمولة للعرض */
    public function commissionLabel(): string
    {
        return $this->commission_type === 'fixed'
            ? __(':amount لكل طلب', ['amount' => number_format($this->commission_value, 2)])
            : __(':pct% من صافي المبيعات', ['pct' => rtrim(rtrim(number_format($this->commission_value, 2, '.', ''), '0'), '.')]);
    }
}
