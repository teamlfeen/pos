<?php

namespace App\Platform;

use App\Courier\Network;
use App\Models\Activity;
use App\Models\DiningTable;
use App\Models\Establishment;
use App\Models\SectorRequest;
use App\Models\User;
use App\Notifications\PlatformEvent;
use App\Support\ActivityCatalog;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * تغيير النشاط بطلب (TAS-3141): بعد إنشاء المنشأة لا يضيف التاجر نشاطًا ولا يغيّر نوعه ولا يوقفه مباشرة،
 * بل يرسل طلبًا (sector_requests بنوع add|change|stop) تقبله المنصة فيُطبَّق بما يلزمه، أو ترفضه بسبب يصل إليه.
 * تعديل الاسم واختيار النشاط الرئيسي من الأنشطة الحالية يبقيان مباشرين.
 */
class ActivityChanges
{
    /** طلب جديد من التاجر، بعد التحقق مما يمكن معرفته الآن (وتُعاد الشروط نفسها عند القبول) */
    public static function request(Establishment $est, User $user, string $type, ?int $activityId, ?string $kind, ?string $name, string $reason): SectorRequest
    {
        $activity = null;
        if ($type !== 'add') {
            $activity = Activity::query()->where(['establishment_id' => $est->id, 'is_active' => true])->find($activityId)
                ?? throw ValidationException::withMessages(['activity_id' => __('اختر نشاطًا فعّالًا من أنشطة منشأتك.')]);
            if (SectorRequest::query()->where(['activity_id' => $activity->id, 'status' => 'pending'])->exists()) {
                throw ValidationException::withMessages(['activity_id' => __('لهذا النشاط طلب قيد المراجعة.')]);
            }
        }
        match ($type) {
            'add' => SectorRequest::query()->where(['establishment_id' => $est->id, 'type' => 'add', 'kind' => $kind, 'status' => 'pending'])->exists()
                && throw ValidationException::withMessages(['kind' => __('طلبك لإضافة هذا النشاط قيد المراجعة.')]),
            'change' => $kind === $activity->kind && throw ValidationException::withMessages(['kind' => __('اختر نشاطًا غير النشاط الحالي.')]),
            'stop' => ($error = self::stopBlocker($activity)) && throw ValidationException::withMessages(['activity_id' => $error]),
        };
        $req = SectorRequest::create([
            'establishment_id' => $est->id, 'user_id' => $user->id, 'type' => $type, 'activity_id' => $activity?->id, 'from_kind' => $activity?->kind,
            'sector' => (string) ActivityCatalog::sectorOf($kind ?? $activity?->kind), 'kind' => $type === 'stop' ? null : $kind,
            'name' => $type === 'add' && filled($name) ? trim($name) : null, 'reason' => trim($reason),
        ]);
        $admins = AdminAccess::recipients('stores'); // القسم المعني (TAS-3177)
        $admins->isNotEmpty() && rescue(fn () => Notification::send($admins, new PlatformEvent($est, 'طلب '.SectorRequest::TYPES[$type], [
            $req->summary().'.',
            'السبب: '.$req->reason,
            'راجع الطلب ثم اقبله (يُطبَّق مباشرة) أو ارفضه بسبب من صفحة المتجر.',
        ])));

        return $req;
    }

    /** تطبيق طلب مقبول (داخل معاملة القرار): إنشاء النشاط أو تغيير نوعه وفئته أو إيقافه، ويفتح فئته إن كانت المنشأة مقفلة */
    public static function apply(SectorRequest $req, string $by): void
    {
        $est = $req->establishment;
        $activity = $req->type === 'add' ? null : Activity::query()->where('establishment_id', $est->id)->find($req->activity_id);
        if ($req->type !== 'add' && ! $activity?->is_active) {
            throw ValidationException::withMessages(['request' => __('النشاط المطلوب تغييره لم يعد فعّالًا. ارفض الطلب واطلب من التاجر إرسال طلب جديد.')]);
        }
        if ($req->type === 'stop') {
            ($error = self::stopBlocker($activity)) && throw ValidationException::withMessages(['request' => $error]);
            $activity->update(['is_active' => false]);

            return;
        }
        $mode = ActivityCatalog::modeOf($req->kind) ?? 'retail';
        if ($req->type === 'add') {
            // نشاط موقوف بالنوع نفسه يعود بدل إنشاء نسخة ثانية
            $activity = Activity::query()->where(['establishment_id' => $est->id, 'kind' => $req->kind, 'is_active' => false])->orderBy('id')->first()
                ?? new Activity(['establishment_id' => $est->id, 'kind' => $req->kind]);
            $activity->fill(['mode' => $mode, 'is_active' => true, 'name' => $req->name ?: ($activity->name ?: Activity::kindLabel($req->kind))])->save();
        } else {
            // الاسم التلقائي يتبع النوع الجديد، والاسم المخصص يبقى
            $name = $activity->name === Activity::kindLabel($activity->kind) ? Activity::kindLabel($req->kind) : $activity->name;
            $activity->update(['kind' => $req->kind, 'mode' => $mode, 'name' => $name]);
        }
        $mode === 'restaurant' && self::restaurant($est, $activity);
        $mode === 'courier' && self::courier($est, $activity);
        if (ActivityAccess::locked($est) && ! ActivityAccess::allowsKind($est, $req->kind)) {
            ActivityAccess::set($est, true, [...ActivityAccess::sectors($est), ActivityCatalog::sectorOf($req->kind)], $by, __('قبول طلب: :what', ['what' => $req->summary()]));
        }
    }

    /** ما يمنع إيقاف نشاط: الرئيسي، أو عليه فروع، أو آخر نشاط فعّال */
    public static function stopBlocker(Activity $activity): ?string
    {
        if ($activity->is_primary) {
            return __('لا يُوقف النشاط الرئيسي. اختر نشاطًا رئيسيًا غيره أولًا.');
        }
        if ($activity->branches()->exists()) {
            return __('على هذا النشاط فروع. انقلها إلى نشاط آخر من «تعديل الفرع» أولًا.');
        }
        if (! Activity::query()->where(['establishment_id' => $activity->establishment_id, 'is_active' => true])->whereKeyNot($activity->id)->exists()) {
            return __('يلزم نشاط واحد فعّال على الأقل.');
        }

        return null;
    }

    /** نشاط صار شركة شحن (TAS-3370): إضافة الشحن، وتجهيز الشبكة والأنواع والأسعار إن لم تكن */
    private static function courier(Establishment $est, Activity $activity): void
    {
        if ($est->addons !== null && ! in_array('courier', $est->addons, true)) {
            $est->update(['addons' => [...$est->addons, 'courier']]);
        }
        Network::starter($est, $activity->branches()->orderBy('id')->first());
    }

    /** نشاط صار مطعمًا: إضافة المطعم للمنشأة، وطاولات لفروعه التي لا طاولات فيها (كتجهيز التسجيل) */
    private static function restaurant(Establishment $est, Activity $activity): void
    {
        if ($est->addons !== null && ! in_array('restaurant', $est->addons, true)) {
            $est->update(['addons' => [...$est->addons, 'restaurant']]);
        }
        foreach ($activity->branches()->get() as $branch) {
            DiningTable::query()->where('branch_id', $branch->id)->exists() || StoreProvisioner::diningTables($est, $branch);
        }
    }
}
