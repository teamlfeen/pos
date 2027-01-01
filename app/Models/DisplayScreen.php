<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** شاشة عرض إعلانية في الفرع (TAS-3379): رابط عام سري /tv/{token} وقائمة شرائح (App\Services\DisplayScreens) */
class DisplayScreen extends Model
{
    use HasPublicId;

    public const ORIENTATIONS = ['landscape' => 'أفقي', 'portrait' => 'عمودي'];

    public const LANGS = ['ar' => 'العربية', 'en' => 'الإنجليزية', 'both' => 'العربية والإنجليزية معًا'];

    public const THEMES = ['dark' => 'داكن', 'light' => 'فاتح'];

    /** نوع الشاشة (TAS-3939): عرض فقط، أو لمس فيه زر «تصفح القائمة» للزبون */
    public const MODES = ['display' => 'عرض فقط', 'touch' => 'لمس: يتصفح الزبون الأصناف'];

    /** يُعد متصلًا إن اتصل خلال هذه الثواني (الشاشة تسأل الخادم كل 5 ثوانٍ، وتُسجَّل كل 20) */
    public const ONLINE_SECONDS = 60;

    /** مدة ظهور اسم الشاشة عليها بعد «تعريف الشاشة» */
    public const IDENTIFY_SECONDS = 15;

    protected $guarded = ['id'];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return ['hide_out_of_stock' => 'boolean', 'show_header' => 'boolean', 'is_active' => 'boolean', 'last_seen_at' => 'datetime', 'identify_until' => 'datetime'];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function slides(): HasMany
    {
        return $this->hasMany(DisplaySlide::class)->orderBy('sort')->orderBy('id');
    }

    public function isOnline(): bool
    {
        return $this->last_seen_at?->gt(now()->subSeconds(self::ONLINE_SECONDS)) ?? false;
    }

    public function url(): string
    {
        return route('display.screen', $this->token);
    }
}
