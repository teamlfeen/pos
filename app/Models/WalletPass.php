<?php

namespace App\Models;

use App\Services\Loyalty;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * بطاقة في Apple Wallet أو Google Wallet لبطاقة هدية (gift) أو لعميل (member: رمزه ونقاط الولاء).
 * محتواها يُقرأ من مصدرها وقت الطلب (content)، وupdated_at يتغير مع كل حركة رصيد فتُحدَّث البطاقة على الأجهزة.
 */
class WalletPass extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['auth_token'];

    protected function casts(): array
    {
        return ['google_issued_at' => 'datetime'];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function giftCard(): BelongsTo
    {
        return $this->belongsTo(GiftCard::class);
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function devices(): HasMany
    {
        return $this->hasMany(WalletDevice::class);
    }

    /** بطاقة المحفظة لبطاقة هدية أو عميل (تُنشأ أول مرة) */
    public static function for(GiftCard|Party $source): self
    {
        $key = $source instanceof GiftCard ? ['gift_card_id' => $source->id] : ['party_id' => $source->id];

        return static::firstOrCreate($key, [
            'establishment_id' => $source->establishment_id,
            'kind' => $source instanceof GiftCard ? 'gift' : 'member',
            'serial' => Str::random(32),
            'auth_token' => Str::random(40),
        ]);
    }

    /** عند تفعيل برنامج الولاء: بطاقة لكل عميل حالي ليس له بطاقة (دفعات، بلا أحداث نموذج) — يُرجع عدد ما أُنشئ */
    public static function issueMembers(int $establishmentId): int
    {
        $n = 0;
        Party::where('establishment_id', $establishmentId)->where('is_customer', true)
            ->whereNotIn('id', static::where('establishment_id', $establishmentId)->whereNotNull('party_id')->select('party_id'))
            ->select('id')->chunkById(500, function ($parties) use ($establishmentId, &$n) {
                $now = now();
                static::insert($parties->map(fn ($p) => ['establishment_id' => $establishmentId, 'party_id' => $p->id, 'kind' => 'member',
                    'serial' => Str::random(32), 'auth_token' => Str::random(40), 'created_at' => $now, 'updated_at' => $now])->all());
                $n += $parties->count();
            });

        return $n;
    }

    /** الرابط العام: صفحة بطاقة الهدية الموجودة، أو صفحة بطاقة العميل */
    public function publicUrl(): string
    {
        return $this->kind === 'gift' ? \App\Support\StoreDomain::route('gift-cards.public', $this->giftCard->public_token, true, $this->establishment) : \App\Support\StoreDomain::route('wallet.member', $this->serial, true, $this->establishment);
    }

    /**
     * ألوان البطاقة من هوية المتجر (TAS-2864): الخلفية = اللون الأساسي (الفاتح) إن كان داكنًا يُقرأ عليه الأبيض،
     * وإلا الأسود كما كانت (فالشعار مهيأ لخلفية داكنة)، والتسميات بالثانوي إن كان مقروءًا عليها.
     *
     * @return array{bg: string, fg: string, label: string}
     */
    public function colors(): array
    {
        $T = \App\Support\CustomTheme::class;
        $r = $T::resolve($T::settingsFor($this->establishment, 'store')['light'], 'light');
        $bg = $T::contrast($r['primary'], '#ffffff') >= 4.5 ? $r['primary'] : '#09090b';
        // بلا هوية مخصصة تبقى التسميات رمادية كما كانت
        $label = $r['secondary'] !== $T::DEFAULTS['light']['secondary'] && $T::contrast($r['secondary'], $bg) >= 3 ? $r['secondary'] : ($bg === '#09090b' ? '#a1a1aa' : $T::mix($bg, '#ffffff', 0.62));

        return ['bg' => $bg, 'fg' => '#ffffff', 'label' => $label];
    }

    /**
     * محتوى البطاقة الموحّد للمنصتين.
     *
     * @return array{kind: string, title: string, store: string, holder: ?string, code: string, display_code: string, balance: ?float,
     *     points: ?int, points_value: ?float, expires: ?\Carbon\CarbonInterface, voided: bool, status: ?string, message: ?string}
     */
    public function content(): array
    {
        $est = $this->establishment;
        if ($this->kind === 'gift') {
            $card = $this->giftCard;

            return [
                'kind' => 'gift', 'title' => __(GiftCard::TYPES[$card->type] ?? 'بطاقة هدية'), 'store' => $est->brand_name ?: $est->name,
                'holder' => $card->recipient_name ?: $card->party?->name, 'code' => $card->code, 'display_code' => $card->displayCode(),
                'balance' => round((float) $card->balance, 2), 'points' => null, 'points_value' => null,
                'expires' => $card->expires_on, 'voided' => ! $card->usable(),
                'status' => $card->usable() ? null : __(GiftCard::STATUSES[$card->isExpired() ? 'expired' : $card->status] ?? ''),
                'message' => $card->message,
            ];
        }
        $party = $this->party()->withTrashed()->first();
        $loyalty = Loyalty::enabled($est) ? Loyalty::settings($est) : null;

        return [
            'kind' => 'member', 'title' => __('بطاقة العميل'), 'store' => $est->brand_name ?: $est->name, 'holder' => $party->name,
            'code' => $party->code, 'display_code' => $party->code, 'balance' => null,
            'points' => $loyalty ? (int) $party->loyalty_points : null,
            'points_value' => $loyalty ? round($party->loyalty_points * $loyalty['point_value'], 2) : null,
            'expires' => null, 'voided' => $party->trashed(), 'status' => $party->trashed() ? __('موقوفة') : null, 'message' => null,
        ];
    }

    /** تحديث البطاقة على الأجهزة بعد تغيّر مصدرها (بعد إتمام المعاملة) */
    public static function refreshFor(GiftCard|Party|null $source): void
    {
        if (! $source) {
            return;
        }
        $pass = static::where($source instanceof GiftCard ? 'gift_card_id' : 'party_id', $source->id)->first();
        if ($pass) {
            \App\Jobs\RefreshWalletPass::dispatch($pass->id)->afterCommit();
        }
    }
}
