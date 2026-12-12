<?php

namespace App\Mail;

use App\Models\Establishment;
use App\Platform\MadeWithLfeen;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** بريد «عاد متوفرًا» لطلب تنبيه من المتجر الإلكتروني (TAS-2781) */
class BackInStock extends Mailable
{
    public function __construct(public string $store, public string $product, public string $url, public ?Establishment $est = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('عاد «:product» متوفرًا', ['product' => $this->product]));
    }

    public function content(): Content
    {
        $e = fn ($s) => e($s);
        $dir = app()->getLocale() === 'en' ? 'ltr' : 'rtl';

        return new Content(htmlString: '<div dir="'.$dir.'" style="font-family:system-ui,Tahoma,sans-serif;font-size:15px;line-height:1.7;color:#0f172a">'
            .'<p>'.$e(__('طلبت أن ننبّهك حين يتوفر «:product» في :store، وقد عاد متوفرًا الآن.', ['product' => $this->product, 'store' => $this->store])).'</p>'
            .'<p><a href="'.$e($this->url).'" style="display:inline-block;background:#0f172a;color:#fff;padding:10px 18px;border-radius:10px;text-decoration:none">'.$e(__('اطلبه الآن')).'</a></p>'
            .'<p style="color:#64748b;font-size:13px">'.$e(__('الكمية محدودة، والتنبيه يُرسل مرة واحدة.')).'</p>'.MadeWithLfeen::mailFooter($this->est).'</div>');
    }
}
