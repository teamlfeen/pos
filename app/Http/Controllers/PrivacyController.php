<?php

namespace App\Http\Controllers;

use App\Models\DataRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** سياسة الخصوصية، وسياسة الكوكيز، وطلب حذف البيانات (صفحات عامة بالعربية والإنجليزية) */
class PrivacyController extends Controller
{
    private function locale(Request $request): void
    {
        app()->setLocale($request->route('locale') === 'en' || $request->input('lang') === 'en' ? 'en' : 'ar');
    }

    public function privacy(Request $request): View
    {
        $this->locale($request);

        return view('platform.privacy');
    }

    public function cookies(Request $request): View
    {
        $this->locale($request);

        return view('platform.cookies');
    }

    public function requestForm(Request $request): View
    {
        $this->locale($request);

        return view('platform.data-request');
    }

    public function requestStore(Request $request): RedirectResponse
    {
        $this->locale($request);
        abort_if(filled($request->input('website')), 422); // حقل مخفي يملؤه الروبوت فقط
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(DataRequest::TYPES))],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:20'],
            'store_name' => ['nullable', 'string', 'max:150'],
            'message' => ['nullable', 'string', 'max:2000'],
            'confirm' => ['accepted'],
        ], ['confirm.accepted' => __('أكّد أن الطلب يخص بياناتك أو أنك مخوّل به.')]);
        unset($data['confirm']);
        $req = DataRequest::create($data + ['ip' => $request->ip()]);

        // إشعار بريد الدعم ومشرفي المنصة
        $to = \App\Platform\AdminAccess::recipients('data_requests')->pluck('email')->push(config('platform.support_email'))->filter()->unique()->all();
        rescue(fn () => Mail::raw(
            "طلب بيانات جديد #{$req->id}: ".DataRequest::TYPES[$req->type]."\nالاسم: {$req->name}\nالبريد: {$req->email}\nالجوال: {$req->phone}\nالمتجر: {$req->store_name}\n\n{$req->message}\n\nيُرد عليه خلال ".DataRequest::REPLY_DAYS.' يومًا من لوحة المنصة.',
            fn ($m) => \App\Support\MailSenders::tag($m->to($to)->subject('طلب بيانات جديد #'.$req->id), 'support')
        ), report: false);

        return redirect()->route(app()->getLocale() === 'en' ? 'data-request.en' : 'data-request')
            ->with('status', __('وصل طلبك برقم :id، ونرد عليك على بريدك خلال :days يومًا.', ['id' => $req->id, 'days' => DataRequest::REPLY_DAYS]));
    }
}
