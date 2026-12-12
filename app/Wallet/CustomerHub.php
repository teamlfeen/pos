<?php

namespace App\Wallet;

use App\Models\GiftCard;
use App\Models\Invoice;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\WorkOrder;
use App\Services\BranchesPage;
use App\Support\StoreDomain;
use App\Support\WorkOrderPrint;
use Illuminate\Support\Carbon;

/**
 * بطاقة العميل مركز خدمة (TAS-3364): آخر طلب وحالته، ورصيد بطاقات الهدية والقسائم، وروابط الخدمة خلف البطاقة
 * (تتبّع الطلب، والتواصل بشأنه، وطلباتي، وآخر فاتورة، وبطاقات الرصيد لإضافتها إلى المحفظة).
 */
final class CustomerHub
{
    /** الطلب المغلق (مكتمل أو ملغي) يبقى على البطاقة هذه المدة بعد آخر تحديث له */
    public const CLOSED_DAYS = 14;

    /** أقصى عدد لبطاقات الرصيد في روابط الخلف */
    public const MAX_CARDS = 3;

    /**
     * آخر طلب للعميل من المتجر الإلكتروني أو أوامر العمل: المفتوح دائمًا، والمغلق خلال CLOSED_DAYS فقط.
     *
     * @return array{type: string, id: int, number: string, status: string, label: string, open: bool, at: Carbon, url: ?string, contact: ?string, store: ?OnlineStore}|null
     */
    public static function lastOrder(Party $party): ?array
    {
        $online = OnlineOrder::with('store')->where('party_id', $party->id)->whereNotIn('status', OnlineOrder::UNPAID)->latest('updated_at')->latest('id')->first();
        $work = WorkOrder::where('party_id', $party->id)->latest('updated_at')->latest('id')->first();
        $candidates = array_filter([
            $online ? [
                'type' => 'online', 'id' => $online->id, 'number' => $online->number, 'status' => $online->status,
                // «سُلّم» للطلب الموصَّل، و«مكتمل» للاستلام
                'label' => $online->status === 'completed' && $online->fulfilment === 'delivery' ? __('سُلّم') : $online->statusLabel(),
                'open' => ! in_array($online->status, ['completed', 'cancelled'], true), 'at' => $online->updated_at,
                'url' => StoreDomain::route('store.track', $online->public_token, true, $party->establishment),
                'contact' => StoreDomain::route('store.order-contact', $online->public_token, true, $party->establishment),
                'store' => $online->store,
            ] : null,
            $work ? [
                'type' => 'work', 'id' => $work->id, 'number' => $work->number, 'status' => $work->status,
                'label' => __(WorkOrder::STATUSES[$work->status] ?? $work->status),
                'open' => ! in_array($work->status, ['delivered', 'cancelled'], true), 'at' => $work->updated_at,
                'url' => WorkOrderPrint::trackUrl($work), 'contact' => null, 'store' => null,
            ] : null,
        ]);
        usort($candidates, fn ($a, $b) => [$b['open'], $b['at']] <=> [$a['open'], $a['at']]);
        $order = $candidates[0] ?? null;

        return $order && ($order['open'] || $order['at']->gt(now()->subDays(self::CLOSED_DAYS))) ? $order : null;
    }

    /** نص الطلب على البطاقة: الحالة ثم الرقم («جاهز · #1024»)، والرقم معزول باتجاه LTR (LRI…PDI) لئلا تنقلب # في العربية */
    public static function orderText(?array $order): ?string
    {
        return $order ? $order['label'].' · '.self::isolate('#'.ltrim($order['number'], '#')) : null;
    }

    public static function isolate(string $ltr): string
    {
        return "\u{2066}".$ltr."\u{2069}";
    }

    /** رسالة شاشة القفل عند تغيّر حالة الطلب: «طلبك #1024: جاهز» */
    public static function notice(string $number, string $label): string
    {
        return __('طلبك :n: :status', ['n' => self::isolate('#'.ltrim($number, '#')), 'status' => $label]);
    }

    /** بطاقات الهدية والقسائم ورصيد الاسترجاع السارية للعميل، الأقرب انتهاءً أولًا */
    public static function cards(Party $party)
    {
        return GiftCard::where('party_id', $party->id)->where('status', 'active')->where('balance', '>', 0)
            ->where(fn ($q) => $q->whereNull('expires_on')->orWhereDate('expires_on', '>=', today()))
            ->orderByRaw('expires_on is null')->orderBy('expires_on')->orderBy('id')->get();
    }

    /**
     * روابط الخدمة خلف البطاقة بالترتيب: تتبّع الطلب، والتواصل بشأنه، وطلباتي، وآخر فاتورة، وبطاقات الرصيد.
     *
     * @return list<array{key: string, label: string, text: string, url: string}>
     */
    public static function links(Party $party, ?array $order, $cards): array
    {
        $est = $party->establishment;
        $links = [];
        if ($order && $order['url']) {
            $links[] = ['key' => 'track', 'label' => __('تتبّع الطلب'), 'text' => __('طلب :n: :status', ['n' => self::isolate('#'.ltrim($order['number'], '#')), 'status' => $order['label']]), 'url' => $order['url']];
        }
        if ($order && $order['contact'] && $order['open']) {
            $links[] = ['key' => 'order_contact', 'label' => __('التواصل مع المتجر'), 'text' => __('راسل المتجر بشأن طلبك'), 'url' => $order['contact']];
        }
        $store = $order['store'] ?? BranchesPage::store($est);
        if ($store) {
            $links[] = ['key' => 'my_orders', 'label' => __('طلباتي'), 'text' => __('كل طلباتك في المتجر'), 'url' => StoreDomain::route('store.orders', $store->slug, true, $est)];
        }
        $invoice = Invoice::where('party_id', $party->id)->where('kind', 'sale')->whereNotNull('public_token')->latest('id')->first(['id', 'number', 'public_token']);
        if ($invoice) {
            $links[] = ['key' => 'invoice', 'label' => __('آخر فاتورة'), 'text' => __('فاتورة :n', ['n' => $invoice->number]), 'url' => StoreDomain::route('invoices.public', $invoice->public_token, true, $est)];
        }
        foreach ($cards->take(self::MAX_CARDS) as $card) {
            $links[] = ['key' => 'card_'.$card->id, 'label' => __(GiftCard::TYPES[$card->type] ?? 'بطاقة هدية'),
                'text' => __('الرصيد :amount ر.س — أضفها إلى المحفظة', ['amount' => number_format((float) $card->balance, 2)]),
                'url' => StoreDomain::route('gift-cards.public', $card->public_token, true, $est)];
        }

        return $links;
    }
}
