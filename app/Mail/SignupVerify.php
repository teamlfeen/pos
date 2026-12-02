<?php

namespace App\Mail;

use App\Platform\Signup;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** توثيق البريد في تسجيل المتجر (TAS-2919، #130): رمز يكتبه المالك في صفحة التحقق، ورابط بديل يفتح على أي جهاز */
class SignupVerify extends Mailable
{
    public function __construct(public string $owner, public string $store, public string $url, public string $code = '') {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('رمز توثيق بريدك لتسجيل :store: :code', ['store' => $this->store, 'code' => $this->code]));
    }

    public function content(): Content
    {
        $e = fn ($s) => e($s);
        $dir = app()->getLocale() === 'en' ? 'ltr' : 'rtl';

        return new Content(htmlString: '<div dir="'.$dir.'" style="font-family:system-ui,Tahoma,sans-serif;font-size:15px;line-height:1.7;color:#0f172a">'
            .'<p>'.$e(__('مرحبًا :name', ['name' => $this->owner])).'</p>'
            .'<p>'.$e(__('اكتب هذا الرمز في صفحة التحقق لإكمال تسجيل «:store» في :app:', ['store' => $this->store, 'app' => \App\Support\Brand::name()])).'</p>'
            .'<p dir="ltr" style="font-size:30px;font-weight:700;letter-spacing:8px;margin:8px 0 16px">'.$e($this->code).'</p>'
            .'<p style="color:#64748b;font-size:13px">'.$e(__('الرمز صالح :minutes دقيقة. أو افتح الرابط من أي جهاز:', ['minutes' => Signup::EMAIL_CODE_MINUTES])).'</p>'
            .'<p><a href="'.$e($this->url).'" style="display:inline-block;background:#0f172a;color:#fff;padding:10px 18px;border-radius:10px;text-decoration:none">'.$e(__('توثيق البريد')).'</a></p>'
            .'<p style="color:#64748b;font-size:13px">'.$e(__('الرابط صالح :hours ساعة. إن لم تطلب التسجيل فتجاهل هذه الرسالة.', ['hours' => Signup::LINK_HOURS])).'</p></div>');
    }
}
