<?php

namespace App\Services;

use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\User;
use App\Support\StoreDomain;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * الشراء المسبق (TAS-2878): منتج يُطلب قبل وصوله.
 * - الإعداد على الصنف (أو على قالبه للمتغيرات): موعد الوصول المتوقع، وطريقة الدفع، ونسبة العربون، وحد الكمية.
 * - الطلب الذي فيه منتج مسبق يبقى «طلب مسبق» (لا يحجز مخزونًا ولا يصل إلى التجهيز) حتى يضغط التاجر «وصل المنتج»،
 *   فيصير «جديدًا» كباقي الطلبات ويصل العميل تنبيه.
 * - الدفع: كامل إلكترونيًا عند الطلب، أو عربون إلكتروني والباقي عند الاستلام، أو كله عند الاستلام.
 *   بلا دفع إلكتروني في المتجر يصير الدفع عند الاستلام.
 */
class Preorders
{
    public const PAY = [
        'full' => 'الدفع كاملًا عند الطلب',
        'deposit' => 'عربون عند الطلب والباقي عند الاستلام',
        'later' => 'الدفع كاملًا عند الاستلام',
    ];

    /** طلبات تحسب من حد الكمية (لم تُلغَ ولم تصل بعد) */
    public const OPEN = ['preorder', 'pending_payment'];

    /** الصنف الذي يحمل الإعداد: القالب للمتغير */
    public static function head(Product $p): Product
    {
        return $p->parent_id ? ($p->parent ?? Product::withTemplates()->find($p->parent_id) ?? $p) : $p;
    }

    public static function on(Product $p): bool
    {
        return (bool) self::head($p)->preorder;
    }

    /** إعداد الصنف للمتجر: null = ليس مسبقًا */
    public static function info(Product $p, ?OnlineStore $store = null): ?array
    {
        $h = self::head($p);
        if (! $h->preorder) {
            return null;
        }
        $pay = self::payMode($h, $store);

        return [
            'eta' => $h->preorder_eta?->toDateString(),
            'eta_label' => $h->preorder_eta ? self::etaLabel($h->preorder_eta) : null,
            'pay' => $pay,
            'pct' => $pay === 'deposit' ? (int) $h->preorder_deposit : null,
        ];
    }

    /** طريقة الدفع الفعلية: الكامل والعربون يحتاجان دفعًا إلكترونيًا في المتجر */
    public static function payMode(Product $head, ?OnlineStore $store): string
    {
        $mode = array_key_exists($head->preorder_pay, self::PAY) ? $head->preorder_pay : 'full';
        if ($mode === 'deposit' && ! ((int) $head->preorder_deposit > 0 && (int) $head->preorder_deposit < 100)) {
            $mode = 'full';
        }
        static $online = null; // لكل كائن متجر في الطلب نفسه (WeakMap لا يبقى بعده)
        $online ??= new \WeakMap;
        if ($mode !== 'later' && $store && ! ($online[$store] ??= (bool) app(StorePayments::class)->methods($store))) {
            return 'later';
        }

        return $mode;
    }

    public static function etaLabel(Carbon $eta): string
    {
        return $eta->copy()->locale(app()->getLocale())->translatedFormat('j F Y');
    }

    /**
     * الكمية المتبقية من حد كل صنف مسبق (بالوحدة الأساسية)؛ الصنف بلا حد لا يظهر في النتيجة.
     *
     * @param  list<int>  $productIds
     * @return array<int, float>
     */
    public static function remaining(array $productIds, ?int $exceptOrderId = null): array
    {
        $products = Product::withTemplates()->with('parent')->whereIn('id', $productIds)->get();
        $limited = $products->filter(fn (Product $p) => self::on($p) && self::head($p)->preorder_limit !== null);
        if ($limited->isEmpty()) {
            return [];
        }
        // الحد على القالب يشمل كل متغيراته
        $heads = $limited->map(fn (Product $p) => self::head($p)->id)->unique()->values()->all();
        $used = DB::table('online_order_items as i')->join('online_orders as o', 'o.id', '=', 'i.online_order_id')->join('products as p', 'p.id', '=', 'i.product_id')
            ->whereIn('o.status', self::OPEN)->where('o.preorder', true)
            ->when($exceptOrderId, fn ($q) => $q->where('o.id', '!=', $exceptOrderId))
            ->where(fn ($q) => $q->whereIn('p.id', $heads)->orWhereIn('p.parent_id', $heads))
            ->selectRaw('COALESCE(p.parent_id, p.id) as head, SUM(i.quantity * i.unit_factor) as qty')->groupByRaw('COALESCE(p.parent_id, p.id)')
            ->pluck('qty', 'head');

        return $limited->mapWithKeys(fn (Product $p) => [$p->id => max(0.0, round((float) self::head($p)->preorder_limit - (float) ($used[self::head($p)->id] ?? 0), 3))])->all();
    }

    /**
     * فحص أسطر الطلب: هل فيه منتج مسبق، وحد الكمية، وطريقة الدفع المطلوبة.
     *
     * @return array{preorder: bool, eta: ?string, pay: ?string, deposit: float}  deposit = مبلغ العربون (0 = لا عربون)
     */
    public static function check(OnlineStore $store, array $lines, ?string $payment): array
    {
        $pre = array_values(array_filter($lines, fn ($l) => self::on($l['product'])));
        if (! $pre) {
            return ['preorder' => false, 'eta' => null, 'pay' => null, 'deposit' => 0.0];
        }
        $left = self::remaining(array_map(fn ($l) => $l['product']->id, $pre));
        $need = [];
        foreach ($pre as $l) {
            $h = self::head($l['product']);
            $need[$h->id] = ($need[$h->id] ?? 0) + $l['quantity'] * $l['unit_factor'];
            if (isset($left[$l['product']->id]) && $need[$h->id] - $left[$l['product']->id] > 0.0001) {
                throw ValidationException::withMessages(['items' => $left[$l['product']->id] > 0
                    ? __('«:name»: بقي :qty فقط للطلب المسبق.', ['name' => $h->label(), 'qty' => Reservations::fmt($left[$l['product']->id])])
                    : __('«:name»: اكتملت الطلبات المسبقة.', ['name' => $h->label()])]);
            }
        }
        // الأشد: كامل ثم عربون ثم عند الاستلام، وأبعد موعد وصول
        $modes = array_map(fn ($l) => self::payMode(self::head($l['product']), $store), $pre);
        $mode = in_array('full', $modes, true) ? 'full' : (in_array('deposit', $modes, true) ? 'deposit' : 'later');
        if ($mode !== 'later' && ! $payment) {
            throw ValidationException::withMessages(['payment' => __('الطلب المسبق يُدفع إلكترونيًا عند الطلب — اختر طريقة الدفع.')]);
        }
        $deposit = 0.0;
        if ($mode === 'deposit' && $payment) {
            // العربون على المنتجات المسبقة بنسبة كل منها، وباقي السلة والتوصيل عند الاستلام
            foreach ($pre as $l) {
                $h = self::head($l['product']);
                $pct = self::payMode($h, $store) === 'deposit' ? (int) $h->preorder_deposit : 100;
                $deposit += (float) $l['line_total'] * $pct / 100;
            }
            $deposit = round($deposit, 2);
        }
        $etas = array_filter(array_map(fn ($l) => self::head($l['product'])->preorder_eta?->toDateString(), $pre));

        return ['preorder' => true, 'eta' => $etas ? max($etas) : null, 'pay' => $mode, 'deposit' => $deposit];
    }

    /** طلبات الشراء المسبق المفتوحة لكل صنف (للوحة التاجر) */
    public static function summary(int $establishmentId): Collection
    {
        $rows = DB::table('online_order_items as i')->join('online_orders as o', 'o.id', '=', 'i.online_order_id')->join('products as p', 'p.id', '=', 'i.product_id')
            ->where('o.establishment_id', $establishmentId)->where('o.status', 'preorder')
            ->selectRaw('COALESCE(p.parent_id, p.id) as head, COUNT(DISTINCT o.id) as orders, SUM(i.quantity * i.unit_factor) as qty')->groupByRaw('COALESCE(p.parent_id, p.id)')
            ->get()->keyBy('head');
        $heads = Product::withTemplates()->where('establishment_id', $establishmentId)
            ->where(fn ($q) => $q->where('preorder', true)->orWhereIn('id', $rows->keys()->all()))->orderBy('name')->get();

        return $heads->map(fn (Product $p) => ['product' => $p, 'orders' => (int) ($rows[$p->id]->orders ?? 0), 'qty' => (float) ($rows[$p->id]->qty ?? 0)]);
    }

    /**
     * وصل المنتج: يتوقف الشراء المسبق للصنف، وكل طلب مسبق لم يبقَ فيه منتج مسبق يصير «جديدًا» ويصل العميل تنبيه.
     * يرجع عدد الطلبات التي تحوّلت.
     */
    public function arrive(Product $head, User $user): int
    {
        $head = self::head($head);
        abort_unless($head->establishment_id === $user->establishment_id, 404);
        $ids = [$head->id, ...Product::withTemplates()->where('parent_id', $head->id)->pluck('id')->all()];

        $moved = DB::transaction(function () use ($head, $ids) {
            $head->update(['preorder' => false]);
            $orders = OnlineOrder::with('items.product.parent')->where('establishment_id', $head->establishment_id)->where('status', 'preorder')
                ->whereHas('items', fn ($q) => $q->whereIn('product_id', $ids))->lockForUpdate()->get();
            $moved = [];
            foreach ($orders as $o) {
                if ($o->items->contains(fn ($i) => $i->product && self::on($i->product))) {
                    continue; // ينتظر منتجًا مسبقًا آخر
                }
                $o->update(['status' => 'new', 'preorder_arrived_at' => now()]);
                $moved[] = $o;
            }

            return $moved;
        });
        foreach ($moved as $o) {
            DB::afterCommit(fn () => self::notify($o));
        }

        return count($moved);
    }

    /** بعد الدفع الإلكتروني: الطلب المسبق ينتظر وصول المنتج، وإن كان قد وصل يصير جديدًا */
    public static function statusAfterPayment(OnlineOrder $order): string
    {
        if (! $order->preorder) {
            return 'new';
        }
        $order->loadMissing('items.product.parent');

        return $order->items->contains(fn ($i) => $i->product && self::on($i->product)) ? 'preorder' : 'new';
    }

    private static function notify(OnlineOrder $o): void
    {
        $o->loadMissing('store.establishment');
        if (! $o->store || ! $o->customer_phone) {
            return;
        }
        $url = StoreDomain::route('store.track', $o->public_token, true, $o->store->establishment);
        $vars = ['number' => $o->number, 'store' => $o->store->name, 'url' => $url];
        $text = \App\Support\MessageTexts::apply($o->store->establishment, 'preorder_ready', __('وصل طلبك المسبق :number من :store، ونجهّزه لك الآن: :url', $vars), $vars);
        rescue(fn () => Outbox::send($o->establishment_id, $o->customer_phone, $text, 'preorder_ready'));
    }
}
