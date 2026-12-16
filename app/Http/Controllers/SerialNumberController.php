<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Location;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\SerialNumber;
use App\Models\StockTransfer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** الأرقام التسلسلية / IMEI: وين كل قطعة، والبحث برقمها، وسجلها من الشراء للبيع والمرتجع */
class SerialNumberController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        $u = $request->user();
        abort_unless($u->can('stock') || $u->can('sell'), 403);
        $q = SerialNumber::clean((string) $request->query('q', ''));
        // رقم كامل مطابق = يفتح سجل القطعة مباشرة (مسح بالقارئ)
        if ($q !== '' && ($exact = SerialNumber::where(['establishment_id' => $u->establishment_id, 'serial' => $q])->first())) {
            return redirect()->route('serials.show', ['serial' => $exact->serial]);
        }
        $locations = Location::with('branch')->whereIn('branch_id', $u->branchIds())->orderBy('branch_id')->get();
        $status = $request->query('status', 'in_stock');
        $base = SerialNumber::where('serial_numbers.establishment_id', $u->establishment_id)
            // المخزون بفروع المستخدم، والمباع/المردود يظهر لكل المنشأة
            ->where(fn ($w) => $w->whereNull('location_id')->orWhereIn('location_id', $locations->pluck('id')))
            ->when($request->integer('location'), fn ($w, $v) => $w->where('location_id', $v))
            ->when($request->integer('product'), fn ($w, $v) => $w->where('product_id', $v));
        $counts = (clone $base)->selectRaw('status, COUNT(*) c, COALESCE(SUM(cost), 0) v')->groupBy('status')->get()->keyBy('status');

        return view('serials.index', [
            'list' => (clone $base)->with('product:id,public_id,name,sku', 'location.branch', 'supplier:id,public_id,name', 'customer:id,public_id,name', 'invoice:id,public_id,number', 'purchase:id,public_id,number')
                ->when($status !== 'all', fn ($w) => $w->where('status', $status))
                ->when($q !== '', fn ($w) => $w->where('serial', 'like', "%{$q}%"))
                ->orderByDesc('updated_at')->orderByDesc('id')->paginate(40)->withQueryString(),
            'counts' => $counts, 'status' => $status, 'locations' => $locations,
            'products' => Product::where('establishment_id', $u->establishment_id)->where('track_serials', true)->orderBy('name')->get(['id', 'public_id', 'name']),
        ]);
    }

    public function show(Request $request, string $serial): View
    {
        $u = $request->user();
        abort_unless($u->can('stock') || $u->can('sell'), 403);
        $sn = SerialNumber::with('product', 'location.branch', 'supplier', 'customer', 'invoice', 'purchase')
            ->where(['establishment_id' => $u->establishment_id, 'serial' => SerialNumber::clean($serial)])->firstOrFail();
        $moves = $sn->moves()->with('movement.source', 'location.branch')->orderBy('id')->get();
        // الضمان من سطر آخر فاتورة بيع للقطعة
        $saleItem = $sn->invoice_id ? InvoiceItem::with('warrantyClaims')->where('invoice_id', $sn->invoice_id)->where('product_id', $sn->product_id)->first() : null;

        return view('serials.show', ['sn' => $sn, 'moves' => $moves, 'saleItem' => $saleItem]);
    }

    /** رابط مستند الحركة واسمه. الرابط لمن يفتح المستند فقط (بشروط صفحته)، وإلا الرقم بلا رابط: الكاشير لا يرى فاتورة الشراء */
    public static function sourceLink($source): ?array
    {
        $u = auth()->user();

        return match (true) {
            $source instanceof Invoice => [$source->number, $u?->canAccessBranch($source->branch_id) ? route('invoices.show', $source) : null],
            $source instanceof Purchase => [$source->number, $u?->can('purchase') && $u->branchIds()->contains($source->branch_id) ? route('purchases.show', $source) : null],
            $source instanceof StockTransfer => [$source->number, $u?->can('stock') ? route('transfers.show', $source) : null],
            $source !== null && isset($source->number) => [$source->number, null],
            default => null,
        };
    }
}
