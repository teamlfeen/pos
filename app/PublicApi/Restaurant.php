<?php

namespace App\PublicApi;

use App\Models\Branch;
use App\Models\DiningTable;
use App\Models\Establishment;
use App\Models\KitchenTicket;
use App\Models\Product;
use App\Models\RestaurantOrder;
use App\Models\User;
use App\Services\Modifiers;
use App\Services\RestaurantOrders;
use App\Support\Currency;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * المطعم في الواجهة البرمجية العامة (TAS-3371، المرحلة 4): الطاولات وإشغالها، وطلبات المطعم بتذاكر مطبخها، وتقديم التذكرة من شاشة مطبخ خارجية.
 * طلبات الزبائن من القنوات الخارجية تدخل من POST /orders فتصل المطبخ كطلبات المتجر.
 */
class Restaurant
{
    public function __construct(private Establishment $est) {}

    public function tables()
    {
        return DiningTable::query()->where('dining_tables.establishment_id', $this->est->id);
    }

    public function orders()
    {
        return RestaurantOrder::query()->where('restaurant_orders.establishment_id', $this->est->id);
    }

    public function tickets()
    {
        return KitchenTicket::query()->where('kitchen_tickets.establishment_id', $this->est->id);
    }

    public function findOrder(string $id): RestaurantOrder
    {
        return $this->orders()->where('public_id', $id)->first() ?? throw ApiError::notFound('restaurant_order');
    }

    public function findTicket(string $id): KitchenTicket
    {
        return $this->tickets()->where('public_id', $id)->first() ?? throw ApiError::notFound('kitchen_ticket');
    }

    public function table(DiningTable $t, ?string $openOrder = null): array
    {
        $t->loadMissing('branch:id,public_id', 'floor', 'section');

        // الطابق والقسم والسعة والنوع (TAS-3616)، و«area» اسم القسم للتوافق مع التكاملات القائمة
        return ['id' => $t->public_id, 'object' => 'dining_table', 'name' => $t->name, 'area' => $t->section?->name, 'seats' => (int) $t->seats,
            'min_seats' => $t->min_seats ? (int) $t->min_seats : null, 'kind' => $t->effectiveKind(), 'shape' => $t->shape,
            'floor' => $t->floor ? ['id' => $t->floor->public_id, 'name' => $t->floor->name, 'name_en' => $t->floor->name_en] : null,
            'section' => $t->section ? ['id' => $t->section->public_id, 'name' => $t->section->name, 'name_en' => $t->section->name_en, 'kind' => $t->section->kind] : null,
            'branch' => $t->branch?->public_id, 'active' => (bool) $t->is_active,
            // منطقة الجلوس بلا ترقيم (TAS-3937) تأخذ طلبات كثيرة معًا فلا تُشغل
            'open_seating' => (bool) $t->open_seating, 'occupied' => ! $t->open_seating && $openOrder !== null, 'open_order' => $t->open_seating ? null : $openOrder];
    }

    /** الطلب المفتوح على كل طاولة: [dining_table_id => public_id] */
    public function occupancy(): array
    {
        return $this->orders()->where('status', 'open')->whereNotNull('dining_table_id')->orderBy('id')->pluck('public_id', 'dining_table_id')->all();
    }

    public function order(RestaurantOrder $o): array
    {
        $o->loadMissing(['branch:id,public_id', 'diningTable:id,public_id', 'party:id,public_id', 'invoice:id,public_id', 'onlineOrder:id,public_id', 'tickets']);
        $products = Product::withTrashed()->whereIn('id', array_column($o->items ?? [], 'product_id'))->pluck('public_id', 'id');

        return [
            'id' => $o->public_id, 'object' => 'restaurant_order', 'number' => (int) $o->number, 'service' => $o->service, 'status' => $o->status,
            'branch' => $o->branch?->public_id, 'table' => $o->diningTable?->public_id, 'seat_label' => $o->seat_label, 'guests' => $o->guests !== null ? (int) $o->guests : null,
            'customer' => $o->party?->public_id, 'order' => $o->onlineOrder?->public_id, 'invoice' => $o->invoice?->public_id,
            'items' => array_map(fn ($i) => ['product' => $products[$i['product_id']] ?? null, 'name' => $i['name'] ?? null, 'unit' => $i['unit'] ?? null,
                'quantity' => (float) $i['quantity'], 'sent' => (float) ($i['sent'] ?? $i['quantity']), 'price' => isset($i['price']) ? Catalog::money($i['price']) : null,
                'note' => $i['note'] ?? null, 'modifiers' => Modifiers::text($i['modifiers'] ?? null) ?: null], $o->items ?? []),
            'total' => Catalog::money($o->total), 'currency' => Currency::code($this->est->currency), 'notes' => $o->notes,
            'scheduled' => (bool) $o->held, 'release_at' => $o->release_at?->toIso8601ZuluString(),
            'kitchen_tickets' => $o->tickets->sortBy('seq')->map(fn ($t) => $this->ticket($t, false))->values()->all(),
            'closed_at' => $o->closed_at?->toIso8601ZuluString(), 'created_at' => $o->created_at?->toIso8601ZuluString(), 'updated_at' => $o->updated_at?->toIso8601ZuluString(),
        ];
    }

    public function ticket(KitchenTicket $t, bool $withOrder = true): array
    {
        $out = ['id' => $t->public_id, 'object' => 'kitchen_ticket', 'seq' => (int) $t->seq, 'status' => $t->status,
            'items' => array_map(fn ($i) => ['name' => $i['name'] ?? null, 'unit' => $i['unit'] ?? null, 'quantity' => (float) ($i['qty'] ?? 0),
                'note' => $i['note'] ?? null, 'modifiers' => $i['mods'] ?? null, 'void' => ! empty($i['void'])], $t->items ?? []),
            'started_at' => $t->started_at?->toIso8601ZuluString(), 'ready_at' => $t->ready_at?->toIso8601ZuluString(),
            'served_at' => $t->served_at?->toIso8601ZuluString(), 'created_at' => $t->created_at?->toIso8601ZuluString()];
        if ($withOrder) {
            $t->loadMissing('order:id,public_id,number,service');
            $out = ['id' => $out['id'], 'object' => $out['object'], 'restaurant_order' => $t->order?->public_id, 'order_number' => $t->order ? (int) $t->order->number : null,
                'service' => $t->order?->service, 'branch' => Branch::whereKey($t->branch_id)->value('public_id')] + $out;
        }

        return $out;
    }

    /** نقل التذكرة إلى الحالة التالية (أو المحددة): قيد التحضير ← جاهز ← قُدّم، ويُبلَّغ الصندوق والزبون بالجاهزية كما في شاشة المطبخ */
    public function advance(KitchenTicket $t, array $in, User $actor): KitchenTicket
    {
        $d = Validator::make($in, ['status' => ['nullable', Rule::in(array_keys(KitchenTicket::STATUSES))]])->validate();
        if ($t->status === 'served') {
            throw new ApiError(409, 'invalid_request_error', 'ticket_served', __('قُدّمت هذه التذكرة.'), 'status');
        }

        return app(RestaurantOrders::class)->advance($t, $d['status'] ?? null, $actor);
    }
}
