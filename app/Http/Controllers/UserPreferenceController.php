<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SetLocale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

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
        if ($hidden || $request->boolean('custom')) { // custom: اختيار يخالف الافتراضي حتى لو أظهر كل الأعمدة
            $prefs['cols'][$data['table']] = $hidden;
        } else {
            unset($prefs['cols'][$data['table']]);
        }
        $user->forceFill(['ui_prefs' => $prefs ?: null])->save();

        return response()->noContent();
    }

    /** لغة الواجهة (عربي/إنجليزي): تُحفظ في الجلسة، وعلى حساب المستخدم إن كان مسجلًا */
    public function locale(Request $request): RedirectResponse
    {
        $locale = $request->validate(['locale' => ['required', Rule::in(SetLocale::LOCALES)]])['locale'];
        $request->session()->put('locale', $locale);
        if ($user = $request->user()) {
            $user->forceFill(['ui_prefs' => ['locale' => $locale] + ($user->ui_prefs ?? [])])->save();
        }

        return back();
    }
}
