<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** تفضيلات الواجهة للمستخدم (تنحفظ على حسابه فتظهر على أي جهاز) */
class UserPreferenceController extends Controller
{
    /** الأعمدة المخفية في جدول قائمة: {table, hidden: [عناوين الأعمدة]} — القائمة الفاضية ترجع الافتراضي */
    public function columns(Request $request): Response
    {
        $data = $request->validate(['table' => ['required', 'alpha_dash', 'max:40'], 'hidden' => ['nullable', 'array', 'max:40'], 'hidden.*' => ['string', 'max:80']]);
        $user = $request->user();
        $prefs = $user->ui_prefs ?? [];
        $hidden = array_values(array_unique($data['hidden'] ?? []));
        if ($hidden) {
            $prefs['cols'][$data['table']] = $hidden;
        } else {
            unset($prefs['cols'][$data['table']]);
        }
        $user->forceFill(['ui_prefs' => $prefs ?: null])->save();

        return response()->noContent();
    }
}
