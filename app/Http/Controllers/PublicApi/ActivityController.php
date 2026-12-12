<?php

namespace App\Http\Controllers\PublicApi;

use App\Models\Appointment;
use App\Models\KitchenTicket;
use App\Models\RestaurantOrder;
use App\Models\Shipment;
use App\Models\WorkOrder;
use App\PublicApi\Appointments;
use App\PublicApi\Cursor;
use App\PublicApi\Customers;
use App\PublicApi\Inventory;
use App\PublicApi\Restaurant;
use App\PublicApi\Shipping;
use App\PublicApi\WorkOrders;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** موارد الأنشطة (TAS-3371، المرحلة 4): الحجوزات، وأوامر العمل، والشحنات، والمطعم */
class ActivityController extends Controller
{
    private function since(string $column): array
    {
        return [$column => ['nullable', 'date']];
    }

    private function at(string $v): Carbon
    {
        return Carbon::parse($v)->tz(config('app.timezone'));
    }

    private function branchIds(Request $request, ?string $branch)
    {
        return (new Inventory($this->est($request)))->branches()->where('public_id', $branch)->select('id');
    }

    // ───────────── الحجوزات ─────────────

    private function appointments(Request $request): Appointments
    {
        return new Appointments($this->est($request));
    }

    public function bookingServices(Request $request): JsonResponse
    {
        $a = $this->appointments($request);

        return $this->json(Cursor::page($a->services(), $request, fn ($s) => $a->service($s)));
    }

    public function bookingService(Request $request, string $service): JsonResponse
    {
        $a = $this->appointments($request);

        return $this->json($a->service($a->findService($service)));
    }

    public function availability(Request $request, string $service): JsonResponse
    {
        $a = $this->appointments($request);

        return $this->json($a->availability($a->findService($service), $request->query()));
    }

    public function bookings(Request $request): JsonResponse
    {
        $f = Validator::make($request->query(), ['status' => ['nullable', Rule::in(array_keys(Appointment::STATUSES))], 'service' => ['nullable', 'string', 'max:40'],
            'branch' => ['nullable', 'string', 'max:40'], 'customer' => ['nullable', 'string', 'max:40'],
            'starts_since' => ['nullable', 'date'], 'starts_until' => ['nullable', 'date']] + $this->since('updated_since'))->validate();
        $a = $this->appointments($request);
        $q = $a->bookings()
            ->when(filled($f['status'] ?? null), fn ($q) => $q->where('status', $f['status']))
            ->when(filled($f['service'] ?? null), fn ($q) => $q->whereIn('bookable_service_id', $a->services()->where('public_id', $f['service'])->select('id')))
            ->when(filled($f['branch'] ?? null), fn ($q) => $q->whereIn('branch_id', $this->branchIds($request, $f['branch'])))
            ->when(filled($f['customer'] ?? null), fn ($q) => $q->whereIn('party_id', (new Customers($this->est($request)))->query()->where('public_id', $f['customer'])->select('id')))
            ->when(filled($f['starts_since'] ?? null), fn ($q) => $q->where('starts_at', '>=', $this->at($f['starts_since'])))
            ->when(filled($f['starts_until'] ?? null), fn ($q) => $q->where('starts_at', '<', $this->at($f['starts_until'])))
            ->when(filled($f['updated_since'] ?? null), fn ($q) => $q->where('appointments.updated_at', '>=', $this->at($f['updated_since'])));

        return $this->json(Cursor::page($q, $request, fn ($b) => $a->present($b)));
    }

    public function booking(Request $request, string $booking): JsonResponse
    {
        $a = $this->appointments($request);

        return $this->json($a->present($a->find($booking)));
    }

    public function storeBooking(Request $request): JsonResponse
    {
        $a = $this->appointments($request);
        $b = $a->create($this->input($request), new Customers($this->est($request)), $this->actor($request));

        return $this->json($a->present($b->fresh()), 201);
    }

    public function cancelBooking(Request $request, string $booking): JsonResponse
    {
        $a = $this->appointments($request);

        return $this->json($a->present($a->cancel($a->find($booking), $this->input($request), $this->actor($request))));
    }

    public function rescheduleBooking(Request $request, string $booking): JsonResponse
    {
        $a = $this->appointments($request);

        return $this->json($a->present($a->reschedule($a->find($booking), $this->input($request), $this->actor($request))->fresh()));
    }

    public function bookingStatus(Request $request, string $booking): JsonResponse
    {
        $a = $this->appointments($request);

        return $this->json($a->present($a->setStatus($a->find($booking), $this->input($request))));
    }

    // ───────────── أوامر العمل ─────────────

    private function workOrders(Request $request): WorkOrders
    {
        return new WorkOrders($this->est($request));
    }

    public function workOrderIndex(Request $request): JsonResponse
    {
        $f = Validator::make($request->query(), ['status' => ['nullable', Rule::in(array_keys(WorkOrder::STATUSES))], 'kind' => ['nullable', Rule::in(array_keys(WorkOrder::KINDS))],
            'branch' => ['nullable', 'string', 'max:40'], 'customer' => ['nullable', 'string', 'max:40']] + $this->since('updated_since'))->validate();
        $w = $this->workOrders($request);
        $q = $w->query()
            ->when(filled($f['status'] ?? null), fn ($q) => $q->where('status', $f['status']))
            ->when(filled($f['kind'] ?? null), fn ($q) => $q->where('kind', $f['kind']))
            ->when(filled($f['branch'] ?? null), fn ($q) => $q->whereIn('branch_id', $this->branchIds($request, $f['branch'])))
            ->when(filled($f['customer'] ?? null), fn ($q) => $q->whereIn('party_id', (new Customers($this->est($request)))->query()->where('public_id', $f['customer'])->select('id')))
            ->when(filled($f['updated_since'] ?? null), fn ($q) => $q->where('work_orders.updated_at', '>=', $this->at($f['updated_since'])));

        return $this->json(Cursor::page($q, $request, fn ($o) => $w->present($o)));
    }

    public function workOrder(Request $request, string $workOrder): JsonResponse
    {
        $w = $this->workOrders($request);

        return $this->json($w->present($w->find($workOrder)));
    }

    public function storeWorkOrder(Request $request): JsonResponse
    {
        $w = $this->workOrders($request);
        $o = $w->create($this->input($request), $this->catalog($request), new Customers($this->est($request)), $this->actor($request));

        return $this->json($w->present($o->fresh()), 201);
    }

    public function updateWorkOrder(Request $request, string $workOrder): JsonResponse
    {
        $w = $this->workOrders($request);

        return $this->json($w->present($w->update($w->find($workOrder), $this->input($request), $this->catalog($request), $this->actor($request))->fresh()));
    }

    public function workOrderStatus(Request $request, string $workOrder): JsonResponse
    {
        $w = $this->workOrders($request);

        return $this->json($w->present($w->setStatus($w->find($workOrder), $this->input($request), $this->actor($request))->fresh()));
    }

    // ───────────── الشحنات ─────────────

    private function shipping(Request $request): Shipping
    {
        return new Shipping($this->est($request));
    }

    public function shipmentTypes(Request $request): JsonResponse
    {
        $s = $this->shipping($request);

        return $this->json(Cursor::page($s->types(), $request, fn ($t) => $s->type($t)));
    }

    public function servicePoints(Request $request): JsonResponse
    {
        $f = Validator::make($request->query(), ['type' => ['nullable', 'in:branch,hub,point,locker'], 'city' => ['nullable', 'string', 'max:80']])->validate();
        $s = $this->shipping($request);
        $q = $s->points()->when(filled($f['type'] ?? null), fn ($q) => $q->where('type', $f['type']))
            ->when(filled($f['city'] ?? null), fn ($q) => $q->where('city', $f['city']));

        return $this->json(Cursor::page($q, $request, fn ($p) => $s->point($p)));
    }

    public function shippingRates(Request $request): JsonResponse
    {
        return $this->json($this->shipping($request)->quote($request->query()));
    }

    public function shipments(Request $request): JsonResponse
    {
        $f = Validator::make($request->query(), ['status' => ['nullable', Rule::in(array_keys(Shipment::STATUSES))], 'reference' => ['nullable', 'string', 'max:60'],
            'customer' => ['nullable', 'string', 'max:40'], 'created_since' => ['nullable', 'date']] + $this->since('updated_since'))->validate();
        $s = $this->shipping($request);
        $q = $s->shipments()
            ->when(filled($f['status'] ?? null), fn ($q) => $q->where('status', $f['status']))
            ->when(filled($f['reference'] ?? null), fn ($q) => $q->where('reference', $f['reference']))
            ->when(filled($f['customer'] ?? null), fn ($q) => $q->whereIn('party_id', (new Customers($this->est($request)))->query()->where('public_id', $f['customer'])->select('id')))
            ->when(filled($f['created_since'] ?? null), fn ($q) => $q->where('shipments.created_at', '>=', $this->at($f['created_since'])))
            ->when(filled($f['updated_since'] ?? null), fn ($q) => $q->where('shipments.updated_at', '>=', $this->at($f['updated_since'])));

        return $this->json(Cursor::page($q, $request, fn ($x) => $s->present($x)));
    }

    public function shipment(Request $request, string $shipment): JsonResponse
    {
        $s = $this->shipping($request);

        return $this->json($s->present($s->find($shipment), true));
    }

    public function storeShipment(Request $request): JsonResponse
    {
        $s = $this->shipping($request);

        return $this->json($s->present($s->create($this->input($request), new Customers($this->est($request)), $this->actor($request))->fresh(), true), 201);
    }

    public function shipmentStatus(Request $request, string $shipment): JsonResponse
    {
        $s = $this->shipping($request);

        return $this->json($s->present($s->advance($s->find($shipment), $this->input($request), $this->actor($request))->fresh(), true));
    }

    // ───────────── المطعم ─────────────

    private function restaurant(Request $request): Restaurant
    {
        return new Restaurant($this->est($request));
    }

    public function tables(Request $request): JsonResponse
    {
        $f = Validator::make($request->query(), ['branch' => ['nullable', 'string', 'max:40']])->validate();
        $r = $this->restaurant($request);
        $open = $r->occupancy();
        $q = $r->tables()->when(filled($f['branch'] ?? null), fn ($q) => $q->whereIn('branch_id', $this->branchIds($request, $f['branch'])));

        return $this->json(Cursor::page($q, $request, fn ($t) => $r->table($t, $open[$t->id] ?? null)));
    }

    public function restaurantOrders(Request $request): JsonResponse
    {
        $f = Validator::make($request->query(), ['status' => ['nullable', 'in:open,paid,cancelled'], 'service' => ['nullable', Rule::in(array_keys(RestaurantOrder::SERVICES))],
            'branch' => ['nullable', 'string', 'max:40']] + $this->since('updated_since'))->validate();
        $r = $this->restaurant($request);
        $q = $r->orders()
            ->when(filled($f['status'] ?? null), fn ($q) => $q->where('status', $f['status']))
            ->when(filled($f['service'] ?? null), fn ($q) => $q->where('service', $f['service']))
            ->when(filled($f['branch'] ?? null), fn ($q) => $q->whereIn('branch_id', $this->branchIds($request, $f['branch'])))
            ->when(filled($f['updated_since'] ?? null), fn ($q) => $q->where('restaurant_orders.updated_at', '>=', $this->at($f['updated_since'])));

        return $this->json(Cursor::page($q, $request, fn ($o) => $r->order($o)));
    }

    public function restaurantOrder(Request $request, string $order): JsonResponse
    {
        $r = $this->restaurant($request);

        return $this->json($r->order($r->findOrder($order)));
    }

    public function kitchenTickets(Request $request): JsonResponse
    {
        $f = Validator::make($request->query(), ['status' => ['nullable', Rule::in(array_keys(KitchenTicket::STATUSES))], 'branch' => ['nullable', 'string', 'max:40']])->validate();
        $r = $this->restaurant($request);
        $q = $r->tickets()
            ->when(filled($f['status'] ?? null), fn ($q) => $q->where('status', $f['status']))
            ->when(filled($f['branch'] ?? null), fn ($q) => $q->whereIn('branch_id', $this->branchIds($request, $f['branch'])));

        return $this->json(Cursor::page($q, $request, fn ($t) => $r->ticket($t)));
    }

    public function advanceTicket(Request $request, string $ticket): JsonResponse
    {
        $r = $this->restaurant($request);

        return $this->json($r->ticket($r->advance($r->findTicket($ticket), $this->input($request), $this->actor($request))));
    }
}
