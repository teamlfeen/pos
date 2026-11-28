<?php

namespace App\Services;

use App\Models\Party;
use App\Models\User;

/**
 * رقم جوال الطرف: صيغة واحدة (05xxxxxxxx)، ورقم واحد لطرف واحد في المنشأة.
 * إذا سُجّل رقم طرف آخر وطلب الموظف نقله: يُحذف من الأول ويُكتب في ملاحظاته متى نُقل وإلى من ومن نقله.
 */
class PartyPhones
{
    /** ‎+966 / 966 / 00966 / 5xxxxxxxx والأرقام العربية → 05xxxxxxxx */
    public static function normalize(?string $phone): ?string
    {
        $d = preg_replace('/\D/', '', strtr((string) $phone, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']));
        if ($d === '') {
            return null;
        }
        $d = preg_replace('/^(00)?966/', '', $d);

        return strlen($d) === 9 && $d[0] === '5' ? '0'.$d : $d;
    }

    /** الطرف الآخر الذي يحمل الرقم نفسه (إن وُجد) */
    public static function owner(int $establishmentId, ?string $phone, ?int $exceptId = null): ?Party
    {
        if (! $phone) {
            return null;
        }

        return Party::where('establishment_id', $establishmentId)->where('phone', $phone)
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))->orderBy('id')->first();
    }

    /** يحذف الرقم من الطرف السابق ويسجّل النقل في ملاحظاته */
    public static function release(Party $from, Party $to, User $by): void
    {
        $at = now(config('app.display_timezone'))->format('Y-m-d H:i');
        $note = __('نُقل رقم الجوال :phone من هذا الطرف إلى «:to» (:code) بتاريخ :at، بواسطة الموظف «:by».', [
            'phone' => $from->phone, 'to' => $to->name, 'code' => $to->code, 'at' => $at, 'by' => $by->name,
        ]);
        $from->forceFill(['phone' => null, 'notes' => trim(($from->notes ? $from->notes."\n" : '').$note)])->save();
    }

    /** رسالة التكرار: باسم الطرف ورمزه */
    public static function taken(Party $owner): string
    {
        return __('الجوال مسجل باسم «:name» (:code).', ['name' => $owner->name, 'code' => $owner->code]);
    }
}
