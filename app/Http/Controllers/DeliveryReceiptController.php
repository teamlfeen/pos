<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\DeliveryReceipt;
use App\Models\Invoice;
use App\Models\Product;
use App\Services\DeliveryReceipts;
use App\Support\Barcode;
use App\Support\InvoiceView;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** سند استلام العميل (TAS-2757): الإنشاء من الفاتورة، والتوقيع على الشاشة أو رفع صورة السند، والطباعة، والإعداد */
class DeliveryReceiptController extends Controller
{
    /** إنشاء السند يدويًا من الفاتورة */
    public function store(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorizeInvoice($request, $invoice);
        DeliveryReceipts::create($invoice, 'manual', $request->user());

        return redirect()->to(route('invoices.show', $invoice).'#receipt')->with('status', __('أُنشئ سند الاستلام.'));
    }

    /** شاشة التوقيع: تُفتح على جهاز الكاشير أو الجهاز اللوحي أمام العميل */
    public function sign(Request $request, Invoice $invoice): View
    {
        $receipt = $this->receipt($request, $invoice);
        $invoice->loadMissing('items', 'party', 'establishment', 'branch');

        return view('invoices.receipt-sign', ['invoice' => $invoice, 'receipt' => $receipt, 'ack' => DeliveryReceipts::settings($invoice->establishment)['ack']]);
    }

    public function saveSign(Request $request, Invoice $invoice): RedirectResponse
    {
        $receipt = $this->receipt($request, $invoice);
        abort_if($receipt->isSigned() && ! $request->user()->can('approve'), 403);
        $data = $request->validate([
            'recipient_name' => ['required', 'string', 'max:120'],
            'recipient_id_number' => ['nullable', 'string', 'max:30'],
            'recipient_phone' => ['nullable', 'string', 'max:20'],
            'signature' => ['nullable', 'string'],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:8192'],
        ], [], ['recipient_name' => __('اسم المستلم'), 'photo' => __('صورة السند الموقّع')]);
        DeliveryReceipts::sign($receipt, $data, $data['signature'] ?? null, $request->file('photo'), $request->user());

        return redirect()->to(route('invoices.show', $invoice).'#receipt')->with('status', __('حُفظ استلام العميل للفاتورة :n.', ['n' => $invoice->number]));
    }

    /** إلغاء الاستلام (توقيع خاطئ): صلاحية الاعتماد */
    public function reset(Request $request, Invoice $invoice): RedirectResponse
    {
        $receipt = $this->receipt($request, $invoice);
        abort_unless($request->user()->can('approve'), 403);
        DeliveryReceipts::reset($receipt);

        return redirect()->to(route('invoices.show', $invoice).'#receipt')->with('status', __('أُلغي الاستلام، والسند الآن غير مستلم.'));
    }

    /** طباعة السند: format=a4|thermal وwidth=58|80 */
    public function print(Request $request, Invoice $invoice): View
    {
        $receipt = $this->receipt($request, $invoice);
        DeliveryReceipts::printed($receipt);
        $invoice->loadMissing('items.product:id,sku', 'establishment', 'branch', 'party', 'user', 'cashRegister');
        $format = $request->query('format', $invoice->cashRegister?->printer_type === 'a4' ? 'a4' : 'thermal');
        $width = (int) $request->query('width', $invoice->cashRegister?->printer_type === 'thermal58' ? 58 : 80);

        return view('invoices.receipt', self::printData($invoice, $receipt, $format, $width) + ['backUrl' => route('invoices.show', $invoice)]);
    }

    /** بيانات قالب الطباعة (تستعملها العيّنة في «الطباعة والقوالب» أيضًا) */
    public static function printData(Invoice $invoice, DeliveryReceipt $receipt, string $format, int $width): array
    {
        return [
            'invoice' => $invoice, 'receipt' => $receipt, 'est' => $invoice->establishment,
            'items' => $invoice->items->filter(fn ($i) => (float) $i->quantity > 0)->values(),
            'ack' => DeliveryReceipts::settings($invoice->establishment)['ack'],
            'signature' => DeliveryReceipts::imageUri($receipt->signature_path),
            'format' => $format === 'a4' ? 'a4' : 'thermal',
            'width' => in_array($width, [58, 80], true) ? $width : 80,
            'barcode' => Barcode::code128DataUri($receipt->number, 40),
            'qty' => fn ($q) => InvoiceView::qty((float) $q),
        ];
    }

    /** صورة التوقيع أو السند الموقّع (للعرض في صفحة الفاتورة) */
    public function file(Request $request, Invoice $invoice, string $kind): Response
    {
        $receipt = $this->receipt($request, $invoice);
        $path = $kind === 'signature' ? $receipt->signature_path : $receipt->photo_path;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, ['Cache-Control' => 'private, no-store']);
    }

    /** الإعداد من «الطباعة والقوالب» (المالك) */
    public function settings(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $est = $request->user()->establishment;
        $data = $request->validate([
            'enabled' => ['boolean'],
            'courier' => ['boolean'],
            'min_total' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'category_ids' => ['nullable', 'array', 'max:200'],
            'category_ids.*' => ['integer', Rule::exists('categories', 'id')->where('establishment_id', $est->id)],
            'product_ids' => ['nullable', 'array', 'max:500'],
            'product_ids.*' => ['integer', Rule::exists('products', 'id')->where('establishment_id', $est->id)],
            'ack' => ['nullable', 'string', 'max:600'],
        ], [], ['min_total' => __('المبلغ'), 'ack' => __('نص الإقرار')]);
        $est->update(['settings' => array_merge($est->settings ?? [], ['delivery_receipt' => [
            'enabled' => (bool) ($data['enabled'] ?? false),
            'courier' => (bool) ($data['courier'] ?? false),
            'min_total' => isset($data['min_total']) && (float) $data['min_total'] > 0 ? round((float) $data['min_total'], 2) : null,
            'category_ids' => array_values(array_unique(array_map('intval', $data['category_ids'] ?? []))),
            'product_ids' => array_values(array_unique(array_map('intval', $data['product_ids'] ?? []))),
            'ack' => trim((string) ($data['ack'] ?? '')) ?: null,
        ]])]);

        return redirect(route('print-templates.index').'#tab-receipt')->with('status', __('تم حفظ إعداد سند الاستلام.'));
    }

    /** خيارات الإعداد لصفحة «الطباعة والقوالب» */
    public static function options(int $estId): array
    {
        return [
            'categories' => Category::where('establishment_id', $estId)->orderBy('depth')->orderBy('name')->get(['id', 'name', 'name_en', 'depth', 'parent_id']),
            'products' => Product::where('establishment_id', $estId)->where('is_active', true)->where('is_sellable', true)->orderBy('name')->limit(3000)->get(['id', 'name', 'sku', 'price']),
        ];
    }

    private function receipt(Request $request, Invoice $invoice): DeliveryReceipt
    {
        $this->authorizeInvoice($request, $invoice);

        return DeliveryReceipt::where('invoice_id', $invoice->id)->firstOrFail();
    }

    private function authorizeInvoice(Request $request, Invoice $invoice): void
    {
        $user = $request->user();
        abort_unless($invoice->establishment_id === $user->establishment_id && $user->canAccessBranch($invoice->branch_id), 404);
    }
}
