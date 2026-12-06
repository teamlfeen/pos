<?php

namespace App\Platform;

use App\Models\Activity;
use App\Models\Establishment;
use App\Models\PlatformAdmin;
use App\Models\PlatformSetting;
use App\Models\SectorRequest;
use App\Models\User;
use App\Notifications\PlatformEvent;
use App\Notifications\SectorDecision;
use App\Support\ActivityCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * فئات النشاط المسموحة لكل منشأة (TAS-2972). الفئة = قطاع من دليل الأنشطة (ActivityCatalog::SECTORS).
 * المنصة تفتح المنشأة (كل الفئات) أو تقفلها على فئات حسب السجل التجاري، ويُسجَّل من غيّر ومتى.
 * establishments.activity_access = {locked, sectors[], log[]}، وnull = مفتوحة (المنشآت القديمة).
 * المنشأة الجديدة تأخذ إعداد المنصة الافتراضي (activity_access) عند إنشائها، وفئة نشاطها المختار مسموحة دائمًا.
 * المقفل لا يمس الموجود: النشاط الحالي يبقى ويُعدَّل اسمه، لكن لا يُضاف نشاط ولا يُغيَّر نوع إلى فئة غير مسموحة.
 */
class ActivityAccess
{
    public const SETTING = 'activity_access';

    /**
     * إعداد المنصة: locked وفئات إضافية مسموحة دائمًا مع فئة نشاط المنشأة الجديدة،
     * وfreeze (TAS-3141، مفعّل افتراضيًا) = تغيير النشاط بعد إنشاء المنشأة بطلب تقبله المنصة فقط (ActivityChanges)
     */
    public static function defaults(): array
    {
        $s = PlatformSetting::get(self::SETTING);

        return ['locked' => (bool) ($s['locked'] ?? false), 'sectors' => self::clean($s['sectors'] ?? []), 'freeze' => (bool) ($s['freeze'] ?? true)];
    }

    public static function saveDefaults(bool $locked, array $sectors, ?bool $freeze = null): void
    {
        PlatformSetting::put(self::SETTING, ['locked' => $locked, 'sectors' => self::clean($sectors), 'freeze' => $freeze ?? self::defaults()['freeze']]);
    }

    /** نشاط المنشأة مقفل على التاجر (TAS-3141): لا إضافة ولا تغيير نوع ولا إيقاف إلا بطلب */
    public static function frozen(Establishment $est): bool
    {
        return self::defaults()['freeze'];
    }

    public static function assertNotFrozen(Establishment $est, string $field = 'kind'): void
    {
        if (self::frozen($est)) {
            throw ValidationException::withMessages([$field => self::frozenMessage()]);
        }
    }

    public static function frozenMessage(): string
    {
        return __('نشاط المنشأة لا يتغير إلا بطلب تراجعه المنصة. استخدم «طلب إضافة نشاط» أو «طلب تغيير» من «بيانات المنشأة ← النشاط».');
    }

    /** يطبّق الإعداد الافتراضي على منشأة جديدة (من التسجيل أو لوحة المنصة) */
    public static function provision(Establishment $est, ?string $kind, string $by = ''): void
    {
        $d = self::defaults();
        if (! $d['locked']) {
            return;
        }
        $sectors = self::clean([...$d['sectors'], ActivityCatalog::sectorOf($kind)]);
        self::write($est, true, $sectors, $by ?: __('الإعداد الافتراضي للمنصة'), __('منشأة جديدة قبل التوثيق'));
    }

    public static function locked(Establishment $est): bool
    {
        return (bool) ($est->activity_access['locked'] ?? false);
    }

    /** الفئات المسموحة (كل الفئات للمفتوحة) */
    public static function sectors(Establishment $est): array
    {
        return self::locked($est) ? self::clean($est->activity_access['sectors'] ?? []) : array_keys(ActivityCatalog::SECTORS);
    }

    public static function allowsSector(Establishment $est, ?string $sector): bool
    {
        return $sector !== null && in_array($sector, self::sectors($est), true);
    }

    public static function allowsKind(Establishment $est, ?string $kind): bool
    {
        return self::allowsSector($est, ActivityCatalog::sectorOf($kind));
    }

    /** طريقة البيع (التجزئة أو المطاعم) مسموحة لو فيها فئة واحدة مسموحة على الأقل */
    public static function allowsMode(Establishment $est, string $mode): bool
    {
        return collect(ActivityCatalog::sectors($mode))->keys()->intersect(self::sectors($est))->isNotEmpty();
    }

    /** الفئات المقفلة: [sector => label] */
    public static function lockedSectors(Establishment $est, ?string $mode = null): array
    {
        $allowed = self::sectors($est);

        return collect(ActivityCatalog::sectors($mode))->reject(fn ($s, $k) => in_array($k, $allowed, true))->map(fn ($s) => $s['label'])->all();
    }

    /** التحقق في الخادم: نوع نشاط جديد أو مغيَّر ($current = النوع المحفوظ، يبقى مقبولًا ولو قُفلت فئته) */
    public static function assertKind(Establishment $est, ?string $kind, ?string $current = null, string $field = 'kind'): void
    {
        if ($kind === null || $kind === $current || self::allowsKind($est, $kind)) {
            return;
        }
        throw ValidationException::withMessages([$field => self::lockedMessage(ActivityCatalog::sectorOf($kind))]);
    }

    public static function assertMode(Establishment $est, string $mode, string $field = 'mode'): void
    {
        if (! self::allowsMode($est, $mode)) {
            throw ValidationException::withMessages([$field => __('فئة «:name» غير مسموحة لمنشأتك حسب سجلها التجاري. اطلب فتحها من المنصة.', ['name' => __(Activity::MODES[$mode] ?? $mode)])]);
        }
    }

    public static function lockedMessage(?string $sector): string
    {
        return __('فئة «:name» غير مسموحة لمنشأتك حسب سجلها التجاري. اطلب فتحها من المنصة من «بيانات المنشأة ← النشاط».', ['name' => __(ActivityCatalog::SECTORS[$sector]['label'] ?? '')]);
    }

    /** ضبط المنصة: القفل أو الفتح والفئات المسموحة، مع سطر في السجل */
    public static function set(Establishment $est, bool $locked, array $sectors, string $by, ?string $note = null): void
    {
        $sectors = self::clean($sectors);
        if ($locked && ! $sectors) {
            throw ValidationException::withMessages(['sectors' => __('اختر فئة واحدة على الأقل للمنشأة المقفلة.')]);
        }
        self::write($est, $locked, $sectors, $by, $note);
    }

    /**
     * الفئات المقترحة من نشاط السجل التجاري (legal_activity: رمز ISIC أو وصف) ومن أنشطة المنشأة الحالية.
     *
     * @return array<string, string> [sector => سبب الاقتراح]
     */
    public static function suggest(Establishment $est): array
    {
        $out = [];
        $text = (string) $est->legal_activity;
        preg_match_all('/\d{2,6}/', strtr($text, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']), $m);
        foreach ($m[0] as $code) {
            // أطول رمز قطاع يطابق بداية الرمز (4711 قبل 47)
            $hit = collect(ActivityCatalog::SECTORS)->filter(fn ($s) => str_starts_with($code, $s['isic']))->sortByDesc(fn ($s) => strlen($s['isic']))->keys()->first();
            $hit && $out[$hit] ??= __('رمز السجل :code', ['code' => $code]);
        }
        foreach (ActivityCatalog::SECTORS as $key => $s) {
            if (isset($out[$key]) || $text === '') {
                continue;
            }
            $words = [$s['label'], ...array_column($s['kinds'], 0)];
            foreach ($words as $w) {
                if (mb_strlen($w) > 2 && mb_strpos($text, $w) !== false) {
                    $out[$key] = __('نشاط السجل: :w', ['w' => $w]);
                    break;
                }
            }
        }
        foreach (Activity::query()->where(['establishment_id' => $est->id, 'is_active' => true])->pluck('kind') as $kind) {
            ($sector = ActivityCatalog::sectorOf($kind)) && $out[$sector] ??= __('نشاط حالي: :kind', ['kind' => __(Activity::kindLabel($kind))]);
        }

        return $out;
    }

    /** طلب فتح فئة من التاجر: طلب معلّق واحد لكل فئة، ولا يُطلب ما هو مسموح */
    public static function request(Establishment $est, User $user, string $sector, ?string $reason): SectorRequest
    {
        if (self::allowsSector($est, $sector)) {
            throw ValidationException::withMessages(['sector' => __('هذه الفئة مسموحة لمنشأتك.')]);
        }
        if (SectorRequest::query()->where(['establishment_id' => $est->id, 'sector' => $sector, 'status' => 'pending'])->exists()) {
            throw ValidationException::withMessages(['sector' => __('طلبك لفتح هذه الفئة قيد المراجعة.')]);
        }
        $req = SectorRequest::create(['establishment_id' => $est->id, 'user_id' => $user->id, 'sector' => $sector, 'reason' => filled($reason) ? trim($reason) : null]);
        $admins = PlatformAdmin::query()->where('is_active', true)->get();
        $admins->isNotEmpty() && rescue(fn () => Notification::send($admins, new PlatformEvent($est, 'طلب فتح فئة نشاط', array_filter([
            'الفئة: '.(ActivityCatalog::SECTORS[$sector]['label'] ?? $sector).'.',
            $req->reason ? 'السبب: '.$req->reason : null,
            'قارن الطلب بنشاط السجل التجاري ثم اقبله أو ارفضه من صفحة المتجر.',
        ]))));

        return $req;
    }

    /** قرار المنصة في الطلب: القبول يضيف الفئة إلى المسموح (ويُسجَّل) أو يطبّق تغيير النشاط (ActivityChanges)، والرفض يحتاج سببًا */
    public static function decide(SectorRequest $req, bool $approve, string $by, ?string $note = null): void
    {
        if ($req->status !== 'pending') {
            throw ValidationException::withMessages(['request' => __('هذا الطلب حُسم من قبل.')]);
        }
        if (! $approve && blank($note)) {
            throw ValidationException::withMessages(['note' => __('اكتب سبب الرفض ليصل إلى التاجر.')]);
        }
        $est = $req->establishment;
        DB::transaction(function () use ($req, $approve, $by, $note, $est) {
            $req->update(['status' => $approve ? 'approved' : 'rejected', 'decided_by' => mb_substr($by, 0, 120), 'decided_at' => now(), 'note' => filled($note) ? mb_substr(trim($note), 0, 300) : null]);
            if ($approve && $req->type !== 'sector') {
                ActivityChanges::apply($req, $by);
            } elseif ($approve && self::locked($est)) {
                self::write($est, true, [...self::sectors($est), $req->sector], $by, __('قبول طلب فتح «:name»', ['name' => $req->sectorLabel()]));
            }
        });
        $owners = User::query()->where('establishment_id', $est->id)->where('role', 'owner')->where('is_active', true)->get();
        $owners->isNotEmpty() && rescue(fn () => Notification::send($owners, new SectorDecision($req)));
    }

    /** آخر سجل التغييرات (الأحدث أولًا) */
    public static function log(Establishment $est): array
    {
        return $est->activity_access['log'] ?? [];
    }

    private static function write(Establishment $est, bool $locked, array $sectors, string $by, ?string $note): void
    {
        $log = self::log($est);
        array_unshift($log, ['at' => now()->toIso8601String(), 'by' => mb_substr($by, 0, 120), 'locked' => $locked, 'sectors' => $locked ? self::clean($sectors) : [],
            'note' => filled($note) ? mb_substr(trim($note), 0, 200) : null]);
        $est->forceFill(['activity_access' => ['locked' => $locked, 'sectors' => self::clean($sectors), 'log' => array_slice($log, 0, 50)]])->save();
    }

    /** مفاتيح قطاعات صحيحة بلا تكرار وبترتيب الدليل */
    private static function clean(array $sectors): array
    {
        return array_values(array_intersect(array_keys(ActivityCatalog::SECTORS), array_filter($sectors, 'is_string')));
    }
}
