<?php

namespace App\Support;

use App\Models\AddonPolicyChange;
use App\Models\AddonPrice;
use App\Models\Establishment;
use App\Models\OnlineStore;
use Illuminate\Support\Carbon;
use Illuminate\Support\Once;

/**
 * سياسة الإضافة من المنصة (TAS-3074، طلب حسن 05/12):
 * - all: متاحة للجميع.
 * - existing: للمنشآت الحالية فقط: المسجّلة قبل available_before، أو التي فعّلتها أو اشتركت فيها من قبل. لا تظهر للمنشآت الجديدة.
 * - off: موقوفة: لا تظهر ولا تعمل ولا تتجدد. keep_subscribers يُبقيها لمن له اشتراك مدفوع ساري حتى نهايته (بلا تجديد).
 * ومعها: allow_trial (التجربة المجانية)، وbadge (جديدة/تجريبية/قريبًا)، وnotice ملاحظة للتجار بالعربية والإنجليزية. كل تغيير يُسجَّل.
 */
final class AddonPolicy
{
    public const STATES = ['all' => 'متاحة للجميع', 'existing' => 'للمنشآت الحالية فقط', 'off' => 'موقوفة'];

    public const BADGES = ['new' => 'جديدة', 'beta' => 'نسخة تجريبية', 'soon' => 'قريبًا'];

    /** الحقول التي تُسجَّل تغييراتها وتسمياتها */
    public const FIELDS = ['availability' => 'الحالة', 'available_before' => 'المنشآت المسجّلة قبل', 'keep_subscribers' => 'إبقاء المشتركين',
        'allow_trial' => 'التجربة المجانية', 'badge' => 'الشارة', 'notice' => 'ملاحظة للتجار', 'notice_en' => 'ملاحظة للتجار (إنجليزي)'];

    /** @return array{state:string, before:?Carbon, keep:bool, trial:bool, badge:?string, notice:?string, notice_en:?string} */
    public static function of(string $key): array
    {
        $p = Addons::prices()[$key] ?? null;

        return [
            'state' => isset(self::STATES[$p?->availability ?? '']) ? $p->availability : 'all',
            'before' => $p?->available_before, 'keep' => (bool) ($p?->keep_subscribers ?? true), 'trial' => (bool) ($p?->allow_trial ?? true),
            'badge' => $p?->badge, 'notice' => $p?->notice, 'notice_en' => $p?->notice_en,
        ];
    }

    /** ملاحظة المنصة للتجار بلغة الواجهة */
    public static function notice(string $key): ?string
    {
        $p = self::of($key);

        return (app()->getLocale() === 'en' ? ($p['notice_en'] ?: $p['notice']) : $p['notice']) ?: null;
    }

    /** تُعرض للمنشأة ويمكنها تفعيلها أو تجربتها أو الاشتراك فيها */
    public static function offered(?Establishment $est, string $key): bool
    {
        $p = self::of($key);

        return match ($p['state']) {
            'all' => true,
            'existing' => $est !== null && self::existing($est, $key, $p['before']),
            default => false,
        };
    }

    /** تعمل للمنشأة الآن (القائمة والمسارات): المعروضة لها، أو الموقوفة مع اشتراك مدفوع ساري حين تُبقي المنصة المشتركين */
    public static function usable(?Establishment $est, string $key): bool
    {
        $p = self::of($key);
        if ($p['state'] !== 'off') {
            return self::offered($est, $key);
        }

        return $p['keep'] && Addons::subscribed($est, $key);
    }

    /** يُسمح بتجديد الاشتراك فيها (الموقوفة لا تتجدد) */
    public static function renewable(string $key): bool
    {
        return self::of($key)['state'] !== 'off';
    }

    /** منشأة «حالية» لهذه الإضافة: سُجّلت قبل التاريخ، أو فعّلتها صراحة، أو لها اشتراك فيها (ولو منتهيًا) */
    private static function existing(Establishment $est, string $key, ?Carbon $before): bool
    {
        if ($before && $est->created_at && $est->created_at->lt($before)) {
            return true;
        }
        if (Addons::subscription($est, $key)) {
            return true;
        }

        return isset(Addons::STORE[$key])
            ? OnlineStore::query()->where('establishment_id', $est->id)->get(['addons'])->contains(fn ($s) => in_array($key, (array) $s->addons, true))
            : Addons::chosen($est, $key);
    }

    /**
     * يحفظ سياسة الإضافة ويسجّل ما تغيّر (من غيّره ومتى). الانتقال إلى existing بلا تاريخ = الآن.
     *
     * @return array<string, array{0:mixed, 1:mixed}> ما تغيّر
     */
    public static function save(string $key, array $data, ?int $adminId): array
    {
        $row = AddonPrice::query()->firstOrNew(['addon_key' => $key]);
        $new = [
            'availability' => $data['availability'],
            'available_before' => $data['availability'] === 'existing' ? Carbon::parse($data['available_before'] ?? ($row->availability === 'existing' && $row->available_before ? $row->available_before : now())) : null,
            'keep_subscribers' => (bool) ($data['keep_subscribers'] ?? false),
            'allow_trial' => (bool) ($data['allow_trial'] ?? false),
            'badge' => ($data['badge'] ?? null) ?: null,
            'notice' => trim((string) ($data['notice'] ?? '')) ?: null,
            'notice_en' => trim((string) ($data['notice_en'] ?? '')) ?: null,
        ];
        $show = fn ($v) => $v instanceof \DateTimeInterface ? Carbon::instance($v)->toDateTimeString() : $v;
        $changes = [];
        foreach ($new as $f => $v) {
            $old = $row->exists ? $row->{$f} : ['availability' => 'all', 'keep_subscribers' => true, 'allow_trial' => true][$f] ?? null;
            if ($show($old) != $show($v)) {
                $changes[$f] = [$show($old), $show($v)];
            }
        }
        if (! $row->exists) {
            $row->fill(['model' => 'free', 'price_monthly' => 0, 'price_yearly' => 0]);
        }
        $row->fill($new)->save();
        if ($changes) {
            AddonPolicyChange::query()->create(['addon_key' => $key, 'platform_admin_id' => $adminId, 'changes' => $changes, 'created_at' => now()]);
        }
        Once::flush(); // Addons::prices محفوظة لهذا الطلب

        return $changes;
    }
}
