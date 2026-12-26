<?php

namespace App\Http\Controllers;

use App\Models\DigitalCode;
use App\Models\DigitalDelivery;
use App\Models\Invoice;
use App\Models\Product;
use App\Services\DigitalGoods;
use App\Support\Alerts;
use App\Support\Barcode;
use App\Support\Currency;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** المنتجات الرقمية للتاجر (TAS-2775): مخزون الرموز، والملف، والتسليمات، وقسيمة الفاتورة الحرارية */
class DigitalGoodsController extends Controller
{
    public function __construct(private readonly DigitalGoods $digital) {}

    public function index(Request $request): View
    {
        $u = $request->user();
        abort_unless($u->can('stock') || $u->can('sell'), 403);
        $products = Product::where('establishment_id', $u->establishment_id)->where('type', 'digital')->orderBy('name')->get();
        $products->each->setRelation('establishment', $u->establishment);
        $counts = DigitalCode::whereIn('product_id', $products->pluck('id'))->groupBy('product_id', 'status')
            ->selectRaw('product_id, status, COUNT(*) AS n')->get()->groupBy('product_id')->map(fn ($g) => $g->pluck('n', 'status'));
        $available = DigitalGoods::available($products->pluck('id')->all());
        $sold = DigitalDelivery::whereIn('product_id', $products->pluck('id'))->whereNull('revoked_at')->groupBy('product_id')->selectRaw('product_id, COUNT(*) AS n')->pluck('n', 'product_id');

        return view('digital.index', [
            'products' => $products, 'counts' => $counts, 'available' => $available, 'sold' => $sold,
            'send' => DigitalGoods::storeSend($u->establishment), 'mailReady' => DigitalGoods::mailReady($u->establishment_id),
            'recent' => DigitalDelivery::with('product', 'invoice:id,public_id,number', 'order:id,public_id,number', 'party:id,name')->where('establishment_id', $u->establishment_id)->latest('id')->limit(15)->get(),
        ]);
    }

    /** طريقة التوصيل الافتراضية للمنتجات الرقمية في المنشأة (TAS-3561) */
    public function settings(Request $request): RedirectResponse
    {
        $send = $request->validate(['digital_send' => ['required', Rule::in(array_keys(DigitalGoods::SENDS))]])['digital_send'];
        $est = $request->user()->establishment;
        $est->forceFill(['settings' => array_merge($est->settings ?? [], ['digital_send' => $send])])->save();

        return back()->with('status', __('حُفظت طريقة التوصيل.'));
    }

    public function show(Request $request, Product $product): View
    {
        $this->own($request, $product, false);
        $status = in_array($request->query('status'), [...array_keys(DigitalCode::STATUSES), 'all'], true) ? $request->query('status') : 'available';
        $q = trim((string) $request->query('q'));
        $codes = $product->digital_kind === 'codes'
            ? DigitalCode::with('invoice:id,public_id,number', 'order:id,public_id,number', 'party:id,name')->where('product_id', $product->id)
                ->when($status !== 'all', fn ($w) => $w->where('status', $status))
                ->when($q !== '', fn ($w) => mb_strlen($q) >= 6 ? $w->where('code_hash', DigitalCode::hash($q)) : $w->where('hint', 'like', '%'.$q.'%'))
                ->latest('id')->paginate(30)->withQueryString()
            : null;

        return view('digital.show', [
            'product' => $product, 'status' => $status, 'codes' => $codes,
            'counts' => DigitalCode::where('product_id', $product->id)->groupBy('status')->selectRaw('status, COUNT(*) AS n')->pluck('n', 'status'),
            'available' => DigitalGoods::stockOf($product),
            'deliveries' => DigitalDelivery::with('invoice:id,public_id,number', 'order:id,public_id,number', 'party:id,name,phone,email', 'code:id,hint')->where('product_id', $product->id)->latest('id')->limit(50)->get(),
            'cur' => Currency::symbol($request->user()->establishment->currency),
        ]);
    }

    public function import(Request $request, Product $product): RedirectResponse
    {
        $this->own($request, $product);
        $data = $request->validate([
            'codes' => ['nullable', 'string', 'max:400000', 'required_without:file'],
            'file' => ['nullable', 'file', 'mimes:csv,txt', 'max:4096'],
            'cost' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'expires_on' => ['nullable', 'date', 'after_or_equal:today'],
        ], ['codes.required_without' => __('الصق الرموز أو اختر ملف CSV.')]);
        $text = trim(($data['codes'] ?? '')."\n".($request->hasFile('file') ? (string) file_get_contents($request->file('file')->getRealPath()) : ''));
        $r = $this->digital->import($product, $text, isset($data['cost']) ? (float) $data['cost'] : null, $data['expires_on'] ?? null, $request->user());
        Alerts::forget($request->user());

        return back()->with('status', __('أُضيف :n رمز.', ['n' => $r['added']])
            .($r['duplicates'] ? ' '.__('تُجاوز :n مكرر.', ['n' => $r['duplicates']]) : '')
            .($r['invalid'] ? ' '.__('وتُجاوز :n سطر غير صالح.', ['n' => $r['invalid']]) : ''));
    }

    public function upload(Request $request, Product $product): RedirectResponse
    {
        $this->own($request, $product);
        abort_unless($product->digital_kind === 'file', 404);
        $request->validate(['file' => ['required', 'file', 'max:102400']], ['file.max' => __('الحد 100 ميجابايت للملف.')]);
        $product->update(['digital' => DigitalGoods::storeFile($product, $request->file('file')) + ($product->digital ?? [])]);

        return back()->with('status', __('حُفظ الملف. يُسلَّم مع كل بيع جديد، والتسليمات السابقة تحمّل النسخة الجديدة.'));
    }

    public function void(Request $request, DigitalCode $code): RedirectResponse
    {
        $this->own($request, $code->product);
        $this->digital->void($code, $request->user(), $request->validate(['note' => ['nullable', 'string', 'max:200']])['note'] ?? null);

        return back()->with('status', __('أُلغي الرمز :hint.', ['hint' => $code->masked()]));
    }

    /** إظهار الرمز للموظف المخوَّل (مخزون) — لا يظهر في القوائم */
    public function reveal(Request $request, DigitalCode $code): JsonResponse
    {
        $this->own($request, $code->product);

        return response()->json(['code' => $code->code, 'logs' => $code->logs()->with('user:id,name', 'invoice:id,number', 'order:id,number')->get()->map(fn ($l) => [
            'action' => __(DigitalCode::ACTIONS[$l->action] ?? $l->action), 'at' => $l->created_at?->timezone(config('app.display_timezone'))->format('Y-m-d H:i'),
            'user' => $l->user?->name, 'ref' => $l->invoice?->number ?? $l->order?->number, 'note' => $l->note,
        ])]);
    }

    public function revoke(Request $request, DigitalDelivery $delivery): RedirectResponse
    {
        $this->own($request, $delivery->product);
        abort_if($delivery->isRevoked(), 422);
        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:200']])['reason'] ?? null;
        DB::transaction(function () use ($delivery, $reason, $request) {
            $delivery->update(['revoked_at' => now(), 'revoke_reason' => $reason ?: __('أوقفه المتجر')]);
            if ($delivery->code && $delivery->code->status !== 'void') {
                $delivery->code->update(['status' => 'void']);
                \App\Models\DigitalCodeLog::create(['digital_code_id' => $delivery->code->id, 'action' => 'voided', 'user_id' => $request->user()->id, 'note' => $reason ?: __('إيقاف التسليم'), 'created_at' => now()]);
            }
        });

        return back()->with('status', __('أُوقف التسليم، ولن يعمل رابطه.'));
    }

    /** إعادة إرسال تسليمات فاتورة أو تسليم واحد بالبريد */
    public function email(Request $request, DigitalDelivery $delivery): RedirectResponse
    {
        $this->own($request, $delivery->product, false);
        $to = $request->validate(['email' => ['required', 'email', 'max:190']])['email'];
        $this->digital->email(collect([$delivery]), $to, $request->user()->establishment->name, $delivery->order?->branch_id ?? $delivery->invoice?->branch_id, $request->user(), true);

        return back()->with('status', __('أُرسل إلى :email.', ['email' => $to]));
    }

    /** قسيمة حرارية منفصلة للمنتجات الرقمية في الفاتورة: الرمز أو الترخيص، وQR لصفحة التسليم */
    public function voucher(Request $request, Invoice $invoice): View
    {
        abort_unless((int) $invoice->establishment_id === (int) $request->user()->establishment_id, 404);
        $deliveries = DigitalDelivery::with('product', 'code')->where('invoice_id', $invoice->id)->orderBy('id')->get();
        abort_if($deliveries->isEmpty(), 404);
        $invoice->loadMissing('establishment', 'branch', 'party');

        return view('digital.voucher', [
            'invoice' => $invoice, 'est' => $invoice->establishment,
            'rows' => $deliveries->map(fn ($d) => ['d' => $d, 'qr' => Barcode::qrDataUri($d->url(), 120)]),
            'wa' => DigitalGoods::whatsappUrl($invoice->party?->phone, DigitalGoods::whatsappText($deliveries, $invoice->establishment->name)),
            'autoprint' => $request->boolean('print'),
        ]);
    }

    private function own(Request $request, ?Product $product, bool $manage = true): void
    {
        $u = $request->user();
        abort_unless($product && (int) $product->establishment_id === (int) $u->establishment_id && $product->isDigital(), 404);
        abort_unless($manage ? $u->can('stock') : ($u->can('stock') || $u->can('sell')), 403);
    }
}
