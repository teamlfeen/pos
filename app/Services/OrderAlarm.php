<?php

namespace App\Services;

use App\Models\KitchenTicket;
use App\Models\OnlineOrder;
use App\Models\TableRequest;
use App\Models\User;
use App\Wallet\StaffPass;

/**
 * منبّه الطلب الجديد عند الموظف (TAS-3945، طلب حسن 25/12): نغمة مميزة تتكرر في المتصفح حتى يفتح الموظف الطلبات أو يقبلها.
 * القنوات هي قنوات بطاقة الموظف نفسها (StaffPass::chosen): طلبات المنيو بانتظار القبول، وطلبات المتجر الجديدة، وتذاكر المطبخ الجديدة،
 * في فروع الموظف وحسب صلاحياته. و«last» أعلى رقم منتظر في كل قناة: المتصفح يرن ما دام فيه رقم أعلى مما أسكته الموظف.
 */
class OrderAlarm
{
    /** نغمات التنبيه: البيجر (ثلاث نقرات حادة)، والرسالة (نغمتان)، والجرس */
    public const TONES = ['pager' => 'البيجر', 'message' => 'الرسالة', 'bell' => 'الجرس'];

    /** كل كم ثانية يسأل المتصفح عن الطلبات المنتظرة */
    public const POLL = 10;

    /** هل للموظف قناة طلبات يُنبَّه لها؟ (يظهر المنبّه وتفضيلاته لمن له قناة فقط) */
    public static function on(?User $user): bool
    {
        return $user !== null && StaffPass::chosen($user) !== [];
    }

    /** @return array{count:int, last:array<string,int>, lines:list<string>, url:string} */
    public static function state(User $user): array
    {
        $branches = $user->branchIds();
        $count = 0;
        $last = [];
        $lines = [];
        foreach (StaffPass::chosen($user) as $ch) {
            $q = match ($ch) {
                'menu' => TableRequest::query()->whereIn('branch_id', $branches)->where(['kind' => 'order', 'status' => 'pending']),
                'online' => OnlineOrder::query()->where('establishment_id', $user->establishment_id)->whereIn('branch_id', $branches)->where('status', 'new'),
                'kitchen' => KitchenTicket::query()->where('establishment_id', $user->establishment_id)->whereIn('branch_id', $branches)->where('status', 'new'),
            };
            $n = (clone $q)->count();
            if (! $n) {
                continue;
            }
            $count += $n;
            $last[$ch] = (int) (clone $q)->max('id');
            $lines[] = __(StaffPass::CHANNELS[$ch]).': '.$n;
        }

        return ['count' => $count, 'last' => $last, 'lines' => $lines, 'url' => StaffPass::url($user)];
    }
}
