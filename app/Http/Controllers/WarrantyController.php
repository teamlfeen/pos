<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Product;
use App\Models\WarrantyAgent;
use App\Models\WarrantyClaim;
use App\Services\WarrantyClaims;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** الضمانات: البحث عن ضمان فاتورة/عميل/رقم تسلسلي — والوكلاء ومراكز الصيانة في صفحة مستقلة */
class WarrantyController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->can('sell') || $user->can('stock'), 403);
        $estId = $user->establishment_id;
        $today = now(config('app.display_timezone'))->toDateString();
        $q = trim((string) $request->query('q'));
        $status = $request->query('status');

        $base = InvoiceItem::query()->whereNotNull('invoice_items.warranty_ends_on')
            ->whereHas('invoice', fn ($i) => $i->where('establishment_id', $estId)->whereIn('branch_id', $user->branchIds())->where('kind', 'sale')->where('status', 'issued'));

        return view('warranty', [
            'items' => (clone $base)->with('invoice.party', 'invoice.branch', 'warrantyAgent')->withCount('warrantyClaims')
                ->with(['warrantyClaims' => fn ($c) => $c->limit(1)])
                ->when($q !== '', fn ($w) => $w->where(fn ($w) => $w->where('serial_number', $q)
                    // جهاز من عدة قطع بنفس السطر: الأرقام محفوظة مفصولة بفواصل
                    ->orWhere('serial_number', 'like', '%'.mb_strtoupper($q).'%')
                    ->orWhereHas('invoice', fn ($i) => $i->where('number', 'like', "%{$q}%")
                        ->orWhereHas('party', fn ($p) => $p->where('phone', 'like', "%{$q}%")->orWhere('name', 'like', "%{$q}%")))))
                ->when($status === 'active', fn ($w) => $w->where('warranty_ends_on', '>=', $today))
                ->when($status === 'expired', fn ($w) => $w->where('warranty_ends_on', '<', $today))
                ->when($status === 'soon', fn ($w) => $w->whereBetween('warranty_ends_on', [$today, now(config('app.display_timezone'))->addDays(30)->toDateString()]))
                ->when($request->integer('agent'), fn ($w, $v) => $w->where('warranty_agent_id', $v))
                ->when(in_array($request->query('by'), ['store', 'agent'], true), fn ($w) => $w->where('warranty_by', $request->query('by')))
                ->orderByDesc('invoice_items.id')->paginate(20)->withQueryString(),
            'stats' => [
                'active' => (clone $base)->where('warranty_ends_on', '>=', $today)->count(),
                'soon' => (clone $base)->whereBetween('warranty_ends_on', [$today, now(config('app.display_timezone'))->addDays(30)->toDateString()])->count(),
                'agent' => (clone $base)->where('warranty_ends_on', '>=', $today)->where('warranty_by', 'agent')->count(),
                'store' => (clone $base)->where('warranty_ends_on', '>=', $today)->where('warranty_by', 'store')->count(),
            ],
            'agents' => WarrantyAgent::where('establishment_id', $estId)->orderByDesc('is_active')->orderBy('name')->get(['id', 'public_id', 'name', 'is_active']),
            'today' => $today,
            'claimTerm' => WarrantyClaims::fixedTerm($user->establishment),
        ]);
    }

    /** الوكلاء ومراكز الصيانة: بيانات التواصل والأصناف المرتبطة والضمانات السارية على كل وكيل */
    public function agents(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->can('sell') || $user->can('stock'), 403);
        $estId = $user->establishment_id;
        $today = now(config('app.display_timezone'))->toDateString();
        $q = trim((string) $request->query('q'));
        $tab = in_array($request->query('tab'), ['active', 'inactive'], true) ? $request->query('tab') : null;
        // ضمانات سارية على الوكيل من فواتير بيع صادرة في فروع المستخدم
        $live = fn ($w) => $w->where('warranty_by', 'agent')->where('warranty_ends_on', '>=', $today)
            ->whereHas('invoice', fn ($i) => $i->where('establishment_id', $estId)->whereIn('branch_id', $user->branchIds())->where('kind', 'sale')->where('status', 'issued'));
        $base = WarrantyAgent::where('establishment_id', $estId);

        return view('warranty-agents', [
            'agents' => (clone $base)->withCount(['products', 'invoiceItems as live_count' => $live])
                ->when($tab, fn ($w) => $w->where('is_active', $tab === 'active'))
                ->when($q !== '', fn ($w) => $w->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('brand', 'like', "%{$q}%")
                    ->orWhere('phone', 'like', "%{$q}%")->orWhere('city', 'like', "%{$q}%")))
                ->orderByDesc('is_active')->orderBy('name')->paginate(25)->withQueryString(),
            'counts' => ['all' => (clone $base)->count(), 'active' => (clone $base)->where('is_active', true)->count(), 'inactive' => (clone $base)->where('is_active', false)->count()],
            'stats' => [
                'products' => Product::where('establishment_id', $estId)->whereNotNull('warranty_agent_id')->count(),
                'live' => InvoiceItem::query()->whereNotNull('warranty_agent_id')->where($live)->count(),
                'brands' => (clone $base)->where('is_active', true)->whereNotNull('brand')->distinct()->count('brand'),
            ],
            'tab' => $tab, 'q' => $q,
        ]);
    }

    /** مطالبة ضمان (TAS-3447): العطل والإجراء، ومدة الضمان بعدها (جديد من اليوم أو المتبقي) */
    public function claim(Request $request, Invoice $invoice, int $item, WarrantyClaims $claims): RedirectResponse
    {
        $user = $request->user();
        abort_unless(($user->can('sell') || $user->can('stock')) && $invoice->establishment_id === $user->establishment_id
            && $user->branchIds()->contains($invoice->branch_id) && $invoice->kind === 'sale' && $invoice->status === 'issued', 403);
        $line = $invoice->items()->whereKey($item)->firstOrFail();
        $data = $request->validate([
            'issue' => ['required', 'string', 'max:500'],
            'resolution' => ['required', Rule::in(array_keys(WarrantyClaim::RESOLUTIONS))],
            'term' => [WarrantyClaims::fixedTerm($user->establishment) ? 'nullable' : 'required', Rule::in(array_keys(WarrantyClaim::TERMS))],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        $claim = $claims->record($line, $data, $user);

        return back()->with('status', __('سُجّلت مطالبة الضمان، والضمان ساري حتى :date.', ['date' => $claim->ends_on->format('Y-m-d')]));
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('stock'), 403);
        WarrantyAgent::create($this->validated($request) + ['establishment_id' => $request->user()->establishment_id]);

        return back()->with('status', __('تمت إضافة الوكيل.'));
    }

    public function update(Request $request, WarrantyAgent $agent): RedirectResponse
    {
        abort_unless($request->user()->can('stock') && $agent->establishment_id === $request->user()->establishment_id, 403);
        $agent->update($this->validated($request));

        return back()->with('status', __('تم تحديث بيانات الوكيل.'));
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'brand' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\s-]{5,30}$/'],
            'whatsapp' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\s-]{5,30}$/'],
            'email' => ['nullable', 'email', 'max:150'],
            'city' => ['nullable', 'string', 'max:80'],
            'address' => ['nullable', 'string', 'max:255'],
            'service_center' => ['nullable', 'string', 'max:255'],
            'website' => ['nullable', 'url', 'max:150'],
            'cr_number' => ['nullable', 'digits:10'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['boolean'],
        ]);

        return $data + ['is_active' => $request->boolean('is_active')];
    }
}
