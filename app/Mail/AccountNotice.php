<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * رسائل بيانات الدخول (TAS-3051): رمز تأكيد البريد الجديد، وإشعار التغيير للبريد القديم وللمالك عند تعديل المنصة،
 * ورابط توثيق البريد. سطور نصية مترجمة مسبقًا، ورمز أو زر اختياري
 */
class AccountNotice extends Mailable
{
    /** @param list<string> $lines */
    public function __construct(
        public string $title,
        public string $name,
        public array $lines,
        public ?string $code = null,
        public ?string $url = null,
        public ?string $button = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->title);
    }

    public function content(): Content
    {
        $e = fn ($s) => e($s);
        $rtl = app()->getLocale() !== 'en';
        $html = '<div dir="'.($rtl ? 'rtl' : 'ltr').'" style="font-family:system-ui,Tahoma,sans-serif;font-size:15px;line-height:1.7;color:#0f172a">'
            .'<p>'.$e(__('مرحبًا :name', ['name' => $this->name])).'</p>';
        foreach ($this->lines as $line) {
            $html .= '<p>'.$e($line).'</p>';
        }
        if ($this->code) {
            $html .= '<p dir="ltr" style="font-size:30px;font-weight:700;letter-spacing:8px;margin:8px 0 16px;text-align:'.($rtl ? 'right' : 'left').'">'.$e($this->code).'</p>';
        }
        if ($this->url) {
            $html .= '<p style="margin:16px 0"><a href="'.$e($this->url).'" style="display:inline-block;background:#0f172a;color:#fff;padding:10px 20px;border-radius:10px;text-decoration:none;font-weight:600">'.$e($this->button ?? $this->url).'</a></p>';
        }
        $html .= '<p style="color:#64748b;font-size:13px">'.$e(__('إن لم تكن أنت من طلب هذا فتواصل مع الدعم فورًا.')).'</p></div>';

        return new Content(htmlString: $html);
    }
}
