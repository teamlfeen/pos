<?php

namespace App\Http\Controllers;

use App\Models\InvoiceItem;
use App\Models\WarrantyAgent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** الضمانات: البحث عن ضمان فاتورة/عميل/رقم تسلسلي، وإدارة الوكلاء ومراكز الصيانة */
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
            'items' => (clone $base)->with('invoice.party', 'invoice.branch', 'warrantyAgent')
                ->when($q !== '', fn ($w) => $w->where(fn ($w) => $w->where('serial_number', $q)
                    // جهاز من عدة قطع بنفس السطر: الأرقام محفوظة مفصولة بفواصل
                    ->orWhere('serial_number', 'like', '%'.mb_strtoupper($q).'%')
                    ->orWhereHas('invoice', fn ($i) => $i->where('number', 'like', "%{$q}%")
                        ->orWhereHas('party', fn ($p) => $p->where('phone', 'like', "%{$q}%")->orWhere('name', 'like', "%{$q}%")))))
                ->when($status === 'active', fn ($w) => $w->where('warranty_ends_on', '>=', $today))
                ->when($status === 'expired', fn ($w) => $w->where('warranty_ends_on', '<', $today))
                ->when($status === 'soon', fn ($w) => $w->whereBetween('warranty_ends_on', [$today, now(config('app.display_timezone'))->addDays(30)->toDateString()]))
                ->when($request->integer('agent'), fn ($w, $v) => $w->where('warranty_agent_id', $v))
                ->orderByDesc('invoice_items.id')->paginate(20)->withQueryString(),
            'stats' => [
                'active' => (clone $base)->where('warranty_ends_on', '>=', $today)->count(),
                'soon' => (clone $base)->whereBetween('warranty_ends_on', [$today, now(config('app.display_timezone'))->addDays(30)->toDateString()])->count(),
                'agent' => (clone $base)->where('warranty_ends_on', '>=', $today)->where('warranty_by', 'agent')->count(),
                'store' => (clone $base)->where('warranty_ends_on', '>=', $today)->where('warranty_by', 'store')->count(),
            ],
            'agents' => WarrantyAgent::withCount('products')->where('establishment_id', $estId)->orderByDesc('is_active')->orderBy('name')->get(),
            'today' => $today,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('stock'), 403);
        WarrantyAgent::create($this->validated($request) + ['establishment_id' => $request->user()->establishment_id]);

        return back()->with('status', 'تمت إضافة الوكيل.');
    }

    public function update(Request $request, WarrantyAgent $agent): RedirectResponse
    {
        abort_unless($request->user()->can('stock') && $agent->establishment_id === $request->user()->establishment_id, 403);
        $agent->update($this->validated($request));

        return back()->with('status', 'تم تحديث بيانات الوكيل.');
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
