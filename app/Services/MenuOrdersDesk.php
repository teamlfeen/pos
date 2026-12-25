<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\RestaurantOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * صفحة طلبات المنيو (TAS-3924): «طلب جديد» من الموظف على طاولة أو بالهاتف (استلام، أو سفري، أو توصيل) يُحفظ طلبَ مطعم
 * ويصل المطبخ كطلب نقطة البيع، وتحصيل الطلب في فرع بلا محل على صندوق القناة بلا وردية ولا نقطة بيع.
 */
class MenuOrdersDesk
{
    public function __construct(private readonly RestaurantOrders $orders, private readonly SaleService $sales) {}

    /** صندوق طلبات الفرع: صندوق القناة لفرع بلا محل، وإلا صندوق بوردية مفتوحة، وإلا أول صندوق فعّال */
    public static function register(Branch $branch): CashRegister
    {
        return CashRegister::forOrders($branch)
            ?? CashRegister::with('branch.establishment')->where('branch_id', $branch->id)->where('is_active', true)->whereHas('openSession')->orderBy('id')->first()
            ?? CashRegister::with('branch.establishment')->where('branch_id', $branch->id)->where('is_active', true)->orderBy('id')->first()
            ?? throw ValidationException::withMessages(['branch_id' => __('لا يوجد صندوق في :branch.', ['branch' => $branch->name])]);
    }

    /**
     * @param  array{service:string, table_id?:?int, guests?:?int, party_id?:?int, name?:?string, phone?:?string, address?:?string, time?:?string, delivery_fee?:?float, notes?:?string,
     *     items:list<array{product_id:int, unit_id?:?int, quantity:float, note?:?string}>}  $data
     * @return array{0: RestaurantOrder, 1: list<\App\Models\KitchenTicket>}
     */
    public function place(User $user, Branch $branch, array $data): array
    {
        $register = self::register($branch);
        $register->loadMissing('branch.establishment');
        $est = $register->branch->establishment;
        $service = $data['service'];
        $party = filled($data['party_id'] ?? null) ? Party::where('establishment_id', $est->id)->where('is_customer', true)->find($data['party_id']) : null;
        $phone = filled($data['phone'] ?? null) ? (OnlineOrderService::phone($data['phone']) ?? throw ValidationException::withMessages(['phone' => \App\Support\Countries::invalidMessage()])) : null;
        // العميل حقل واحد في النافذة (TAS-3932): الاستلام والتوصيل يحتاجان عميلًا بجواله (name/phone تبقى مقبولة للتوافق)
        if (in_array($service, RestaurantOrder::CONTACT, true) && ! $phone && blank($party?->phone)) {
            throw ValidationException::withMessages(['party_id' => $party ? __('أضف جوال العميل من «تعديل البيانات» في حقل العميل.') : __('اختر العميل أو أضفه بجواله للاستلام والتوصيل.')]);
        }
        if ($service === 'delivery' && blank($data['address'] ?? null) && ! $party) {
            throw ValidationException::withMessages(['address' => __('اكتب عنوان التوصيل.')]);
        }
        if (! $party && $phone) {
            $party = Party::firstOrCreate(['establishment_id' => $est->id, 'is_customer' => true, 'phone' => $phone],
                ['kind' => 'individual', 'name' => trim((string) ($data['name'] ?? '')) ?: $phone, 'notes' => 'من طلبات المنيو']);
        }
        $lines = [];
        foreach ($data['items'] ?? [] as $i) {
            if ((int) ($i['product_id'] ?? 0) && (float) ($i['quantity'] ?? 0) > 0) {
                $lines[] = array_filter(['product_id' => (int) $i['product_id'], 'unit_id' => ($i['unit_id'] ?? null) ? (int) $i['unit_id'] : null, 'quantity' => round((float) $i['quantity'], 3),
                    'note' => filled($i['note'] ?? null) ? mb_substr(trim($i['note']), 0, 200) : null], fn ($v) => $v !== null);
            }
        }
        if (! $lines) {
            throw ValidationException::withMessages(['items' => __('أضف صنفًا واحدًا على الأقل.')]);
        }
        $fee = $service === 'delivery' ? round(max(0, (float) ($data['delivery_fee'] ?? 0)), 2) : 0.0;
        if ($fee > 0) {
            $lines[] = ['product_id' => OnlineOrderService::deliveryProduct($est->id)->id, 'quantity' => 1, 'price' => $fee];
        }
        // الإجمالي بتسعير البيع نفسه (سعر الفرع، وقائمة العميل، والعروض)، لا من المتصفح
        $priced = $this->sales->priceLines($est, $lines, $branch->id, PriceLists::resolve($est->id, $party, $branch->id));
        $contact = in_array($service, RestaurantOrder::CONTACT, true) ? array_filter(['name' => trim((string) ($data['name'] ?? '')) ?: $party?->name, 'phone' => $phone ?? $party?->phone,
            'address' => $data['address'] ?? null, 'time' => $data['time'] ?? null]) : null;

        return $this->orders->save($user, $register, [
            'service' => $service, 'table_id' => $data['table_id'] ?? null, 'guests' => $data['guests'] ?? null, 'party_id' => $party?->id,
            'items' => $lines, 'total' => round(array_sum(array_column($priced, 'line_total')), 2),
            'notes' => filled($data['notes'] ?? null) ? mb_substr(trim($data['notes']), 0, 500) : null,
        ] + ($contact !== null ? ['delivery' => $contact] : []));
    }

    /**
     * تحصيل طلب مطعم في فرع بلا محل (TAS-3923/TAS-3924): فاتورته على صندوق القناة بأصنافه وأسعاره، نقدًا في نقدية الفرع
     * أو تحويلًا إلى حسابه البنكي، ثم يُغلق الطلب ويصل المطبخ ما لم يصله.
     */
    public function complete(RestaurantOrder $order, User $user, string $method, ?int $accountId = null, ?string $reference = null): Invoice
    {
        $order->loadMissing('branch.establishment');
        $register = CashRegister::forOrders($order->branch)
            ?? throw ValidationException::withMessages(['order' => __('حصّل الطلب من نقطة البيع في :branch.', ['branch' => $order->branch->name])]);
        if ($order->status !== 'open' || $order->awaitsDelivery()) {
            throw ValidationException::withMessages(['order' => __('الطلب رقم :n لا ينتظر التحصيل.', ['n' => $order->number])]);
        }
        $items = array_map(fn ($i) => array_filter(['product_id' => $i['product_id'], 'unit_id' => $i['unit_id'] ?? null, 'quantity' => $i['quantity'], 'price' => $i['price'] ?? null,
            'discount' => $i['discount'] ?? null, 'note' => $i['note'] ?? null, 'modifiers' => isset($i['modifiers']) ? Modifiers::ids($i['modifiers']) : null], fn ($v) => $v !== null), $order->items ?? []);
        $total = round(array_sum(array_column($this->sales->priceLines($order->branch->establishment, $items, (int) $order->branch_id, PriceLists::resolve($order->establishment_id, $order->party, (int) $order->branch_id)), 'line_total')), 2);
        $payment = ['method' => $method, 'amount' => $total] + ($method === 'transfer' ? ['financial_account_id' => $accountId, 'reference' => $reference] : []);

        return DB::transaction(function () use ($order, $user, $register, $items, $payment) {
            $invoice = $this->sales->create($register, ['party_id' => $order->party_id, 'type' => 'simplified', 'items' => $items, 'payments' => [$payment],
                'notes' => trim('طلب المنيو رقم '.$order->number.($order->notes ? ' — '.$order->notes : ''))], $user);
            $this->orders->settle($invoice, $user, $register, ['order_id' => $order->id, 'revision' => $order->revision, 'service' => $order->service, 'table_id' => $order->dining_table_id,
                'guests' => $order->guests, 'items' => $items]);

            return $invoice;
        });
    }
}
