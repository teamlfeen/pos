<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Platform\StoreScope;
use App\Models\PlatformService;
use App\Models\PlatformServicePackage;
use App\Models\ServiceOrder;
use App\Platform\ServiceOrders;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** خدمات المنصة (TAS-3147): طابور الطلبات المدفوعة وقراراتها، والخدمات وباقاتها وأسعارها */
class ServiceOrderController extends Controller
{
    public function index(Request $request): View
    {
        $status = (string) $request->query('status', 'open');
        $q = StoreScope::apply(ServiceOrder::query(), 'establishment')->with('service', 'package', 'establishment', 'payment', 'handler')->where('status', '!=', 'awaiting_payment');
        match ($status) {
            'open' => $q->whereIn('status', ['new', 'in_progress'])->reorder()->orderBy('paid_at'),
            'refund' => $q->where('status', 'rejected')->where('refund_status', 'manual'),
            'all' => $q,
            default => $q->where('status', $status),
        };

        return view('admin.services', [
            'status' => $status,
            'counts' => StoreScope::apply(ServiceOrder::query(), 'establishment')->selectRaw('status, COUNT(*) AS c')->groupBy('status')->pluck('c', 'status'),
            'summary' => ServiceOrders::summary(),
            'orders' => $q->when($status !== 'open', fn ($q) => $q->latest('id'))->paginate(30)->withQueryString(),
            'services' => PlatformService::query()->orderBy('sort')->orderBy('id')->with('packages')->get(),
        ]);
    }

    public function update(Request $request, ServiceOrder $order): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['in_progress', 'done', 'rejected'])],
            'result_note' => ['nullable', 'string', 'max:1000'],
            'admin_note' => ['nullable', 'string', 'max:1000'],
            'refund_reference' => ['nullable', 'string', 'max:100'],
        ], [], ['result_note' => __('الرد على التاجر'), 'refund_reference' => __('مرجع الاسترداد')]);
        $error = ServiceOrders::decide($order, $data['status'], $data['result_note'] ?? null, $data['admin_note'] ?? null, $data['refund_reference'] ?? null, $request->user('platform'));

        return $error ? back()->with('error', $error) : back()->with('status', __('حُدّث الطلب :id.', ['id' => $order->public_id]));
    }

    /** الخدمات وباقاتها: الاسم والوصف والتفعيل، وأسعار الباقات وكمياتها (باقة بلا سعر تُحذف إن لم تُطلب، وإلا تُوقف) */
    public function services(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'services' => ['required', 'array'],
            'services.*.name' => ['required', 'string', 'max:100'],
            'services.*.name_en' => ['nullable', 'string', 'max:100'],
            'services.*.description' => ['nullable', 'string', 'max:500'],
            'services.*.description_en' => ['nullable', 'string', 'max:500'],
            'services.*.measure' => ['required', Rule::in(array_keys(PlatformService::MEASURES))],
            'services.*.is_active' => ['nullable', 'boolean'],
            'services.*.packages' => ['nullable', 'array', 'max:6'],
            'services.*.packages.*.id' => ['nullable', 'integer'],
            'services.*.packages.*.name' => ['nullable', 'required_with:services.*.packages.*.price', 'string', 'max:100'],
            'services.*.packages.*.name_en' => ['nullable', 'string', 'max:100'],
            'services.*.packages.*.price' => ['nullable', 'numeric', 'min:1', 'max:1000000'],
            'services.*.packages.*.quantity' => ['nullable', 'required_with:services.*.packages.*.price', 'integer', 'min:1', 'max:100000000'],
            'services.*.packages.*.is_active' => ['nullable', 'boolean'],
        ], [], ['services.*.name' => __('اسم الخدمة'), 'services.*.packages.*.name' => __('اسم الباقة'), 'services.*.packages.*.price' => __('السعر'), 'services.*.packages.*.quantity' => __('الكمية')]);

        DB::transaction(function () use ($data) {
            foreach ($data['services'] as $id => $s) {
                $service = PlatformService::query()->find($id);
                if (! $service) {
                    continue;
                }
                $service->update(['name' => $s['name'], 'name_en' => $s['name_en'] ?? null, 'description' => $s['description'] ?? null, 'description_en' => $s['description_en'] ?? null,
                    'measure' => $s['measure'], 'is_active' => (bool) ($s['is_active'] ?? false)]);
                foreach (array_values($s['packages'] ?? []) as $i => $p) {
                    $pkg = filled($p['id'] ?? null) ? PlatformServicePackage::query()->where('platform_service_id', $service->id)->find($p['id']) : null;
                    if (blank($p['price'] ?? null)) {
                        if ($pkg) {
                            ServiceOrder::query()->where('platform_service_package_id', $pkg->id)->exists() ? $pkg->update(['is_active' => false]) : $pkg->delete();
                        }

                        continue;
                    }
                    ($pkg ?? new PlatformServicePackage(['platform_service_id' => $service->id]))->fill([
                        'name' => $p['name'], 'name_en' => $p['name_en'] ?? null, 'price' => $p['price'], 'quantity' => $p['quantity'],
                        'is_active' => (bool) ($p['is_active'] ?? false), 'sort' => $i,
                    ])->save();
                }
            }
        });

        return back()->with('status', __('حُفظت الخدمات وباقاتها.'));
    }
}
