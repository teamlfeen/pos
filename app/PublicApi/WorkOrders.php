<?php

namespace App\PublicApi;

use App\Models\Establishment;
use App\Models\Product;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\WorkOrderService;
use App\Support\Currency;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * أوامر العمل (الصيانة والورش والخياطة) في الواجهة البرمجية العامة (TAS-3371، المرحلة 4).
 * الإنشاء والتعديل وتغيير الحالة تمر بـ WorkOrderService كما في الشاشة: تقرير الفني قبل «جاهز»، والتحصيل قبل «مُسلَّم».
 */
class WorkOrders
{
    public function __construct(private Establishment $est) {}

    public function query()
    {
        return WorkOrder::query()->where('work_orders.establishment_id', $this->est->id);
    }

    public function find(string $id): WorkOrder
    {
        return $this->query()->where('public_id', $id)->first() ?? throw ApiError::notFound('work_order');
    }

    public function present(WorkOrder $o): array
    {
        $o->loadMissing(['branch:id,public_id', 'party:id,public_id,name,phone', 'location:id,public_id', 'technician:id,public_id,name', 'invoiceRequest.invoice:id,public_id']);
        $products = Product::withTrashed()->whereIn('id', array_column($o->items ?? [], 'product_id'))->get(['id', 'public_id', 'name'])->keyBy('id');

        return [
            'id' => $o->public_id, 'object' => 'work_order', 'number' => $o->number, 'queue_number' => $o->queue_no, 'status' => $o->status, 'kind' => $o->kind,
            'branch' => $o->branch?->public_id, 'service_center' => $o->location?->public_id,
            'customer' => $o->party?->public_id, 'customer_name' => $o->party?->name ?? $o->customer_name, 'customer_phone' => $o->phone(),
            'item' => $o->item, 'identifier' => $o->identifier, 'problem' => $o->problem, 'report' => $o->report, 'notes' => $o->notes,
            'tasks' => $o->tasks ?: [],
            'items' => array_map(fn ($i) => ['product' => $products[$i['product_id']]->public_id ?? null, 'name' => $products[$i['product_id']]->name ?? null,
                'quantity' => (float) $i['quantity'], 'price' => isset($i['price']) ? Catalog::money($i['price']) : null, 'discount' => Catalog::money($i['discount'] ?? 0)], $o->items ?? []),
            'items_total' => Catalog::money($o->itemsTotal()), 'estimate' => $o->estimate !== null ? Catalog::money($o->estimate) : null,
            'currency' => Currency::code($this->est->currency), 'promised_on' => $o->promised_on?->toDateString(),
            'technician' => $o->technician ? ['id' => $o->technician->public_id, 'name' => $o->technician->name] : null,
            'invoice' => $o->invoiceRequest?->invoice?->public_id,
            'approved_at' => $o->approved_at?->toIso8601ZuluString(), 'started_at' => $o->started_at?->toIso8601ZuluString(),
            'ready_at' => $o->ready_at?->toIso8601ZuluString(), 'delivered_at' => $o->delivered_at?->toIso8601ZuluString(),
            'created_at' => $o->created_at?->toIso8601ZuluString(), 'updated_at' => $o->updated_at?->toIso8601ZuluString(),
        ];
    }

    public function create(array $in, Catalog $catalog, Customers $customers, User $actor): WorkOrder
    {
        $d = Validator::make($in, $this->rules() + [
            'branch' => ['required', 'string', 'max:40'], 'kind' => ['nullable', Rule::in(array_keys(WorkOrder::KINDS))],
            'service_center' => ['nullable', 'string', 'max:40'], 'customer' => ['nullable', 'string', 'max:40'],
            'customer_name' => ['nullable', 'string', 'max:120'], 'customer_phone' => ['nullable', 'string', 'max:20'],
            'item' => ['required', 'string', 'max:150'], 'problem' => ['required', 'string', 'max:1000'],
        ])->validate();
        $inv = new Inventory($this->est);
        $data = $this->data($d, $catalog) + [
            'branch_id' => $inv->branches()->where('public_id', $d['branch'])->value('id') ?? throw ApiError::notFound('branch'),
            'location_id' => filled($d['service_center'] ?? null) ? $inv->findLocation($d['service_center'], 'service_center')->id : null,
            'party_id' => filled($d['customer'] ?? null) ? $customers->find($d['customer'])->id : null,
            'kind' => $d['kind'] ?? null, 'customer_name' => $d['customer_name'] ?? null, 'customer_phone' => $d['customer_phone'] ?? null,
        ];

        return $this->renamed(fn () => app(WorkOrderService::class)->create($data, $actor));
    }

    public function update(WorkOrder $o, array $in, Catalog $catalog, User $actor): WorkOrder
    {
        if (! $o->isOpen()) {
            throw new ApiError(409, 'invalid_request_error', 'work_order_closed', __('لا يمكن تعديل أمر مُسلَّم أو ملغي.'));
        }
        $d = Validator::make($in, $this->rules() + ['item' => ['sometimes', 'string', 'max:150'], 'problem' => ['sometimes', 'string', 'max:1000'],
            'report' => ['nullable', 'string', 'max:2000']])->validate();

        return $this->renamed(fn () => app(WorkOrderService::class)->update($o, $this->data($d, $catalog), $actor));
    }

    public function setStatus(WorkOrder $o, array $in, User $actor): WorkOrder
    {
        $d = Validator::make($in, ['status' => ['required', Rule::in(array_keys(WorkOrder::STATUSES))]])->validate();

        return app(WorkOrderService::class)->setStatus($o, $d['status'], $actor);
    }

    private function rules(): array
    {
        return [
            'identifier' => ['nullable', 'string', 'max:60'], 'notes' => ['nullable', 'string', 'max:1000'],
            'estimate' => ['nullable', 'numeric', 'min:0', 'max:9999999'], 'promised_on' => ['nullable', 'date_format:Y-m-d'],
            'tasks' => ['nullable', 'array', 'max:30'], 'tasks.*.type' => ['nullable', Rule::in(array_keys(WorkOrder::TASK_TYPES))], 'tasks.*.text' => ['required', 'string', 'max:300'],
            'items' => ['nullable', 'array', 'max:100'], 'items.*.product' => ['required', 'string', 'max:40'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:99999'], 'items.*.price' => ['nullable', 'numeric', 'min:0'], 'items.*.discount' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    /** الحقول المرسلة فقط (الغائب يبقى كما هو)، والأصناف بمعرّفها العام */
    private function data(array $d, Catalog $catalog): array
    {
        $out = array_intersect_key($d, array_flip(['identifier', 'notes', 'estimate', 'promised_on', 'tasks', 'item', 'problem', 'report']));
        if (array_key_exists('items', $d)) {
            $out['items'] = array_map(fn ($i) => ['product_id' => $catalog->findProduct($i['product'])->id, 'quantity' => $i['quantity'],
                'price' => $i['price'] ?? null, 'discount' => $i['discount'] ?? 0], $d['items'] ?? []);
        }

        return $out;
    }

    /** أسماء حقول الخدمة الداخلية إلى أسماء الواجهة البرمجية في رسالة الخطأ */
    private function renamed(callable $fn): WorkOrder
    {
        try {
            return $fn();
        } catch (ValidationException $e) {
            $map = ['location_id' => 'service_center', 'party_id' => 'customer', 'branch_id' => 'branch', 'technician_id' => 'technician'];
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($m, $k) => [$map[$k] ?? $k => $m])->all());
        }
    }
}
