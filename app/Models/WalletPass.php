<?php

namespace App\Models;

use App\Jobs\RefreshWalletPass;
use App\Services\Cashback;
use App\Services\CustomerGoals;
use App\Services\DiscountCards;
use App\Services\GymMemberships;
use App\Services\Loyalty;
use App\Support\BranchBrand;
use App\Support\GiftCardArt;
use App\Support\StoreDomain;
use App\Wallet\CardDesign;
use App\Wallet\CustomerHub;
use App\Wallet\OrderPass;
use App\Wallet\Prepaid;
use App\Wallet\StaffPass;
use Carbon\CarbonInterface;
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

    public function discountCard(): BelongsTo
    {
        return $this->belongsTo(DiscountCard::class);
    }

    public function gymMembership(): BelongsTo
    {
        return $this->belongsTo(GymMembership::class);
    }

    public function restaurantOrder(): BelongsTo
    {
        return $this->belongsTo(RestaurantOrder::class);
    }

    public function tableRequest(): BelongsTo
    {
        return $this->belongsTo(TableRequest::class);
    }

    /** صاحب بطاقة الموظف (TAS-3938) */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function devices(): HasMany
    {
        return $this->hasMany(WalletDevice::class);
    }

    /** بطاقة المحفظة لبطاقة هدية أو عميل (تُنشأ أول مرة) */
    public static function for(GiftCard|Party|DiscountCard|GymMembership|RestaurantOrder|TableRequest|User $source): self
    {
        [$key, $kind] = match (true) {
            $source instanceof User => [['user_id' => $source->id], 'staff'], // بطاقة الموظف (TAS-3938)
            $source instanceof RestaurantOrder => [['restaurant_order_id' => $source->id], 'order'], // بطاقة الطلب بدل البيجر (TAS-3936)
            $source instanceof TableRequest => [['table_request_id' => $source->id], 'order'],
            $source instanceof GiftCard => [['gift_card_id' => $source->id], 'gift'],
            $source instanceof DiscountCard => [['discount_card_id' => $source->id], 'discount'],
            $source instanceof GymMembership => [['gym_membership_id' => $source->id], 'gym'],
            default => [['party_id' => $source->id], 'member'],
        };

        return static::firstOrCreate($key, [
            'establishment_id' => $source->establishment_id,
            'kind' => $kind,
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
        return match ($this->kind) {
            'gift' => StoreDomain::route('gift-cards.public', $this->giftCard->public_token, true, $this->establishment),
            'discount' => $this->discountCard->publicUrl(),
            'order' => OrderPass::url($this),
            'staff' => StaffPass::url($this->user),
            'gym' => GymMemberships::portalUrl($this->establishment) ?? StoreDomain::route('wallet.member', $this->serial, true, $this->establishment),
            default => StoreDomain::route('wallet.member', $this->serial, true, $this->establishment),
        };
    }

    /**
     * ألوان البطاقة: بطاقة العميل من تصميمها (TAS-2874)، وبطاقة الهدية من هوية المتجر (TAS-2864).
     *
     * @return array{bg: string, fg: string, label: string}
     */
    public function colors(): array
    {
        // ألوان القالب الذي اختاره التاجر لكل بطاقات المحفظة (العميل والهدية والخصم)، و«هوية المتجر» قالب منها (بلاغ حسن 11/12: اختار الأسود فظهرت بطاقة الهدية بلون المتجر)
        // بطاقة الموظف بتصميمها المستقل إن اختاره التاجر (TAS-3946)
        return $this->kind === 'staff' ? CardDesign::staffColors($this->establishment) : CardDesign::colors($this->establishment);
    }

    /** تصميم بطاقة العميل (null لبطاقة الهدية) */
    public function design(): ?array
    {
        return $this->kind === 'member' ? CardDesign::for($this->establishment) : null;
    }

    /** رقم نسخة التصميم لروابط الصور (الشعار والشريط والخلفية)، فتُجلب من جديد بعد أي تعديل بدل النسخة المخزّنة */
    public function designVersion(): string
    {
        $bb = ($d = $this->design()) ? BranchBrand::cardBranch($this->establishment, $d) : null;

        return substr(md5(json_encode([$d, $this->colors(), $this->establishment->settings['invoice']['logo'] ?? null, $bb?->brand, $this->logoPath(), $this->logoPlate()])), 0, 8);
    }

    /** شعار البطاقة الخاص بها إن رُفع (وإلا شعار المنشأة) */
    public function logoPath(): ?string
    {
        // بطاقة الموظف: شعارها المستقل، وإلا شعار بطاقة العميل، وإلا المنشأة (TAS-3946)
        if ($this->kind === 'staff') {
            $s = CardDesign::staff($this->establishment);

            return (! $s['follow'] ? $s['logo'] : null) ?? CardDesign::for($this->establishment)['logo'];
        }
        $d = $this->design();
        // وإلا شعار هوية الفرع المختار للبطاقة (TAS-2971)
        $bb = $d ? BranchBrand::cardBranch($this->establishment, $d) : null;

        return $d['logo'] ?? ($bb && BranchBrand::ownLogo($bb) ? BranchBrand::logoPath($bb) : null);
    }

    /** لوحة بيضاء خلف الشعار الملوّن على البطاقة الداكنة (TAS-3946): من تصميم بطاقة الموظف المستقل، وإلا من تصميم بطاقة العميل */
    public function logoPlate(): bool
    {
        $s = $this->kind === 'staff' ? CardDesign::staff($this->establishment) : null;

        return $s && ! $s['follow'] ? $s['logo_plate'] : CardDesign::for($this->establishment)['logo_plate'];
    }

    /**
     * محتوى البطاقة الموحّد للمنصتين.
     *
     * @return array{kind: string, title: string, store: string, holder: ?string, code: string, display_code: string, balance: ?float,
     *     points: ?int, points_value: ?float, expires: ?CarbonInterface, voided: bool, status: ?string, message: ?string,
     *     fields?: list<string>, tier?: ?string, credit?: ?float, order?: ?array, notify?: bool, links?: list<array>, footer?: ?string, entries?: array, brand?: ?string, strip_text?: ?string,
     *     barcode?: string, barcode_text?: ?string, contacts?: list<array>}
     */
    public function content(): array
    {
        $est = $this->establishment;
        if ($this->kind === 'order') {
            return OrderPass::content($this);
        }
        if ($this->kind === 'staff') {
            return StaffPass::content($this);
        }
        if ($this->kind === 'gift') {
            $card = $this->giftCard;

            return [
                'kind' => 'gift', 'title' => __(GiftCard::TYPES[$card->type] ?? 'بطاقة هدية'), 'store' => $est->brand_name ?: $est->name,
                'holder' => $card->recipient_name ?: $card->party?->name, 'code' => $card->code, 'display_code' => $card->displayCode(),
                'balance' => round((float) $card->balance, 2), 'points' => null, 'points_value' => null,
                'expires' => $card->expires_on, 'voided' => ! $card->usable(),
                'status' => $card->usable() ? null : __(GiftCard::STATUSES[$card->isExpired() ? 'expired' : $card->status] ?? ''),
                'message' => $card->message,
                'art' => GiftCardArt::of($card, $est), // رسم التصميم في الشريط (TAS-3283)
            ];
        }
        if ($this->kind === 'discount') {
            // بطاقة الخصم (TAS-2984): الرمز رقم البطاقة يمسحه الشريك، والخطة والحامل والصلاحية
            $card = $this->discountCard;
            $state = $card->state();

            return [
                'kind' => 'discount', 'title' => $card->plan->displayName(), 'store' => DiscountCards::title($est),
                'holder' => $card->holder_name ?: $card->party?->name, 'code' => $card->number, 'display_code' => $card->displayNumber(),
                'balance' => null, 'points' => null, 'points_value' => null,
                'expires' => $card->ends_on, 'voided' => $state === 'cancelled' || $state === 'expired',
                'status' => $state === 'active' ? null : __(DiscountCard::STATUSES[$state]), 'message' => null,
                'saved' => round((float) $card->saved_total, 2),
            ];
        }
        if ($this->kind === 'gym') {
            // عضوية النادي (TAS-3615): رقم العضوية يمسحه الاستقبال، والباقة والمشترك والنهاية والحالة
            $m = $this->gymMembership->loadMissing('plan', 'party');
            $state = $m->state();

            return [
                'kind' => 'gym', 'title' => trim(($m->plan->displayCategory() ? $m->plan->displayCategory().' — ' : '').$m->plan->displayName()), 'store' => $est->brand_name ?: $est->name,
                'holder' => $m->party?->name, 'code' => $m->number, 'display_code' => $m->number,
                'balance' => null, 'points' => null, 'points_value' => null,
                'expires' => $m->ends_on, 'voided' => in_array($state, ['cancelled', 'expired'], true),
                'status' => $state === 'active' ? null : __(GymMembership::STATES[$state]), 'message' => null,
                'left' => GymMembership::daysLabel($m->daysLeft()),
            ];
        }
        $party = $this->party()->withTrashed()->first();
        $loyalty = Loyalty::enabled($est) ? Loyalty::settings($est) : null;
        $d = CardDesign::for($est);
        $show = fn (string $f) => in_array($f, $d['fields'], true);
        $points = $loyalty ? (int) $party->loyalty_points : null;
        $pointsValue = $loyalty ? round($party->loyalty_points * $loyalty['point_value'], 2) : null;
        $tier = $show('tier') ? (Loyalty::tierFor($party, $est)['name'] ?? null) : null;
        // الرصيد المستحق للعميل (الرصيد الدائن فقط، فالمديونية لا تظهر على بطاقته)
        $credit = $show('balance') ? round(max(0, -(float) $party->balance), 2) : null;
        $store = ($bb = BranchBrand::cardBranch($est, $d)) ? BranchBrand::name($bb, $est, 'ar') : ($est->brand_name ?: $est->name);
        // مركز خدمة العميل (TAS-3364): آخر طلب وحالته، ورصيد بطاقات الهدية والقسائم، وروابط الخدمة
        $party->setRelation('establishment', $est);
        $order = $show('order') || $d['links'] ? CustomerHub::lastOrder($party) : null;
        $cards = $show('cards') || $d['links'] ? CustomerHub::cards($party) : collect();
        $cardsTotal = $show('cards') && $cards->isNotEmpty() ? round((float) $cards->sum('balance'), 2) : null;
        $orderText = $show('order') ? CustomerHub::orderText($order) : null;

        return [
            'kind' => 'member', 'title' => $d['title'] ?? __('بطاقة العميل'), 'store' => $store, 'holder' => $party->name,
            'code' => $party->code, 'display_code' => $party->code, 'balance' => null,
            'points' => $points, 'points_value' => $pointsValue,
            'expires' => null, 'voided' => $party->trashed(), 'status' => $party->trashed() ? __('موقوفة') : null, 'message' => null,
            // من التصميم (TAS-2874، TAS-2966): الحقول بأماكنها وتسمياتها، واسم العلامة، ونص الرمز، والتذييل وروابط التواصل
            'fields' => $d['fields'], 'tier' => $tier, 'credit' => $credit, 'footer' => $d['footer'],
            'entries' => CardDesign::entries($d, ['points' => $points, 'value' => $pointsValue, 'tier' => $tier, 'balance' => $credit, 'name' => $party->name, 'code' => $party->code,
                'order' => $orderText, 'cards' => $cardsTotal,
                'cashback' => $show('cashback') && Cashback::enabled($est) && (float) $party->cashback_balance > 0 ? round((float) $party->cashback_balance, 2) : null,
                'visits' => $show('visits') ? CustomerGoals::visitsText($party) : null]),
            'order' => $order ? ['number' => $order['number'], 'label' => $order['label'], 'status' => $order['status'], 'open' => $order['open'], 'url' => $order['url'], 'text' => CustomerHub::orderText($order)] : null,
            'notify' => $d['notify'],
            'links' => $d['links'] && ! $party->trashed() ? CustomerHub::links($party, $order, $cards) : [],
            'brand' => $d['brand'] ? ($d['brand_text'] ?? $store) : null,
            'strip_text' => $d['strip_text'],
            // أول بطاقة أختام فعّالة (TAS-3805): تُرسم أختامها في الشريط ووجه Poster
            'stamps' => $party->trashed() ? null : CustomerGoals::stampCard($party),
            'barcode' => $d['barcode'], 'barcode_text' => CardDesign::barcodeText($d, $party->code),
            'contacts' => CardDesign::contactLinks($d),
            // شحن الرصيد المدفوع مسبقًا (TAS-3372): يُظهر زر addToBalance في Apple Wallet
            'topup_url' => $party->trashed() || ! Prepaid::settings($est)['on'] ? null : Prepaid::topupUrl($est),
        ];
    }

    /**
     * رابط «أضف بطاقتك إلى المحفظة» للعميل (TAS-3364): من حسابه في المتجر، والفاتورة، ورابط الدفع بعد السداد.
     * null للعميل النقدي أو الموقوف، أو إن أوقف التاجر عرضها للعملاء. تُصدر البطاقة عند أول طلب للرابط.
     */
    public static function offerUrl(?Party $party): ?string
    {
        if (! $party || ! $party->is_customer || $party->trashed() || ! CardDesign::for($party->establishment)['offer']) {
            return null;
        }

        return static::for($party)->publicUrl();
    }

    /** تحديث البطاقة على الأجهزة بعد تغيّر مصدرها (بعد إتمام المعاملة) */
    public static function refreshFor(GiftCard|Party|DiscountCard|GymMembership|null $source, ?string $notice = null): void
    {
        if (! $source) {
            return;
        }
        $pass = static::where(match (true) {
            $source instanceof GiftCard => 'gift_card_id', $source instanceof DiscountCard => 'discount_card_id', $source instanceof GymMembership => 'gym_membership_id', default => 'party_id'
        }, $source->id)->first();
        if ($pass) {
            // رسالة شاشة القفل (Google) لبطاقة العميل حسب إعداد التاجر؛ وفي Apple تظهر من changeMessage الحقل المتغيّر
            $notice = $notice !== null && $pass->kind === 'member' && CardDesign::for($pass->establishment)['notify'] ? $notice : null;
            RefreshWalletPass::dispatch($pass->id, $notice)->afterCommit();
        }
    }
}
