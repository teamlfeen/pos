<?php

namespace App\Support;

use App\Models\Category;
use App\Models\Establishment;
use App\Models\Invoice;
use App\Models\KitchenTicket;
use App\Models\OnlineOrder;
use App\Models\Product;
use App\Models\RestaurantOrder;
use App\Services\Modifiers;

/**
 * ملصقات الطلب (TAS-3948): ملصق لكل كوب أو علبة أو بوكس أو كيس، فسطر بكمية 2 يعطي ملصقين،
 * والترقيم «1 من 4» على مستوى الطلب كله. على كل ملصق اسم العميل (أو رقم الطلب) والصنف وإضافاته وملاحظته وباركود الطلب.
 * والإعداد في settings.order_labels، ونوع التغليف في categories.packaging (null = تلقائي).
 */
class OrderLabels
{
    public const PACKS = ['cup' => 'كوب', 'box' => 'علبة', 'carton' => 'بوكس', 'bag' => 'كيس', 'none' => 'بلا ملصق'];

    public const SIZES = ['58x40' => '58 × 40 ملم', '50x30' => '50 × 30 ملم', '80' => 'ورق حراري 80 ملم'];

    /** أقصى عدد ملصقات للطلب الواحد: طلب كبير لا يُغرق الطابعة */
    public const MAX = 200;

    private const DRINKS = '/مشروب|قهو|عصير|شاي|لاتيه|كابتشينو|موهيتو|سموذي|ميلك|حليب|drink|coffee|juice|tea|latte|smoothie|shake|beverage/iu';

    public static function settings(?Establishment $est): array
    {
        $s = (array) ($est?->settings['order_labels'] ?? []);

        return [
            'on' => (bool) ($s['on'] ?? false),
            'size' => isset(self::SIZES[$s['size'] ?? '']) ? $s['size'] : '58x40',
            'pos_auto' => (bool) ($s['pos_auto'] ?? false), // تُطبع من نقطة البيع مع الإرسال للمطبخ أو الدفع
            'kitchen_auto' => (bool) ($s['kitchen_auto'] ?? false), // الافتراضي لأجهزة المطبخ (ولكل جهاز خياره)
            'seal' => (bool) ($s['seal'] ?? true), // ملصق إغلاق الكيس للسفري والتوصيل: عدد ما بداخله
            'logo' => (bool) ($s['logo'] ?? true),
        ];
    }

    public static function on(int|Establishment|null $est): bool
    {
        $id = $est instanceof Establishment ? $est->id : $est;
        if (! $id) {
            return false;
        }

        // ذاكرة الطلب الواحد في الحاوية (لا متغير ثابت يبقى بين الطلبات في العامل نفسه)
        $memo = app()->bound('order-labels.on') ? app('order-labels.on') : [];
        $memo[$id] ??= self::settings($est instanceof Establishment ? $est : Establishment::find($id))['on'];
        app()->instance('order-labels.on', $memo);

        return $memo[$id];
    }

    public static function forget(): void
    {
        app()->forgetInstance('order-labels.on');
    }

    /** التغليف التلقائي للتصنيف: الجاهز (لا يصل المطبخ) بلا ملصق، والمشروبات أكواب، والباقي علب */
    public static function autoPack(?Category $c): string
    {
        if (! $c) {
            return 'box';
        }
        if ($c->skip_kitchen) {
            return 'none';
        }

        return preg_match(self::DRINKS, (string) $c->name) ? 'cup' : 'box';
    }

    public static function pack(?Category $c): string
    {
        return $c && isset(self::PACKS[$c->packaging ?? '']) ? $c->packaging : self::autoPack($c);
    }

    /** ملصقات طلب المطعم كله، أو قسم واحد منه ($station = رقم القسم أو 'main' للمطبخ العام) */
    public static function forOrder(RestaurantOrder $order, int|string|null $station = null): array
    {
        $order->loadMissing('branch.establishment', 'party', 'diningTable', 'invoice.items');
        $lines = $order->items ?: [];
        if (! $lines && $order->invoice) {
            $lines = self::invoiceLines($order->invoice);
        }
        $lines = array_map(fn ($l) => ['product_id' => $l['product_id'] ?? null, 'name' => $l['name'], 'quantity' => $l['quantity'] ?? 1, 'modifiers' => $l['modifiers'] ?? null, 'note' => $l['note'] ?? null], $lines);

        return self::build($order->branch->establishment, self::orderHead($order), $lines, $station);
    }

    /**
     * ملصقات تذكرة واحدة (الطباعة التلقائية في المطبخ): وحدات أصنافها فقط بترقيمها في الطلب كله،
     * فالإضافة اللاحقة تأخذ آخر الأرقام ولا يُعاد طبع ما طُبع قبلها.
     */
    public static function forTicket(KitchenTicket $ticket): array
    {
        return self::forTickets($ticket->order, [$ticket]);
    }

    /** ملصقات إرسال واحد (تذاكر الأقسام بالرقم نفسه) من نقطة البيع */
    public static function forTickets(RestaurantOrder $order, iterable $tickets): array
    {
        $all = self::forOrder($order);
        $want = [];
        foreach ($tickets as $t) {
            foreach ($t->items ?? [] as $i) {
                if (! empty($i['void'])) {
                    continue;
                }
                $k = self::key($i['name'], $i['mods'] ?? null, $i['note'] ?? null);
                $want[$k] = ($want[$k] ?? 0) + max(1, (int) ceil((float) $i['qty']));
            }
        }
        $picked = [];
        foreach (array_reverse($all['labels']) as $l) {
            if (($want[$l['key']] ?? 0) > 0) {
                $want[$l['key']]--;
                $picked[] = $l;
            }
        }
        $all['labels'] = array_reverse($picked);
        $all['seal'] = null;

        return $all;
    }

    /** ملصقات فاتورة (بيع مباشر من نقطة البيع): رأسها من طلب المطعم إن أغلقته الفاتورة */
    public static function forInvoice(Invoice $invoice): array
    {
        $invoice->loadMissing('items', 'party', 'establishment');
        $order = $invoice->restaurant_order_id ? RestaurantOrder::query()->with('party', 'diningTable')->find($invoice->restaurant_order_id) : null;
        $head = $order ? self::orderHead($order) : [
            'customer' => $invoice->party?->name, 'number' => (string) $invoice->number, 'service' => null, 'place' => null,
            'at' => $invoice->issued_at ?? $invoice->created_at, 'code' => (string) $invoice->number, 'notes' => null, 'takeaway' => false,
        ];

        return self::build($invoice->establishment, $head, self::invoiceLines($invoice));
    }

    /** ملصقات طلب المتجر الإلكتروني */
    public static function forOnline(OnlineOrder $order): array
    {
        $order->loadMissing('items', 'party');
        $est = Establishment::find($order->establishment_id);
        $head = [
            'customer' => $order->customer_name ?? $order->party?->name, 'number' => (string) $order->number, 'service' => null, 'place' => null,
            'at' => $order->created_at, 'code' => (string) $order->number, 'notes' => $order->notes ?? null, 'takeaway' => true,
        ];
        $lines = $order->items->map(fn ($i) => ['product_id' => $i->product_id, 'name' => $i->name, 'quantity' => (float) $i->quantity, 'modifiers' => $i->modifiers, 'note' => $i->note ?? null])->all();

        return self::build($est, $head, $lines);
    }

    /** معاينة الإعدادات: طلب نموذجي فيه 3 أكواب وعلبة واحدة */
    public static function sample(Establishment $est): array
    {
        $head = ['customer' => __('سارة'), 'number' => '#27', 'service' => __('سفري'), 'place' => null, 'at' => now(), 'code' => 'O27', 'notes' => null, 'takeaway' => true];
        $lines = [
            ['name' => __('لاتيه'), 'quantity' => 2, 'pack' => 'cup', 'modifiers' => [['name' => __('حليب الشوفان')], ['name' => __('وسط')]], 'note' => __('سكر قليل')],
            ['name' => __('موكا مثلجة'), 'quantity' => 1, 'pack' => 'cup'],
            ['name' => __('كرواسون زعتر'), 'quantity' => 1, 'pack' => 'box', 'note' => __('ساخن')],
        ];

        return self::build($est, $head, $lines);
    }

    /** رمز الباركود لطلب المطعم: يمسحه المطبخ فيعلّمه جاهزًا، أو يسلّمه إن كان جاهزًا */
    public static function code(RestaurantOrder $order): string
    {
        return 'O'.$order->id;
    }

    private static function orderHead(RestaurantOrder $order): array
    {
        return [
            'customer' => ($order->delivery['name'] ?? null) ?: $order->party?->name, 'number' => '#'.$order->number,
            'service' => $order->serviceLabel(), 'place' => $order->service === 'dine_in' ? $order->place() : null,
            'at' => $order->created_at, 'code' => self::code($order), 'notes' => $order->notes, 'takeaway' => $order->service !== 'dine_in',
        ];
    }

    private static function invoiceLines(Invoice $invoice): array
    {
        return $invoice->items->map(fn ($i) => ['product_id' => $i->product_id, 'name' => $i->name, 'quantity' => (float) $i->quantity, 'modifiers' => $i->modifiers, 'note' => $i->note ?? null])->all();
    }

    private static function key(string $name, ?string $mods, ?string $note): string
    {
        return $name.'|'.($mods ?? '').'|'.($note ?? '');
    }

    /**
     * @param  list<array{product_id?:int|null,name:string,quantity:float|int,modifiers?:array|null,note?:string|null,pack?:string}>  $lines
     */
    private static function build(?Establishment $est, array $head, array $lines, int|string|null $station = null): array
    {
        $ids = array_values(array_unique(array_filter(array_map(fn ($l) => (int) ($l['product_id'] ?? 0), $lines))));
        $products = $ids ? Product::with('category:id,name,skip_kitchen,packaging,kitchen_station_id')->whereIn('id', $ids)->get(['id', 'sku', 'category_id'])->keyBy('id') : collect();
        $units = [];
        foreach ($lines as $l) {
            $p = $products[(int) ($l['product_id'] ?? 0)] ?? null;
            if ($p?->sku === 'DELIVERY') {
                continue;
            }
            $pack = $l['pack'] ?? self::pack($p?->category);
            if ($pack === 'none') {
                continue;
            }
            $qty = (float) $l['quantity'];
            if ($qty <= 0) {
                continue;
            }
            // الموزون (1.5 كجم) ملصق واحد بكميته، والعدد الصحيح ملصق لكل وحدة
            $whole = abs($qty - round($qty)) < 0.0005;
            $mods = Modifiers::text($l['modifiers'] ?? null) ?: null;
            $note = trim((string) ($l['note'] ?? '')) ?: null;
            for ($i = 0, $n = $whole ? (int) round($qty) : 1; $i < $n && count($units) < self::MAX; $i++) {
                $units[] = [
                    'name' => $l['name'], 'mods' => $mods, 'note' => $note, 'pack' => $pack, 'qty' => $whole ? null : rtrim(rtrim(number_format($qty, 3, '.', ''), '0'), '.'),
                    'station' => $p?->category?->kitchen_station_id, 'key' => self::key($l['name'], $mods, $note),
                ];
            }
        }
        $total = count($units);
        foreach ($units as $i => &$u) {
            $u['n'] = $i + 1;
        }
        unset($u);
        if ($station !== null) {
            $units = array_values(array_filter($units, fn ($u) => $station === 'main' ? ! $u['station'] : (int) $u['station'] === (int) $station));
        }
        $s = self::settings($est);
        $terms = $est && $s['logo'] ? InvoiceTerms::for($est, true) : [];

        return [
            'head' => $head + ['store' => $est?->name, 'logo' => $terms['logo'] ?? null],
            'labels' => $units, 'total' => $total, 'size' => $s['size'],
            // ملصق إغلاق الكيس: للسفري والتوصيل، بعدد ما في الطلب
            'seal' => $s['seal'] && $head['takeaway'] && $total && $station === null ? ['count' => $total] : null,
        ];
    }
}
