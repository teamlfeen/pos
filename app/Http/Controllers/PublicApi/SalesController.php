<?php

namespace App\Http\Controllers\PublicApi;

use App\Models\OnlineOrder;
use App\PublicApi\Cursor;
use App\PublicApi\Customers;
use App\PublicApi\Inventory;
use App\PublicApi\Sales;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** الفواتير ووسائل الدفع والطلبات الإلكترونية (TAS-3371، المرحلة 2) */
class SalesController extends Controller
{
    private function sales(Request $request): Sales
    {
        return new Sales($this->est($request));
    }

    public function invoices(Request $request): JsonResponse
    {
        $f = Validator::make($request->query(), ['customer' => ['nullable', 'string', 'max:40'], 'branch' => ['nullable', 'string', 'max:40'],
            'kind' => ['nullable', 'in:sale,credit_note'], 'created_since' => ['nullable', 'date'], 'created_until' => ['nullable', 'date']])->validate();
        $s = $this->sales($request);
        $est = $this->est($request);
        $q = $s->invoices()
            ->when(filled($f['customer'] ?? null), fn ($q) => $q->whereIn('party_id', (new Customers($est))->query()->where('public_id', $f['customer'])->select('id')))
            ->when(filled($f['branch'] ?? null), fn ($q) => $q->whereIn('branch_id', (new Inventory($est))->branches()->where('public_id', $f['branch'])->select('id')))
            ->when(filled($f['kind'] ?? null), fn ($q) => $q->where('kind', $f['kind']))
            ->when(filled($f['created_since'] ?? null), fn ($q) => $q->where('invoices.created_at', '>=', Carbon::parse($f['created_since'])->tz(config('app.timezone'))))
            ->when(filled($f['created_until'] ?? null), fn ($q) => $q->where('invoices.created_at', '<', Carbon::parse($f['created_until'])->tz(config('app.timezone'))));

        return $this->json(Cursor::page($q, $request, fn ($i) => $s->invoice($i)));
    }

    public function invoice(Request $request, string $invoice): JsonResponse
    {
        $s = $this->sales($request);

        return $this->json($s->invoice($s->findInvoice($invoice)));
    }

    public function storeInvoice(Request $request): JsonResponse
    {
        $s = $this->sales($request);
        $est = $this->est($request);
        $invoice = $s->createInvoice($this->input($request), $this->catalog($request), new Inventory($est), new Customers($est), $this->actor($request));

        return $this->json($s->invoice($invoice), 201);
    }

    /** ما تحتاجه دفعات الفاتورة: أجهزة الشبكة لكل فرع (card)، وحسابات التحويل (transfer) */
    public function paymentMethods(Request $request): JsonResponse
    {
        $s = $this->sales($request);
        $terminals = $s->terminals()->with('branch:id,public_id')->orderBy('id')->get()
            ->map(fn ($t) => ['id' => $t->public_id, 'object' => 'terminal', 'name' => $t->name, 'branch' => $t->branch?->public_id])->values()->all();
        $accounts = $s->paymentAccounts()->orderBy('id')->get()
            ->map(fn ($a) => ['id' => $a->public_id, 'object' => 'payment_account', 'name' => $a->name, 'type' => $a->type])->values()->all();

        return $this->json(['object' => 'payment_methods', 'methods' => Sales::PAYMENT_METHODS, 'terminals' => $terminals, 'accounts' => $accounts]);
    }

    public function orders(Request $request): JsonResponse
    {
        $f = Validator::make($request->query(), ['status' => ['nullable', Rule::in(array_diff(array_keys(OnlineOrder::STATUSES), OnlineOrder::UNPAID))],
            'source' => ['nullable', 'string', 'max:20'], 'external_id' => ['nullable', 'string', 'max:64'], 'updated_since' => ['nullable', 'date']])->validate();
        $s = $this->sales($request);
        $q = $s->orders()
            ->when(filled($f['status'] ?? null), fn ($q) => $q->where('status', $f['status']))
            ->when(filled($f['source'] ?? null), fn ($q) => $f['source'] === 'store' ? $q->whereNull('source') : $q->where('source', $f['source']))
            ->when(filled($f['external_id'] ?? null), fn ($q) => $q->where('external_id', $f['external_id']))
            ->when(filled($f['updated_since'] ?? null), fn ($q) => $q->where('online_orders.updated_at', '>=', Carbon::parse($f['updated_since'])->tz(config('app.timezone'))));

        return $this->json(Cursor::page($q, $request, fn ($o) => $s->order($o)));
    }

    public function order(Request $request, string $order): JsonResponse
    {
        $s = $this->sales($request);

        return $this->json($s->order($s->findOrder($order)));
    }

    public function storeOrder(Request $request): JsonResponse
    {
        $s = $this->sales($request);

        return $this->json($s->order($s->createOrder($this->input($request), $this->catalog($request))), 201);
    }

    public function cancelOrder(Request $request, string $order): JsonResponse
    {
        $s = $this->sales($request);

        return $this->json($s->order($s->cancelOrder($s->findOrder($order), $this->input($request))));
    }
}
