<?php

namespace App\Services;

use App\Models\OnlineOrder;
use App\Models\OrderDeliverable;
use App\Support\StoreDomain;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * تسليم العمل لطلب إلكتروني (BUG-4238): ملف أو رابط https أو نص يظهر للعميل في صفحة طلبه.
 * يضيفه التاجر من صفحة الطلب في لوحة التحكم، أو المساعد الذكي (deliver_order_file)، ويصل العميل تنبيه برابط الطلب.
 */
class OrderDeliverables
{
    public const MAX = 30;

    public const FILE_KB = 51200;

    /** الطلب يقبل التسليم: مدفوع أو مقبول، وغير ملغي */
    public static function assertOpen(OnlineOrder $o): void
    {
        if (in_array($o->status, ['cancelled', ...OnlineOrder::UNPAID], true)) {
            throw ValidationException::withMessages(['kind' => __('الطلب :status، فلا يُسلَّم له شيء.', ['status' => __(OnlineOrder::STATUSES[$o->status])])]);
        }
        if (OrderDeliverable::where('online_order_id', $o->id)->count() >= self::MAX) {
            throw ValidationException::withMessages(['kind' => __('سُلِّم لهذا الطلب :n ملفًا ورابطًا، وهو الحد.', ['n' => self::MAX])]);
        }
    }

    /** $d: kind (file|link|text)، item (معرّف بند الطلب أو null)، name، note، link، body */
    public static function add(OnlineOrder $o, array $d, ?UploadedFile $file, array $by): OrderDeliverable
    {
        self::assertOpen($o);
        $item = filled($d['item'] ?? null) ? $o->items()->whereKey($d['item'])->first() : null;
        $name = filled($d['name'] ?? null) ? mb_substr(trim($d['name']), 0, 190) : null;
        $row = $by + ['establishment_id' => $o->establishment_id, 'online_order_id' => $o->id, 'online_order_item_id' => $item?->id,
            'note' => filled($d['note'] ?? null) ? mb_substr(trim($d['note']), 0, 500) : null];
        $del = match ($d['kind']) {
            'link' => OrderDeliverable::create($row + ['kind' => 'link', 'url' => $d['link'], 'name' => $name ?? (parse_url($d['link'], PHP_URL_HOST) ?: $d['link'])]),
            'text' => OrderDeliverable::create($row + ['kind' => 'text', 'body' => trim($d['body']), 'name' => $name ?? ($item?->name ?? __('محتوى طلبك'))]),
            default => self::storeFile($o, $row, $file, $name),
        };
        self::notify($o);

        return $del;
    }

    private static function storeFile(OnlineOrder $o, array $row, UploadedFile $file, ?string $name): OrderDeliverable
    {
        $path = $file->storeAs('deliverables/'.$o->establishment_id, $o->id.'-'.Str::lower(Str::random(16)).'.'.($file->getClientOriginalExtension() ?: 'bin'), 'local');

        return OrderDeliverable::create($row + ['kind' => 'file', 'path' => $path, 'size' => (int) $file->getSize(), 'name' => mb_substr($name ?? $file->getClientOriginalName(), 0, 190)]);
    }

    /** حذف ما سُلِّم (خطأ في الملف مثلًا): يُحذف الملف من القرص، ويختفي من صفحة العميل */
    public static function remove(OrderDeliverable $d): void
    {
        if ($d->path) {
            Storage::disk('local')->delete($d->path);
        }
        $d->delete();
    }

    /** تنبيه العميل برابط صفحة طلبه (رسالة واحدة كل 10 دقائق للطلب، فلا تتكرر مع تسليم عدة ملفات) */
    public static function notify(OnlineOrder $o): void
    {
        $o->loadMissing('store.establishment');
        if (! $o->store || ! $o->customer_phone || ! cache()->add('order-delivered:'.$o->id, 1, 600)) {
            return;
        }
        $url = StoreDomain::route('store.track', $o->public_token, true, $o->store->establishment);
        $vars = ['store' => $o->store->name, 'number' => $o->number, 'url' => $url];
        $text = \App\Support\MessageTexts::apply($o->store->establishment, 'order_delivered', __('سلّمك :store عمل طلبك :number، وتجده في صفحة الطلب: :url', $vars), $vars);
        rescue(fn () => Outbox::send($o->establishment_id, $o->customer_phone, $text, 'order_delivered'));
    }
}
