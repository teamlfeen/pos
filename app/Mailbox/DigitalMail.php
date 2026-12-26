<?php

namespace App\Mailbox;

use App\Models\DigitalDelivery;
use App\Models\MailMessage;
use App\Services\DigitalGoods;
use Illuminate\Support\Facades\Storage;

/**
 * رسالة المشتريات الرقمية (BUG-5113): الملف مرفق بالرسالة نفسها، والرمز أو الترخيص في بطاقة داخلها.
 * تُقرأ التسليمات وقت الإرسال من مواصفات المرفقات {type: digital, id}، فلا يُحفظ الرمز في سجل البريد.
 * الملف الأكبر من حد المرفقات يبقى له زر صفحة التسليم.
 */
class DigitalMail
{
    /** أكبر ملف يُرفق (حدود Gmail وOutlook نحو 20–25 ميجابايت بعد الترميز) */
    public const MAX_ATTACH = 15 * 1024 * 1024;

    /** @return list<array{name: string, secret: ?string, file: ?array{name: string, content: string, mime: string}, url: ?string}> */
    public static function items(MailMessage $m): array
    {
        $ids = collect($m->attachments ?? [])->where('type', 'digital')->pluck('id')->all();
        if ($m->kind !== 'digital' || ! $ids) {
            return [];
        }

        return DigitalDelivery::with('product', 'code', 'establishment')->whereIn('id', $ids)->orderBy('id')->get()
            ->reject(fn ($d) => $d->isRevoked())
            ->map(function (DigitalDelivery $d) {
                $item = ['name' => $d->product->label(), 'secret' => $d->secret(), 'file' => null, 'url' => null];
                if ($d->kind === 'file') {
                    $path = $d->product->digital['file'] ?? null;
                    $disk = Storage::disk(DigitalGoods::DISK);
                    if ($path && $disk->exists($path) && $disk->size($path) <= self::MAX_ATTACH) {
                        $name = $d->product->digital['file_name'] ?? basename($path);
                        $item['file'] = ['name' => $name, 'content' => $disk->get($path), 'mime' => $disk->mimeType($path) ?: 'application/octet-stream'];
                    } else {
                        $item['url'] = $d->url();
                    }
                }

                return $item;
            })->values()->all();
    }

    /** نص الرسالة البديل (بلا HTML) */
    public static function text(array $items): string
    {
        if (! $items) {
            return '';
        }
        $lines = [''];
        foreach ($items as $i) {
            $lines[] = '• '.$i['name'].': '.($i['secret'] ?? ($i['file'] ? __('الملف مرفق بهذه الرسالة: :name', ['name' => $i['file']['name']]) : $i['url']));
        }

        return implode("\n", $lines);
    }
}
