<?php

namespace App\Services;

use App\Models\CashRegister;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderPhoto;
use App\Support\DocumentNumber;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** أوامر الشغل: الاستلام، وتقرير الفني وصوره، والحالات، ثم طلب فاتورة للصندوق بالقطع والأجور */
class WorkOrderService
{
    public const MAX_PHOTOS = 12;

    public function __construct(private readonly InvoiceRequestService $requests) {}

    public function create(array $data, User $user): WorkOrder
    {
        $branch = $user->establishment->branches()->whereIn('id', $user->branchIds())->findOrFail($data['branch_id']);
        $party = ! empty($data['party_id']) ? Party::where('establishment_id', $user->establishment_id)->findOrFail($data['party_id']) : null;

        return WorkOrder::create([
            'establishment_id' => $user->establishment_id, 'branch_id' => $branch->id,
            'number' => DocumentNumber::next($user->establishment_id, $branch->id, 'work_order', $branch->code),
            'party_id' => $party?->id,
            'customer_name' => $party ? null : ($data['customer_name'] ?? null),
            'customer_phone' => $party ? null : (isset($data['customer_phone']) ? preg_replace('/^(\+?966)/', '0', $data['customer_phone']) : null),
            'item' => $data['item'], 'identifier' => $data['identifier'] ?? null, 'problem' => $data['problem'], 'tasks' => self::tasks($data['tasks'] ?? []) ?: null,
            'notes' => $data['notes'] ?? null, 'estimate' => $data['estimate'] ?? null, 'promised_on' => $data['promised_on'] ?? null,
            'technician_id' => $this->technician($user, $data['technician_id'] ?? null),
            'status' => 'new', 'user_id' => $user->id,
        ]);
    }

    /** تحديث تقرير الفني والملاحظات والقطع والأجور (قبل طلب الفاتورة فقط) */
    public function update(WorkOrder $order, array $data, User $user): WorkOrder
    {
        $fields = collect($data)->only(['report', 'notes', 'estimate', 'promised_on', 'item', 'identifier', 'problem'])->all();
        if (array_key_exists('tasks', $data)) {
            $fields['tasks'] = self::tasks($data['tasks'] ?? []);
        }
        if (array_key_exists('technician_id', $data)) {
            $fields['technician_id'] = $this->technician($user, $data['technician_id']);
        }
        if (array_key_exists('items', $data)) {
            if ($order->invoice_request_id && $order->invoiceRequest?->status !== 'cancelled' && $order->invoiceRequest?->status !== 'rejected') {
                throw ValidationException::withMessages(['items' => __('أُرسل طلب الفاتورة — ألغِه من «طلبات الفواتير» قبل تعديل القطع والأجور.')]);
            }
            $fields['items'] = $this->items($order->establishment_id, $data['items'] ?? []);
        }
        $order->update($fields);

        return $order;
    }

    public function setStatus(WorkOrder $order, string $status, User $user): WorkOrder
    {
        if (! in_array($status, WorkOrder::NEXT[$order->status] ?? [], true)) {
            throw ValidationException::withMessages(['status' => __('لا يمكن نقل الأمر من «:from» إلى «:to».', ['from' => __(WorkOrder::STATUSES[$order->status]), 'to' => __(WorkOrder::STATUSES[$status] ?? $status)])]);
        }
        if ($status === 'ready' && ! trim((string) $order->report)) {
            throw ValidationException::withMessages(['report' => __('اكتب تقرير الفني (ما تم إصلاحه) قبل أن يصير جاهزًا.')]);
        }
        if ($status === 'delivered' && $order->items && $order->invoiceRequest?->status !== 'accepted') {
            throw ValidationException::withMessages(['status' => __('حصّل الفاتورة من الصندوق قبل التسليم.')]);
        }
        $order->update(['status' => $status] + match ($status) {
            'ready' => ['ready_at' => now()],
            'delivered' => ['delivered_at' => now()],
            'new', 'in_progress' => ['ready_at' => null],
            default => [],
        });

        return $order;
    }

    /** طلب فاتورة إلى صندوق الفرع بالقطع والأجور، والكاشير يحصّل ويصدر الفاتورة */
    public function requestInvoice(WorkOrder $order, int $registerId, User $user): \App\Models\InvoiceRequest
    {
        if (! $order->items) {
            throw ValidationException::withMessages(['items' => __('أضف القطع أو الأجور أولًا.')]);
        }
        if ($order->invoice_request_id && in_array($order->invoiceRequest?->status, ['pending', 'accepted'], true)) {
            throw ValidationException::withMessages(['items' => __('أُرسل طلب الفاتورة مسبقًا (:number).', ['number' => $order->invoiceRequest->number])]);
        }
        $register = CashRegister::where('branch_id', $order->branch_id)->where('is_active', true)->findOrFail($registerId);

        return DB::transaction(function () use ($order, $register, $user) {
            $req = $this->requests->submit($register, [
                'party_id' => $order->party_id, 'items' => $order->items,
                'notes' => mb_substr(trim('أمر شغل '.$order->number.' — '.$order->item.($order->identifier ? ' ('.$order->identifier.')' : '')), 0, 500),
            ], $user);
            $order->update(['invoice_request_id' => $req->id]);

            return $req;
        });
    }

    /** صورة من الفني: تتصغّر إلى 1280 بكسل وتُحفظ WebP على القرص الخاص */
    public function addPhoto(WorkOrder $order, UploadedFile $file, ?string $caption, User $user): WorkOrderPhoto
    {
        if ($order->photos()->count() >= self::MAX_PHOTOS) {
            throw ValidationException::withMessages(['photo' => __('الحد :n صورة لكل أمر.', ['n' => self::MAX_PHOTOS])]);
        }
        $src = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if (! $src) {
            throw ValidationException::withMessages(['photo' => __('الملف ليس صورة صالحة (JPG أو PNG أو WebP).')]);
        }
        [$w, $h] = [imagesx($src), imagesy($src)];
        $scale = min(1, 1280 / max($w, $h));
        $dst = imagecreatetruecolor($nw = max(1, (int) round($w * $scale)), $nh = max(1, (int) round($h * $scale)));
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        ob_start();
        imagewebp($dst, null, 80);
        $bytes = ob_get_clean();
        imagedestroy($src);
        imagedestroy($dst);
        $path = 'work-orders/'.$order->establishment_id.'/'.$order->id.'-'.Str::lower(Str::random(12)).'.webp';
        Storage::disk('local')->put($path, $bytes);

        return $order->photos()->create(['path' => $path, 'caption' => $caption ? mb_substr($caption, 0, 120) : null, 'user_id' => $user->id]);
    }

    /** بنود العمل بأنواعها (الفارغة تُحذف) */
    public static function tasks(array $rows): array
    {
        return collect($rows)->map(fn ($r) => ['type' => isset(WorkOrder::TASK_TYPES[$r['type'] ?? '']) ? $r['type'] : 'other', 'text' => trim((string) ($r['text'] ?? ''))])
            ->filter(fn ($r) => $r['text'] !== '')->values()->all();
    }

    /** رابط رفع الصور من الهاتف: رمز جديد صالح ساعتين */
    public function uploadLink(WorkOrder $order): string
    {
        $order->forceFill(['upload_token' => Str::random(40), 'upload_expires_at' => now()->addHours(2)])->save();

        return route('work-orders.upload', $order->upload_token);
    }

    /** توقيع العميل على ورقة الموافقة (أو التراجع عنه) */
    public function approve(WorkOrder $order, ?string $name, User $user): void
    {
        $order->forceFill($name !== null
            ? ['approved_at' => now(), 'approved_name' => mb_substr($name, 0, 120), 'approved_by' => $user->id]
            : ['approved_at' => null, 'approved_name' => null, 'approved_by' => null])->save();
    }

    public function deletePhoto(WorkOrderPhoto $photo): void
    {
        Storage::disk('local')->delete($photo->path);
        $photo->delete();
    }

    /** @return list<array{product_id:int, unit_id:?int, quantity:float, discount:float}> */
    private function items(int $estId, array $items): array
    {
        $items = array_values(array_filter($items, fn ($i) => ! empty($i['product_id']) && (float) ($i['quantity'] ?? 0) > 0));
        $ids = array_unique(array_map(fn ($i) => (int) $i['product_id'], $items));
        $products = Product::with('units:id,product_id')->where('establishment_id', $estId)->whereIn('id', $ids)->get()->keyBy('id');
        if ($products->count() !== count($ids)) {
            throw ValidationException::withMessages(['items' => __('تحقق من الأصناف.')]);
        }

        return array_map(function ($i) use ($products) {
            $unit = ! empty($i['unit_id']) ? (int) $i['unit_id'] : null;
            if ($unit && ! $products[(int) $i['product_id']]->units->contains('id', $unit)) {
                throw ValidationException::withMessages(['items' => __('وحدة غير صحيحة للصنف.')]);
            }

            return ['product_id' => (int) $i['product_id'], 'unit_id' => $unit, 'quantity' => round((float) $i['quantity'], 3), 'discount' => round((float) ($i['discount'] ?? 0), 2)];
        }, $items);
    }

    private function technician(User $user, $id): ?int
    {
        if (! $id) {
            return null;
        }

        return User::where('establishment_id', $user->establishment_id)->where('is_active', true)->whereKey((int) $id)->value('id')
            ?? throw ValidationException::withMessages(['technician_id' => __('اختر فنيًا من موظفي المنشأة.')]);
    }
}
