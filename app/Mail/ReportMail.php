<?php

namespace App\Mail;

use App\Models\ReportDefinition;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** تقرير مخصص مجدول (TAS-3128): ملخص قصير ورابط التقرير، وملف Excel مرفق */
class ReportMail extends Mailable
{
    public function __construct(public ReportDefinition $definition, public string $period, public int $rows, public string $file) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('تقرير «:name» — :period', ['name' => $this->definition->name, 'period' => $this->period]));
    }

    public function content(): Content
    {
        $e = fn ($s) => e($s);
        $rtl = app()->getLocale() !== 'en';
        $url = route('reports.custom.show', $this->definition);

        return new Content(htmlString: '<div dir="'.($rtl ? 'rtl' : 'ltr').'" style="font-family:system-ui,Tahoma,sans-serif;font-size:15px;line-height:1.7;color:#0f172a">'
            .'<p><b>'.$e($this->definition->name).'</b> · '.$e($this->definition->establishment?->name).'</p>'
            .'<p>'.$e(__('الفترة: :period', ['period' => $this->period])).'<br>'.$e(__('عدد الصفوف: :n', ['n' => $this->rows])).'</p>'
            .'<p>'.$e(__('التقرير كاملًا في الملف المرفق.')).'</p>'
            .'<p style="margin:16px 0"><a href="'.$e($url).'" style="display:inline-block;background:#0f172a;color:#fff;padding:10px 20px;border-radius:10px;text-decoration:none;font-weight:600">'.$e(__('فتح التقرير')).'</a></p>'
            .'<p style="color:#64748b;font-size:13px">'.$e(__('يصلك هذا البريد لأن التقرير مجدول للإرسال. يمكن إيقافه من تعديل التقرير.')).'</p></div>');
    }

    public function attachments(): array
    {
        return [Attachment::fromData(fn () => $this->file, str($this->definition->name)->slug()->whenEmpty(fn () => str('report')).'.xlsx')->withMime('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')];
    }
}
