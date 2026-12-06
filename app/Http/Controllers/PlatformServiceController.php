<?php

namespace App\Http\Controllers;

use App\Models\PlatformService;
use App\Models\PlatformServicePackage;
use App\Models\ServiceOrder;
use App\Payments\Billing;
use App\Platform\ServiceOrders;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** خدمات المنصة للتاجر (TAS-3147): الباقات، وطلب الخدمة ودفعه، ومتابعة حالته وفاتورته */
class PlatformServiceController extends Controller
{
    public function __construct(private Billing $billing) {}

    public function index(Request $request): View
    {
        $est = $request->user()->establishment;

        return view('platform-services.index', [
            'services' => PlatformService::query()->where('is_active', true)->orderBy('sort')->orderBy('id')
                ->with(['packages' => fn ($q) => $q->where('is_active', true)])->get()->filter(fn ($s) => $s->packages->isNotEmpty()),
            'orders' => ServiceOrder::query()->where('establishment_id', $est->id)->where('status', '!=', 'cancelled')->with('service', 'package', 'payment')->latest('id')->paginate(20),
            'isOwner' => $request->user()->isOwner(),
        ]);
    }

    /** يحفظ الطلب بانتظار الدفع، ثم صفحته فيها الدفع */
    public function store(Request $request, PlatformService $service): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        abort_unless($service->is_active, 404);
        $rules = ['package' => ['required', Rule::exists('platform_service_packages', 'id')->where('platform_service_id', $service->id)->where('is_active', true)]];
        $names = ['package' => __('الباقة')];
        foreach (ServiceOrder::BRIEF as $k => [$label, $required, $max]) {
            $rules["brief.$k"] = $k === 'start_on' ? ['nullable', 'date', 'after_or_equal:today'] : [$required ? 'required' : 'nullable', 'string', 'max:'.$max];
            $names["brief.$k"] = __($label);
        }
        $rules['brief.link'][] = 'url:http,https';
        $data = $request->validate($rules, [], $names);

        $order = ServiceOrders::create($request->user()->establishment, $request->user(), PlatformServicePackage::query()->findOrFail($data['package']), $data['brief']);

        return redirect()->route('platform-services.show', $order)->with('status', __('حُفظ طلبك. أكمل الدفع ليبدأ فريق المنصة التنفيذ.'));
    }

    public function show(Request $request, ServiceOrder $order): View
    {
        $this->authorizeOrder($request, $order);

        return view('platform-services.show', [
            'order' => $order->load('service', 'package', 'payment', 'user'),
            'isOwner' => $request->user()->isOwner(),
            'methods' => $this->billing->methods(),
        ]);
    }

    public function cancel(Request $request, ServiceOrder $order): RedirectResponse
    {
        $this->authorizeOrder($request, $order);
        abort_unless($request->user()->isOwner(), 403);
        if (! ServiceOrders::cancel($order)) {
            return back()->with('error', __('لا يُلغى طلب بعد دفعه. تواصل مع الدعم إن احتجت تعديله.'));
        }

        return redirect()->route('platform-services.index')->with('status', __('أُلغي الطلب.'));
    }

    private function authorizeOrder(Request $request, ServiceOrder $order): void
    {
        abort_unless($order->establishment_id === $request->user()->establishment_id, 404);
    }
}
