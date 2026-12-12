<?php

namespace App\Mail;

use App\Models\Establishment;
use App\Platform\MadeWithLfeen;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** تسليم المنتجات الرقمية بالبريد (TAS-2775): الرمز أو الترخيص، ورابط صفحة التسليم للتحميل */
class DigitalDelivered extends Mailable
{
    /** @param list<array{name:string, url:string, secret:?string, kind:string}> $items */
    public function __construct(public string $store, public array $items, public ?Establishment $est = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('مشترياتك الرقمية من :store', ['store' => $this->store]));
    }

    public function content(): Content
    {
        $e = fn ($s) => e($s);
        $dir = app()->getLocale() === 'en' ? 'ltr' : 'rtl';
        $rows = '';
        foreach ($this->items as $i) {
            $rows .= '<div style="border:1px solid #e2e8f0;border-radius:12px;padding:12px 14px;margin:10px 0">'
                .'<div style="font-weight:600">'.$e($i['name']).'</div>'
                .($i['secret'] !== null ? '<div dir="ltr" style="font-family:ui-monospace,monospace;font-size:17px;letter-spacing:1px;margin:6px 0">'.$e($i['secret']).'</div>' : '')
                .'<a href="'.$e($i['url']).'" style="display:inline-block;margin-top:6px;background:#0f172a;color:#fff;padding:8px 16px;border-radius:10px;text-decoration:none">'.$e($i['kind'] === 'file' ? __('تحميل') : __('عرض')).'</a></div>';
        }

        return new Content(htmlString: '<div dir="'.$dir.'" style="font-family:system-ui,Tahoma,sans-serif;font-size:15px;line-height:1.7;color:#0f172a">'
            .'<p>'.$e(__('شكرًا لشرائك من :store. هذه مشترياتك الرقمية:', ['store' => $this->store])).'</p>'.$rows
            .'<p style="color:#64748b;font-size:13px">'.$e(__('احتفظ بهذه الرسالة، ولا تشارك الرمز مع أحد. رابط التحميل مؤقت وله عدد مرات محدد.')).'</p>'.MadeWithLfeen::mailFooter($this->est).'</div>');
    }
}
