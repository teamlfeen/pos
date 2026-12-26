<?php

namespace App\Services;

use App\Models\CashRegister;
use App\Models\CustomerMeasurement;
use App\Models\Establishment;
use App\Models\InvoiceRequest;
use App\Models\Location;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderPhoto;
use App\Support\DocumentNumber;
use App\Support\StoreDomain;
use App\Support\Tailoring;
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
        $center = ! empty($data['location_id'])
            ? Location::where('branch_id', $branch->id)->where('type', 'service_center')->where('is_active', true)->find($data['location_id'])
                ?? throw ValidationException::withMessages(['location_id' => __('اختر مركز صيانة من الفرع.')])
            : null;
        $kind = isset(WorkOrder::KINDS[$data['kind'] ?? '']) ? $data['kind'] : ($center?->service_kind ?? 'general');

        $order = WorkOrder::create([
            'establishment_id' => $user->establishment_id, 'branch_id' => $branch->id, 'location_id' => $center?->id, 'kind' => $kind,
            'number' => DocumentNumber::next($user->establishment_id, $branch->id, 'work_order', $branch->code),
            'queue_no' => $this->nextQueue($branch->id, $center?->id),
            'intake' => self::intake($data['intake'] ?? [], $kind, $user->establishment) ?: null,
            'items' => $this->items($user, $data['items'] ?? []) ?: null,
            'party_id' => $party?->id,
            'customer_name' => $party ? null : ($data['customer_name'] ?? null),
            'customer_phone' => $party ? null : (isset($data['customer_phone']) ? preg_replace('/^(\+?966)/', '0', $data['customer_phone']) : null),
            'item' => $data['item'], 'identifier' => $data['identifier'] ?? null, 'problem' => $data['problem'], 'tasks' => self::tasks($data['tasks'] ?? []) ?: null,
            'notes' => $data['notes'] ?? null, 'estimate' => $data['estimate'] ?? null, 'promised_on' => $data['promised_on'] ?? null,
            'technician_id' => $this->technician($user, $data['technician_id'] ?? null),
            'status' => 'new', 'user_id' => $user->id,
        ]);
        $this->saveMeasure($order, $data['intake'] ?? [], $user);

        return $order;
    }

    /** تحديث تقرير الفني والملاحظات والقطع والأجور (قبل طلب الفاتورة فقط) */
    public function update(WorkOrder $order, array $data, User $user): WorkOrder
    {
        $fields = collect($data)->only(['report', 'notes', 'estimate', 'promised_on', 'item', 'identifier', 'problem'])->all();
        if (array_key_exists('intake', $data)) {
            $in = $data['intake'] ?? [];
            // نموذج الموقع لا يرسل قائمة الفحص (يعبّئها موظف المعاينة من التطبيق): تبقى كما هي ما لم تُرسل
            if (! array_key_exists('checks', $in) && ! empty($order->intake['checks'])) {
                $in['checks'] = $order->intake['checks'];
            }
            $fields['intake'] = self::intake($in, $order->kind, $order->establishment) ?: null;
            // عنوان الزيارة المنزلية وأجهزتها من طلب العميل (TAS-3953) لا يرسلها نموذج الموقع: تبقى كما هي
            if ($order->isHome() && ! empty($order->intake['home'])) {
                $fields['intake'] = ['home' => $order->intake['home']] + ($fields['intake'] ?? []);
            }
        }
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
            $fields['items'] = $this->markAdded($order, $this->items($user, $data['items'] ?? []));
        }
        $order->update($fields);
        if (array_key_exists('intake', $data)) {
            $this->saveMeasure($order, $data['intake'] ?? [], $user);
        }

        return $order;
    }

    /** «احفظ المقاس في ملف العميل»: يحدّث المقاس المختار إن كان للعميل نفسه وبالقالب نفسه، وإلا يضيف مقاسًا جديدًا، ويربطه بالأمر */
    private function saveMeasure(WorkOrder $order, array $in, User $user): void
    {
        $m = $order->intake['measure'] ?? null;
        if (! $order->isTailoring() || ! $order->party_id || empty($in['save_measure']) || empty($m['values']) || empty($m['template'])) {
            return;
        }
        $row = ['person' => $m['person'] ?? null, 'template' => $m['template'], 'template_label' => $m['title'], 'measures' => $m['values'], 'notes' => $m['notes'] ?? null, 'user_id' => $user->id];
        $saved = ! empty($m['id']) ? CustomerMeasurement::where('party_id', $order->party_id)->where('template', $m['template'])->find($m['id']) : null;
        $saved ? $saved->update($row) : ($saved = CustomerMeasurement::create($row + ['establishment_id' => $order->establishment_id, 'party_id' => $order->party_id]));
        $intake = $order->intake;
        $intake['measure']['id'] = $saved->id;
        $order->forceFill(['intake' => $intake])->save();
    }

    public function setStatus(WorkOrder $order, string $status, User $user): WorkOrder
    {
        if (! in_array($status, WorkOrder::nextFor($order->kind, $order->status), true)) {
            throw ValidationException::withMessages(['status' => __('لا يمكن نقل الأمر من «:from» إلى «:to».', ['from' => WorkOrder::statusLabel($order->status, $order->kind), 'to' => WorkOrder::statusLabel($status, $order->kind)])]);
        }
        // الزيارة المنزلية (TAS-3953): لا يخرج أحد قبل إسناد الفني
        if ($order->isHome() && in_array($status, ['on_way', 'in_progress'], true) && ! $order->technician_id) {
            throw ValidationException::withMessages(['status' => __('أسند الأمر إلى فني قبل الخروج إلى العميل.')]);
        }
        if ($status === 'ready' && ! $order->isTailoring() && ! trim((string) $order->report)) {
            throw ValidationException::withMessages(['report' => __('اكتب تقرير الفني (ما تم إصلاحه) قبل أن يصير جاهزًا.')]);
        }
        if ($status === 'delivered' && $order->items && $order->invoiceRequest?->status !== 'accepted') {
            throw ValidationException::withMessages(['status' => __('حصّل الفاتورة من الصندوق قبل التسليم.')]);
        }
        if ($status === 'delivered' && $order->warranty_of_id) {
            HomeServices::recordClaims($order, $user); // أمر الضمان أُنجز: مطالبة على أسطر فاتورة الأمر الأصلي
        }
        $order->update(['status' => $status] + match ($status) {
            'ready' => ['ready_at' => now()],
            'in_progress' => ['ready_at' => null, 'started_at' => $order->started_at ?? now()],
            'delivered' => ['delivered_at' => now()],
            'new' => ['ready_at' => null],
            default => [],
        });

        return $order;
    }

    /** طلب فاتورة إلى صندوق الفرع بالقطع والأجور، والكاشير يحصّل ويصدر الفاتورة */
    public function requestInvoice(WorkOrder $order, int $registerId, User $user): InvoiceRequest
    {
        if (! $order->items && ! ((float) $order->estimate > 0)) {
            throw ValidationException::withMessages(['items' => __('أضف القطع أو الأجور، أو اكتب قيمة الأمر، أولًا.')]);
        }
        if ($order->invoice_request_id && in_array($order->invoiceRequest?->status, ['pending', 'accepted'], true)) {
            throw ValidationException::withMessages(['items' => __('أُرسل طلب الفاتورة مسبقًا (:number).', ['number' => $order->invoiceRequest->number])]);
        }
        $register = CashRegister::where('branch_id', $order->branch_id)->where('is_active', true)->findOrFail($registerId);

        // السعر يُثبَّت من الأمر (السعر المكتوب أو سعر الصنف الآن)، فإجمالي الفاتورة = إجمالي الأمر بلا عروض تلقائية
        $order->loadMissing('establishment');
        $lines = $order->costing()['lines'];
        $prices = array_column($lines, 'price');
        $items = array_map(fn ($i, $k) => ['price' => $prices[$k] ?? ($i['price'] ?? null)] + $i, $order->items ?? [], array_keys($order->items ?? []));
        // أجرة العمل من قيمة الأمر (WorkOrder::costing) سطرًا في الطلب
        if ($fee = collect($lines)->firstWhere('fee', true)) {
            $items[] = ['product_id' => $fee['product_id'], 'unit_id' => null, 'quantity' => 1, 'price' => $fee['price'], 'discount' => 0, 'desc' => $order->workSummary()];
        }

        return DB::transaction(function () use ($order, $register, $user, $items) {
            // الأمر يُقفل ويُعاد فحص طلبه: نقرتان أو جهازان لا يرسلان طلبَي فاتورة يُحصَّلان مرتين
            $locked = WorkOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($locked->invoice_request_id && in_array(InvoiceRequest::whereKey($locked->invoice_request_id)->value('status'), ['pending', 'accepted'], true)) {
                throw ValidationException::withMessages(['items' => __('أُرسل طلب الفاتورة مسبقًا (:number).', ['number' => InvoiceRequest::whereKey($locked->invoice_request_id)->value('number')])]);
            }
            $req = $this->requests->submit($register, [
                'party_id' => $order->party_id, 'items' => $items,
                'notes' => mb_substr(trim('أمر شغل '.$order->number.' — '.$order->item.($order->identifier ? ' ('.$order->identifier.')' : '')), 0, 500),
            ], $user, true);
            $order->update(['invoice_request_id' => $req->id]);

            return $req;
        });
    }

    /** صورة من الفني: تتصغّر إلى 1280 بكسل وتُحفظ WebP على القرص الخاص */
    public function addPhoto(WorkOrder $order, UploadedFile $file, ?string $caption, User $user, string $stage = 'work'): WorkOrderPhoto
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

        return $order->photos()->create(['path' => $path, 'caption' => $caption ? mb_substr($caption, 0, 120) : null, 'user_id' => $user->id,
            'stage' => isset(WorkOrder::PHOTO_STAGES[$stage]) ? $stage : 'work']);
    }

    /** بنود العمل بأنواعها (الفارغة تُحذف) */
    public static function tasks(array $rows): array
    {
        return collect($rows)->map(fn ($r) => ['type' => isset(WorkOrder::TASK_TYPES[$r['type'] ?? '']) ? $r['type'] : 'other', 'text' => trim((string) ($r['text'] ?? ''))])
            ->filter(fn ($r) => $r['text'] !== '')->values()->all();
    }

    /**
     * بيانات الاستلام حسب النوع: العداد والوقود (0–8) للسيارة، ورمز القفل للجهاز، وقائمة الفحص ونقاط الضرر على رسمة النوع للسيارة والجهاز،
     * والملحقات والحالة للكل
     */
    public static function intake(array $in, string $kind, ?Establishment $est = null): array
    {
        if ($kind === 'tailoring') {
            return self::tailoringIntake($in, $est);
        }
        $views = WorkOrder::viewsFor($kind);
        $checks = WorkOrder::checksFor($kind);
        $out = [
            'accessories' => collect($in['accessories'] ?? [])->map(fn ($a) => mb_substr(trim((string) $a), 0, 60))->filter()->unique()->values()->take(30)->all(),
            'condition' => mb_substr(trim((string) ($in['condition'] ?? '')), 0, 1000),
            'damage' => collect($in['damage'] ?? [])->filter(fn ($d) => isset($views[$d['v'] ?? '']) && is_numeric($d['x'] ?? null) && is_numeric($d['y'] ?? null))
                ->map(fn ($d) => ['v' => $d['v'], 'x' => round(min(100, max(0, (float) $d['x'])), 1), 'y' => round(min(100, max(0, (float) $d['y'])), 1), 'note' => mb_substr(trim((string) ($d['note'] ?? '')), 0, 120)])
                ->values()->take(40)->all(),
        ];
        if (in_array($kind, ['vehicle', 'device'], true)) {
            $out['checks'] = collect(is_array($in['checks'] ?? null) ? $in['checks'] : [])
                ->filter(fn ($c, $k) => isset($checks[$k]) && isset(WorkOrder::CHECK_STATES[is_array($c) ? ($c['s'] ?? '') : $c]))
                ->map(fn ($c) => array_filter(['s' => is_array($c) ? $c['s'] : $c, 'note' => is_array($c) ? (mb_substr(trim((string) ($c['note'] ?? '')), 0, 120) ?: null) : null]))
                ->sortBy(fn ($c, $k) => array_search($k, array_keys($checks), true))->all();
        }
        if ($kind === 'vehicle') {
            $out['odometer'] = is_numeric($in['odometer'] ?? null) ? (int) min(9999999, max(0, $in['odometer'])) : null;
            $out['fuel'] = is_numeric($in['fuel'] ?? null) ? (int) min(8, max(0, $in['fuel'])) : null;
        }
        if ($kind === 'device') {
            $out['passcode'] = mb_substr(trim((string) ($in['passcode'] ?? '')), 0, 40);
        }

        return array_filter($out, fn ($v) => $v !== null && $v !== '' && $v !== []);
    }

    /**
     * أمر التفصيل: عدد القطع، والمقاس (نسخة من القالب وقيمه وصاحبه، ورقم المقاس المحفوظ إن وُجد)، والتفصيلات من خيارات القالب،
     * والقماش (من المحل أو من العميل، بوصفه وأمتاره)، وموعد البروفة
     */
    public static function tailoringIntake(array $in, ?Establishment $est): array
    {
        $tpls = Tailoring::templates($est);
        $m = is_array($in['measure'] ?? null) ? $in['measure'] : [];
        $key = isset($tpls[$m['template'] ?? '']) ? $m['template'] : null;
        $values = Tailoring::measures(is_array($m['values'] ?? null) ? $m['values'] : []);
        $measure = $key || $values ? array_filter([
            'template' => $key, 'title' => $key ? $tpls[$key]['label'] : null,
            'person' => mb_substr(trim((string) ($m['person'] ?? '')), 0, 80) ?: null,
            'values' => $values, 'notes' => mb_substr(trim((string) ($m['notes'] ?? '')), 0, 1000) ?: null,
            'id' => is_numeric($m['id'] ?? null) ? (int) $m['id'] : null,
        ], fn ($v) => $v !== null && $v !== []) : null;
        $styles = $key ? ($tpls[$key]['styles'] ?? []) : [];
        $style = collect(is_array($in['style'] ?? null) ? $in['style'] : [])
            ->filter(fn ($v, $k) => isset($styles[$k]) && is_string($v) && trim($v) !== '')->map(fn ($v) => mb_substr(trim($v), 0, 60))->all();
        $f = is_array($in['fabric'] ?? null) ? $in['fabric'] : [];
        $fabric = array_filter([
            'source' => isset(WorkOrder::FABRIC_SOURCES[$f['source'] ?? '']) ? $f['source'] : null,
            'text' => mb_substr(trim((string) ($f['text'] ?? '')), 0, 150) ?: null,
            'meters' => is_numeric($f['meters'] ?? null) && (float) $f['meters'] > 0 ? round(min(999, (float) $f['meters']), 2) : null,
        ], fn ($v) => $v !== null);
        $fitting = ! empty($in['fitting_on']) && strtotime((string) $in['fitting_on']) ? date('Y-m-d', strtotime((string) $in['fitting_on'])) : null;

        return array_filter([
            'pieces' => is_numeric($in['pieces'] ?? null) ? (int) min(999, max(1, $in['pieces'])) : null,
            'measure' => $measure, 'style' => $style,
            'style_notes' => mb_substr(trim((string) ($in['style_notes'] ?? '')), 0, 1000) ?: null,
            'fabric' => $fabric, 'fitting_on' => $fitting,
        ], fn ($v) => $v !== null && $v !== '' && $v !== []);
    }

    /** رقم الدور اليومي لكل مركز (أو للفرع) */
    private function nextQueue(int $branchId, ?int $locationId): int
    {
        $tz = config('app.display_timezone');
        $from = now($tz)->startOfDay()->timezone(config('app.timezone'));

        return 1 + (int) WorkOrder::where('branch_id', $branchId)->where('location_id', $locationId)
            ->where('created_at', '>=', $from)->max('queue_no');
    }

    /** رابط رفع الصور من الهاتف: رمز جديد صالح ساعتين */
    public function uploadLink(WorkOrder $order): string
    {
        $order->forceFill(['upload_token' => Str::random(40), 'upload_expires_at' => now()->addHours(2)])->save();

        return StoreDomain::route('work-orders.upload', $order->upload_token);
    }

    /** توقيع العميل على ورقة الموافقة (أو التراجع عنه) */
    public function approve(WorkOrder $order, ?string $name, User $user, ?string $signature = null): void
    {
        if ($order->approved_signature) {
            Storage::disk('local')->delete($order->approved_signature);
        }
        $order->forceFill($name !== null
            ? ['approved_at' => now(), 'approved_name' => mb_substr($name, 0, 120), 'approved_by' => $user->id, 'approved_signature' => $signature ? $this->signature($order, $signature) : null]
            : ['approved_at' => null, 'approved_name' => null, 'approved_by' => null, 'approved_signature' => null])->save();
    }

    /** توقيع العميل المرسوم (PNG بصيغة data URL أو base64) يُحفظ على القرص الخاص بعد التحقق أنه صورة */
    private function signature(WorkOrder $order, string $data): string
    {
        $bytes = base64_decode(preg_replace('#^data:image/png;base64,#', '', $data), true);
        $img = $bytes && strlen($bytes) <= 512 * 1024 ? @imagecreatefromstring($bytes) : false;
        if (! $img) {
            throw ValidationException::withMessages(['signature' => __('التوقيع غير صالح، وقّع مرة أخرى.')]);
        }
        imagesavealpha($img, true);
        ob_start();
        imagepng($img, null, 9);
        $png = ob_get_clean();
        imagedestroy($img);
        $path = 'work-orders/'.$order->establishment_id.'/'.$order->id.'-sign-'.Str::lower(Str::random(8)).'.png';
        Storage::disk('local')->put($path, $png);

        return $path;
    }

    /** رابط تقرير الفحص للعميل: رمز ثابت للأمر يُنشأ عند أول مشاركة */
    public function reportLink(WorkOrder $order): string
    {
        if (! $order->report_token) {
            $order->forceFill(['report_token' => Str::random(40)])->save();
        }

        return $order->reportUrl();
    }

    public function deletePhoto(WorkOrderPhoto $photo): void
    {
        Storage::disk('local')->delete($photo->path);
        $photo->delete();
    }

    /** @return list<array{product_id:int, unit_id:?int, quantity:float, discount:float, price?:float}> */
    private function items(User $user, array $items): array
    {
        $estId = $user->establishment_id;
        $override = $user->can('price-override');
        $items = array_values(array_filter($items, fn ($i) => ! empty($i['product_id']) && (float) ($i['quantity'] ?? 0) > 0));
        $ids = array_unique(array_map(fn ($i) => (int) $i['product_id'], $items));
        $products = Product::with('units:id,product_id')->where('establishment_id', $estId)->whereIn('id', $ids)->get()->keyBy('id');
        if ($products->count() !== count($ids)) {
            throw ValidationException::withMessages(['items' => __('تحقق من الأصناف.')]);
        }

        return array_map(function ($i) use ($products, $override) {
            $unit = ! empty($i['unit_id']) ? (int) $i['unit_id'] : null;
            if ($unit && ! $products[(int) $i['product_id']]->units->contains('id', $unit)) {
                throw ValidationException::withMessages(['items' => __('وحدة غير صحيحة للصنف.')]);
            }

            $row = ['product_id' => (int) $i['product_id'], 'unit_id' => $unit, 'quantity' => round((float) $i['quantity'], 3), 'discount' => round((float) ($i['discount'] ?? 0), 2)];
            // السعر المكتوب في الأمر يُثبَّت في طلب الفاتورة (فارغ = سعر الصنف وقت التحصيل)
            // بلا صلاحية تعديل السعر: يُكتب السعر للصنف الذي بلا سعر فقط (مثل أجرة العمل)
            if (isset($i['price']) && $i['price'] !== '' && $i['price'] !== null && ($override || (float) $products[(int) $i['product_id']]->price <= 0)) {
                $row['price'] = round((float) $i['price'], 2);
            }

            return $row;
        }, $items);
    }

    /**
     * البند الجديد بعد بدء العمل يُوسم added_at (قطعة أو عمل أُضيف أثناء العمل)، والبند الموجود يحتفظ بوسمه.
     * التطابق بالصنف والوحدة.
     */
    private function markAdded(WorkOrder $order, array $rows): array
    {
        $old = collect($order->items ?? [])->keyBy(fn ($i) => $i['product_id'].':'.($i['unit_id'] ?? ''));
        $working = $order->status !== 'new';

        return array_map(function ($r) use ($old, $working) {
            $prev = $old[$r['product_id'].':'.($r['unit_id'] ?? '')] ?? null;
            $at = $prev ? ($prev['added_at'] ?? null) : ($working ? now()->toIso8601String() : null);

            return $at ? $r + ['added_at' => $at] : $r;
        }, $rows);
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
