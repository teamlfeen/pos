<?php

namespace App\Services;

use App\Models\DeliveryReceipt;
use App\Models\Establishment;
use App\Models\Invoice;
use App\Models\User;
use App\Support\DocumentNumber;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * سند استلام العميل (TAS-2757). الإعداد في settings.delivery_receipt:
 * enabled (التلقائي)، وmin_total (فاتورة بهذا المبلغ فأكثر)، وproduct_ids وcategory_ids (البضاعة الغالية، والتصنيف يشمل فروعه)،
 * وcourier (طلبات المتجر التي يسلّمها المندوب)، وack (نص الإقرار).
 */
class DeliveryReceipts
{
    public const DEFAULT_ACK = 'أقرّ أنا الموقّع أدناه بأنني استلمت الأصناف المذكورة في هذا السند كاملةً وبحالة سليمة خالية من العيوب الظاهرة، ومعها ما يلزمها من ملحقات وضمان.';

    /** @return array{enabled: bool, min_total: ?float, product_ids: list<int>, category_ids: list<int>, courier: bool, ack: string} */
    public static function settings(?Establishment $est): array
    {
        $s = $est?->settings['delivery_receipt'] ?? [];
        $min = isset($s['min_total']) && $s['min_total'] !== null && (float) $s['min_total'] > 0 ? (float) $s['min_total'] : null;

        return [
            'enabled' => (bool) ($s['enabled'] ?? false),
            'min_total' => $min,
            'product_ids' => array_values(array_map('intval', $s['product_ids'] ?? [])),
            'category_ids' => array_values(array_map('intval', $s['category_ids'] ?? [])),
            'courier' => (bool) ($s['courier'] ?? false),
            'ack' => trim((string) ($s['ack'] ?? '')) ?: self::DEFAULT_ACK,
        ];
    }

    /** سبب طلب السند لفاتورة بيع حسب الإعداد، أو null إن لم تتطلبه */
    public static function reasonFor(Invoice $invoice): ?string
    {
        $s = self::settings($invoice->establishment);
        if (! $s['enabled'] || $invoice->kind !== 'sale') {
            return null;
        }
        if ($s['min_total'] !== null && (float) $invoice->total >= $s['min_total'] - 0.004) {
            return 'amount';
        }
        $invoice->loadMissing('items.product:id,category_id');
        $productIds = $invoice->items->pluck('product_id')->filter()->map(fn ($id) => (int) $id);
        if ($s['product_ids'] && $productIds->intersect($s['product_ids'])->isNotEmpty()) {
            return 'product';
        }
        if ($s['category_ids']) {
            // التصنيف يشمل فروعه: يكفي أن يكون أحد أسلاف تصنيف الصنف (أو هو نفسه) مختارًا
            if ($invoice->items->contains(fn ($i) => $i->product?->category_id && array_intersect(CategoryTree::ancestorIds((int) $i->product->category_id), $s['category_ids']))) {
                return 'category';
            }
        }

        return null;
    }

    /** بعد إصدار فاتورة البيع: يُنشأ السند إن تطلّبه الإعداد، أو لتسليم المندوب ($reason = courier حين يُفعَّل) */
    public static function auto(Invoice $invoice, ?string $reason = null): ?DeliveryReceipt
    {
        if ($reason === 'courier' && ! self::settings($invoice->establishment)['courier']) {
            $reason = null;
        }
        $reason = self::reasonFor($invoice) ?? $reason;

        return $reason ? self::create($invoice, $reason) : null;
    }

    /** السند برقمه الثابت (يعيد الموجود) */
    public static function create(Invoice $invoice, string $reason, ?User $user = null): DeliveryReceipt
    {
        if ($invoice->kind !== 'sale') {
            throw ValidationException::withMessages(['invoice' => __('سند الاستلام لفواتير البيع فقط.')]);
        }

        return DB::transaction(function () use ($invoice, $reason, $user) {
            if ($found = DeliveryReceipt::where('invoice_id', $invoice->id)->lockForUpdate()->first()) {
                return $found;
            }
            $invoice->loadMissing('branch');

            return DeliveryReceipt::create([
                'establishment_id' => $invoice->establishment_id,
                'invoice_id' => $invoice->id,
                'number' => DocumentNumber::next($invoice->establishment_id, $invoice->branch_id, 'delivery_receipt', $invoice->branch?->code),
                'reason' => $reason,
                'created_by' => $user?->id,
            ]);
        });
    }

    /**
     * حفظ الاستلام: بيانات المستلم، ومعها توقيع على الشاشة (data URI بصيغة PNG) أو صورة السند الورقي الموقّع، أو كلاهما.
     *
     * @param  array{recipient_name: string, recipient_id_number?: ?string, recipient_phone?: ?string}  $data
     */
    public static function sign(DeliveryReceipt $receipt, array $data, ?string $signature, ?UploadedFile $photo, User $user): DeliveryReceipt
    {
        $png = $signature ? self::decodeSignature($signature) : null;
        if (! $png && ! $photo) {
            throw ValidationException::withMessages(['signature' => __('وقّع على الشاشة أو ارفع صورة السند الموقّع.')]);
        }
        $dir = 'delivery-receipts/'.$receipt->establishment_id;
        $paths = [];
        if ($png) {
            $paths['signature_path'] = $dir.'/'.$receipt->id.'-sig-'.bin2hex(random_bytes(6)).'.png';
            Storage::disk('local')->put($paths['signature_path'], $png);
        }
        if ($photo) {
            $paths['photo_path'] = $photo->storeAs($dir, $receipt->id.'-doc-'.bin2hex(random_bytes(6)).'.'.strtolower($photo->getClientOriginalExtension() ?: 'jpg'), 'local');
        }
        $old = array_filter([isset($paths['signature_path']) ? $receipt->signature_path : null, isset($paths['photo_path']) ? $receipt->photo_path : null]);
        $receipt->forceFill($paths + [
            'recipient_name' => trim($data['recipient_name']),
            'recipient_id_number' => trim((string) ($data['recipient_id_number'] ?? '')) ?: null,
            'recipient_phone' => trim((string) ($data['recipient_phone'] ?? '')) ?: null,
            'signed_at' => now(),
            'signed_by' => $user->id,
        ])->save();
        if ($old) {
            Storage::disk('local')->delete($old);
        }

        return $receipt;
    }

    /** إلغاء الاستلام (خطأ في التوقيع): يرجع السند «غير مستلم» وتُحذف الصور */
    public static function reset(DeliveryReceipt $receipt): void
    {
        Storage::disk('local')->delete(array_filter([$receipt->signature_path, $receipt->photo_path]));
        $receipt->forceFill(['recipient_name' => null, 'recipient_id_number' => null, 'recipient_phone' => null,
            'signature_path' => null, 'photo_path' => null, 'signed_at' => null, 'signed_by' => null])->save();
    }

    public static function printed(DeliveryReceipt $receipt): void
    {
        // إعادة فتح الصفحة خلال دقيقتين (معاينة ثم طباعة) لا تُحسب نسخة جديدة
        if ($receipt->last_printed_at?->gt(now()->subMinutes(2))) {
            return;
        }
        $receipt->forceFill(['prints' => $receipt->prints + 1, 'last_printed_at' => now()])->save();
    }

    /** صورة مضمّنة للطباعة (لا تعتمد على رابط) */
    public static function imageUri(?string $path): ?string
    {
        if (! $path || ! Storage::disk('local')->exists($path) || str_ends_with(strtolower($path), '.pdf')) {
            return null;
        }
        $mime = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) { 'png' => 'image/png', 'webp' => 'image/webp', default => 'image/jpeg' };

        return 'data:'.$mime.';base64,'.base64_encode(Storage::disk('local')->get($path));
    }

    /** يقبل data:image/png;base64 فقط، بحجم معقول، ويتحقق أنها صورة PNG فعلًا */
    private static function decodeSignature(string $uri): ?string
    {
        if (! preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $uri, $m) || strlen($m[1]) > 1_400_000) {
            throw ValidationException::withMessages(['signature' => __('صورة التوقيع غير صالحة.')]);
        }
        $png = base64_decode($m[1], true);
        if ($png === false || ! str_starts_with($png, "\x89PNG\r\n\x1a\n") || @getimagesizefromstring($png) === false) {
            throw ValidationException::withMessages(['signature' => __('صورة التوقيع غير صالحة.')]);
        }

        return $png;
    }
}
