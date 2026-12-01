<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PlatformSetting;
use App\Support\Sms;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** مزوّد الرسائل النصية للمنصة (رمز دخول عملاء المتاجر الإلكترونية): المزوّد والمفتاح واسم المرسل، ورسالة تجريبية */
class SmsSettingsController extends Controller
{
    public function edit(): View
    {
        $saved = PlatformSetting::get('sms');
        $active = Sms::settings();

        return view('admin.sms', [
            'saved' => $saved, 'hasKey' => filled($saved['key'] ?? null),
            'active' => ['driver' => Sms::driver(), 'source' => $active['source'], 'sender' => $active['sender']],
            'balance' => Sms::balance(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $saved = PlatformSetting::get('sms');
        $data = $request->validate([
            'driver' => ['nullable', Rule::in(array_keys(Sms::DRIVERS))],
            // المفتاح لا يُعرض بعد حفظه: الحقل الفارغ يُبقي المحفوظ
            'key' => [Rule::requiredIf(fn () => $request->filled('driver') && blank($saved['key'] ?? null)), 'nullable', 'string', 'max:500'],
            'sender' => ['required_with:driver', 'nullable', 'string', 'max:20'],
            'url' => ['nullable', 'url:https', 'max:255'],
        ], [], ['driver' => 'المزوّد', 'key' => 'مفتاح الربط (API Key)', 'sender' => 'اسم المرسل', 'url' => 'رابط الإرسال']);

        PlatformSetting::put('sms', blank($data['driver'] ?? null) ? null : [
            'driver' => $data['driver'],
            'key' => filled($data['key'] ?? null) ? Crypt::encryptString(trim($data['key'])) : ($saved['key'] ?? null),
            'sender' => trim($data['sender']),
            'url' => $data['driver'] === 'madar' ? ($data['url'] ?? null) : null,
        ]);

        return back()->with('status', blank($data['driver'] ?? null) ? 'أُوقف مزوّد الرسائل.' : 'حُفظت إعدادات الرسائل.');
    }

    /** دول أرقام الجوال في المتاجر (TAS-2831): السعودية دائمًا، والباقي من القائمة */
    public function countries(Request $request): RedirectResponse
    {
        $data = $request->validate(['codes' => ['nullable', 'array'], 'codes.*' => ['string', \Illuminate\Validation\Rule::in(array_keys(\App\Support\Countries::ALL))]]);
        $codes = array_values(array_diff(array_unique($data['codes'] ?? []), ['SA']));
        PlatformSetting::put('phone_countries', $codes ? ['codes' => $codes] : null);

        return redirect()->to(route('admin.sms.edit').'#countries')->with('status', $codes ? 'حُفظت دول أرقام الجوال.' : 'يظهر رمز السعودية وحده في حقل الجوال.');
    }

    public function test(Request $request): RedirectResponse
    {
        $data = $request->validate(['phone' => ['required', 'regex:/^05\d{8}$/']], ['phone.regex' => 'اكتب جوالًا سعوديًا بصيغة 05xxxxxxxx.'], ['phone' => 'الجوال']);
        abort_if(Sms::driver() === 'log', 422, 'اضبط المزوّد أولًا.');
        $r = Sms::attempt($data['phone'], 'رسالة تجريبية من منصة سبيل — مزوّد الرسائل يعمل.');

        return back()->with($r['ok'] ? 'status' : 'error', $r['ok'] ? 'أُرسلت الرسالة التجريبية إلى '.$data['phone'].'.' : 'تعذّر الإرسال: '.$r['error']);
    }
}
