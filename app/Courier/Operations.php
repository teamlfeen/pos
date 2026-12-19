<?php

namespace App\Courier;

use App\Models\CourierRun;
use App\Models\Establishment;
use App\Models\Manifest;
use App\Models\ServicePoint;
use App\Models\Shipment;
use App\Models\ShipmentPiece;
use App\Models\ShipmentScan;
use App\Models\User;
use App\Services\DeliveryReceipts;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * تشغيل شركة الشحن (TAS-3370، المرحلة 3): مسح القطع عند استلامها في المحطات، وكشوف التحميل بين المحطات، وجولات المندوبين،
 * وإثبات التسليم (رمز التسليم، والمستلم، والتوقيع، والصورة، والهوية، والتحصيل). كل مسح يُسجَّل بالقطعة، والشحنة تنتقل حالتها
 * مع أول قطعة، وما لم يُمسح من قطعها يظهر ناقصًا.
 */
final class Operations
{
    /** الحالات التي تقبل الإضافة إلى كشف أو جولة */
    public const LOADABLE = ['picked_up', 'at_hub'];

    public const RUNNABLE = ['picked_up', 'at_hub', 'failed'];

    public const COD_METHODS = ['cash' => 'نقد', 'card' => 'شبكة'];

    public const RELATIONS = ['self' => 'المستلم نفسه', 'family' => 'أحد أفراد الأسرة', 'colleague' => 'زميل أو موظف استقبال', 'other' => 'آخر'];

    /**
     * الشحنة (والقطعة إن مُسح باركودها) من رمز مقروء: باركود القطعة (الرقم-01) أو رقم البوليصة.
     *
     * @return array{0: Shipment, 1: ?ShipmentPiece}
     */
    public static function resolve(Establishment $est, string $code): array
    {
        $code = strtoupper(trim($code));
        if (preg_match('/^(\d{12})-(\d{1,3})$/', $code, $m)) {
            $shipment = Shipment::query()->where(['establishment_id' => $est->id, 'number' => $m[1]])->first();
            $piece = $shipment?->pieces()->where('seq', (int) $m[2])->first();
            if ($shipment && $piece) {
                return [$shipment, $piece];
            }
        } elseif (preg_match('/^\d{12}$/', $code) && ($shipment = Shipment::query()->where(['establishment_id' => $est->id, 'number' => $code])->first())) {
            return [$shipment, null];
        }

        throw ValidationException::withMessages(['code' => __('لم نجد شحنة أو قطعة بالرمز «:code».', ['code' => mb_substr($code, 0, 30)])]);
    }

    // ── المسح في المحطة ──

    /**
     * استلام قطعة (أو الشحنة كلها برقمها) في محطة: في وجهة الاستلام تصير «جاهزة للاستلام»، وفي غيرها «في مركز الفرز»،
     * والشحنة التي لم تُستلم من المرسل بعد تصير «استُلمت من المرسل» في نقطة غير مركز. تكرار المسح لا يكرر الحالة.
     *
     * @return array{shipment: Shipment, scanned: int, total: int, changed: bool}
     */
    public static function inbound(Establishment $est, string $code, ServicePoint $point, ?User $user = null, ?Manifest $manifest = null): array
    {
        [$s, $piece] = self::resolve($est, $code);
        if ($s->isFinal()) {
            throw ValidationException::withMessages(['code' => __('الشحنة :number «:status».', ['number' => $s->number, 'status' => $s->statusLabel()])]);
        }
        if ($s->run_id && $s->status === 'out_for_delivery') {
            throw ValidationException::withMessages(['code' => __('الشحنة :number مع المندوب في جولة. سجّل نتيجتها في الجولة.', ['number' => $s->number])]);
        }

        // الخزانة بلا موظف: المسح فيها إيداع في خانة (يفتحها الجهاز)
        if ($point->type === 'locker') {
            $already = $s->status === 'ready_for_pickup' && $s->current_point_id === $point->id && $s->compartment !== null;
            $c = $already ? $s->compartment : Lockers::deposit($s, $point, $user);
            self::scan($s, null, $point, $manifest ? 'unload' : 'inbound', $user, $manifest);

            return ['shipment' => $s->refresh(), 'scanned' => $s->pieces_count, 'total' => $s->pieces_count, 'changed' => ! $already, 'compartment' => $c->code];
        }
        $target = self::arrivalStatus($s, $point);
        $changed = false;
        if ($s->status !== $target || $s->current_point_id !== $point->id) {
            // أودعها المرسل في المحطة نفسها التي تُستلم منها: تُستلم منه أولًا ثم تصير جاهزة
            if ($s->status === 'created' && ! in_array($target, Shipments::next($s), true) && in_array($target, Shipments::NEXT['picked_up'], true)) {
                Shipments::advance($s, 'picked_up', $point, $user);
            }
            if (! in_array($target, Shipments::next($s), true)) {
                throw ValidationException::withMessages(['code' => __('لا يمكن استلام الشحنة :number في «:point» وهي «:status».', ['number' => $s->number, 'point' => $point->displayName(), 'status' => $s->statusLabel()])]);
            }
            Shipments::advance($s, $target, $point, $user, $manifest ? __('من الكشف :number', ['number' => $manifest->number]) : null);
            $changed = true;
        }
        self::scan($s, $piece, $point, $manifest ? 'unload' : 'inbound', $user, $manifest);
        if (! $manifest) {
            // مُسحت في الوجهة خارج شاشة الكشف: تُعلَّم واصلة في كشفها المرسَل إلى هذه المحطة
            $sent = $s->manifests()->where(['manifests.status' => 'dispatched', 'manifests.to_point_id' => $point->id])->pluck('manifests.id');
            foreach ($sent as $id) {
                $s->manifests()->updateExistingPivot($id, ['received_at' => now()]);
            }
        }

        return ['shipment' => $s->refresh(), 'scanned' => self::scannedHere($s, $point, $manifest ? 'unload' : 'inbound'), 'total' => $s->pieces_count, 'changed' => $changed];
    }

    /** حالة الشحنة عند وصولها إلى محطة */
    public static function arrivalStatus(Shipment $s, ServicePoint $point): string
    {
        if ($s->method !== 'door' && $point->id === $s->destination_point_id) {
            return 'ready_for_pickup';
        }
        if ($s->status === 'created' && $point->type !== 'hub') {
            return 'picked_up';
        }

        return 'at_hub';
    }

    /** يسجل مسح القطعة، أو كل القطع إن مُسح رقم البوليصة */
    private static function scan(Shipment $s, ?ShipmentPiece $piece, ?ServicePoint $point, string $kind, ?User $user, ?Manifest $manifest = null, ?CourierRun $run = null): void
    {
        $ids = $piece ? [$piece->id] : $s->pieces()->pluck('id')->all();
        foreach ($ids as $id) {
            ShipmentScan::create(['shipment_id' => $s->id, 'piece_id' => $id, 'service_point_id' => $point?->id, 'kind' => $kind,
                'manifest_id' => $manifest?->id, 'run_id' => $run?->id, 'user_id' => $user?->id]);
        }
    }

    /** عدد القطع المختلفة الممسوحة في المحطة منذ آخر تغيير لحالة الشحنة */
    public static function scannedHere(Shipment $s, ServicePoint $point, string $kind = 'inbound'): int
    {
        return ShipmentScan::query()->where(['shipment_id' => $s->id, 'service_point_id' => $point->id, 'kind' => $kind])
            ->where('created_at', '>=', $s->status_at)->distinct()->count('piece_id');
    }

    // ── كشوف التحميل ──

    public static function openManifest(Establishment $est, ServicePoint $from, ServicePoint $to, array $d = [], ?User $user = null): Manifest
    {
        if ($from->id === $to->id) {
            throw ValidationException::withMessages(['to_point_id' => __('اختر وجهة غير محطة التحميل.')]);
        }

        return Manifest::create(['establishment_id' => $est->id, 'number' => self::newNumber(Manifest::class, $est, 'MF'),
            'from_point_id' => $from->id, 'to_point_id' => $to->id, 'vehicle' => $d['vehicle'] ?? null, 'driver_name' => $d['driver_name'] ?? null,
            'note' => $d['note'] ?? null, 'created_by' => $user?->id]);
    }

    /** يضيف الشحنة إلى الكشف بمسح قطعة منها أو رقمها: في محطة التحميل، وغير محمّلة في كشف آخر لم يُستلم */
    public static function load(Manifest $manifest, string $code, ?User $user = null): Shipment
    {
        if ($manifest->status !== 'open') {
            throw ValidationException::withMessages(['code' => __('أُرسل الكشف :number ولا يقبل شحنات جديدة.', ['number' => $manifest->number])]);
        }
        [$s, $piece] = self::resolve($manifest->establishment, $code);
        $from = $manifest->from;
        if (! in_array($s->status, self::LOADABLE, true) || $s->current_point_id !== $from->id) {
            throw ValidationException::withMessages(['code' => __('الشحنة :number ليست في «:point» (حالتها «:status»). امسحها في المحطة أولًا.', ['number' => $s->number, 'point' => $from->displayName(), 'status' => $s->statusLabel()])]);
        }
        if ($s->run_id) {
            throw ValidationException::withMessages(['code' => __('الشحنة :number في جولة مندوب.', ['number' => $s->number])]);
        }
        $other = $s->manifests()->where('manifests.id', '!=', $manifest->id)->whereIn('manifests.status', ['open', 'dispatched'])->first();
        if ($other) {
            throw ValidationException::withMessages(['code' => __('الشحنة :number في الكشف :manifest.', ['number' => $s->number, 'manifest' => $other->number])]);
        }
        $manifest->shipments()->syncWithoutDetaching([$s->id]);
        self::scan($s, $piece, $from, 'load', $user, $manifest);

        return $s;
    }

    public static function unload(Manifest $manifest, Shipment $s): void
    {
        if ($manifest->status !== 'open') {
            throw ValidationException::withMessages(['code' => __('أُرسل الكشف :number ولا يمكن تعديله.', ['number' => $manifest->number])]);
        }
        $manifest->shipments()->detach($s->id);
    }

    /** إرسال الكشف: كل شحناته «في الطريق» */
    public static function dispatch(Manifest $manifest, ?User $user = null): Manifest
    {
        if ($manifest->status !== 'open' || ! $manifest->shipments()->exists()) {
            throw ValidationException::withMessages(['manifest' => __('أضف شحنة واحدة على الأقل إلى الكشف قبل إرساله.')]);
        }
        DB::transaction(function () use ($manifest, $user) {
            foreach ($manifest->shipments as $s) {
                Shipments::advance($s, 'in_transit', $manifest->from, $user, __('في الكشف :number إلى «:point»', ['number' => $manifest->number, 'point' => $manifest->to->displayName()]));
            }
            $manifest->forceFill(['status' => 'dispatched', 'dispatched_at' => now(), 'dispatched_by' => $user?->id])->save();
        });

        return $manifest;
    }

    /** مسح قطعة من الكشف في الوجهة: تصل الشحنة إليها، وتُعلَّم واصلة في الكشف */
    public static function receive(Manifest $manifest, string $code, ?User $user = null): array
    {
        if ($manifest->status !== 'dispatched') {
            throw ValidationException::withMessages(['code' => __('الكشف :number «:status».', ['number' => $manifest->number, 'status' => $manifest->statusLabel()])]);
        }
        [$s] = self::resolve($manifest->establishment, $code);
        if (! $manifest->shipments()->whereKey($s->id)->exists()) {
            throw ValidationException::withMessages(['code' => __('الشحنة :number ليست في الكشف :manifest.', ['number' => $s->number, 'manifest' => $manifest->number])]);
        }
        $result = self::inbound($manifest->establishment, $code, $manifest->to, $user, $manifest);
        $manifest->shipments()->updateExistingPivot($s->id, ['received_at' => now()]);

        return $result;
    }

    /** إغلاق الكشف بعد الاستلام: ما لم يُمسح منه يبقى «في الطريق» ويُسجَّل في سجله أنه لم يصل */
    public static function close(Manifest $manifest, ?User $user = null): array
    {
        if ($manifest->status !== 'dispatched') {
            throw ValidationException::withMessages(['manifest' => __('الكشف :number «:status».', ['number' => $manifest->number, 'status' => $manifest->statusLabel()])]);
        }
        $missing = $manifest->shipments()->wherePivotNull('received_at')->get();
        DB::transaction(function () use ($manifest, $missing, $user) {
            foreach ($missing as $s) {
                $s->events()->create(['status' => $s->status, 'service_point_id' => $manifest->to_point_id, 'user_id' => $user?->id,
                    'note' => __('لم تصل مع الكشف :number.', ['number' => $manifest->number])]);
            }
            $manifest->forceFill(['status' => 'received', 'received_at' => now(), 'received_by' => $user?->id])->save();
        });

        return $missing->pluck('number')->all();
    }

    // ── جولات المندوبين ──

    /** المندوبون: موظفو المنشأة الفعّالون بصلاحية التوصيل */
    public static function drivers(Establishment $est)
    {
        return User::query()->where(['establishment_id' => $est->id, 'is_active' => true])->with('roleModel')->orderBy('name')->get()
            ->filter(fn (User $u) => $u->hasPermission('deliver'))->values();
    }

    public static function openRun(Establishment $est, User $driver, ServicePoint $point, ?User $user = null): CourierRun
    {
        if ($driver->establishment_id !== $est->id || ! $driver->is_active || ! $driver->hasPermission('deliver')) {
            throw ValidationException::withMessages(['driver_id' => __('المندوب موظف فعّال لديه صلاحية التوصيل.')]);
        }
        $busy = CourierRun::query()->where(['establishment_id' => $est->id, 'driver_id' => $driver->id])->whereIn('status', ['open', 'out'])->first();
        if ($busy) {
            throw ValidationException::withMessages(['driver_id' => __(':name لديه الجولة :number لم تُغلق.', ['name' => $driver->name, 'number' => $busy->number])]);
        }

        return CourierRun::create(['establishment_id' => $est->id, 'number' => self::newNumber(CourierRun::class, $est, 'RN'),
            'driver_id' => $driver->id, 'service_point_id' => $point->id, 'created_by' => $user?->id]);
    }

    /** يسند الشحنة إلى الجولة: توصيل للباب، وفي محطة الجولة، وغير مسلَّمة ولا في جولة أخرى */
    public static function assign(CourierRun $run, string $code, ?User $user = null): Shipment
    {
        if ($run->status !== 'open') {
            throw ValidationException::withMessages(['code' => __('خرجت الجولة :number ولا تقبل شحنات جديدة.', ['number' => $run->number])]);
        }
        [$s, $piece] = self::resolve($run->establishment, $code);
        if ($s->method !== 'door') {
            throw ValidationException::withMessages(['code' => __('الشحنة :number تُستلم من «:point» ولا تخرج مع مندوب.', ['number' => $s->number, 'point' => $s->destination?->displayName()])]);
        }
        if (! in_array($s->status, self::RUNNABLE, true) || $s->current_point_id !== $run->service_point_id) {
            throw ValidationException::withMessages(['code' => __('الشحنة :number ليست في «:point» (حالتها «:status»).', ['number' => $s->number, 'point' => $run->point->displayName(), 'status' => $s->statusLabel()])]);
        }
        if ($s->run_id && $s->run_id !== $run->id) {
            throw ValidationException::withMessages(['code' => __('الشحنة :number في جولة أخرى.', ['number' => $s->number])]);
        }
        $s->forceFill(['run_id' => $run->id, 'driver_id' => $run->driver_id])->save();
        self::scan($s, $piece, $run->point, 'run', $user, null, $run);

        return $s;
    }

    public static function unassign(CourierRun $run, Shipment $s): void
    {
        if ($run->status !== 'open' || $s->run_id !== $run->id) {
            throw ValidationException::withMessages(['code' => __('لا يمكن إخراج الشحنة من جولة خرجت.')]);
        }
        $s->forceFill(['run_id' => null, 'driver_id' => null])->save();
    }

    /** خروج الجولة: كل شحناتها «خرجت للتوصيل» وتصل المستلمين رسائل برمز التسليم */
    public static function start(CourierRun $run, ?User $user = null): CourierRun
    {
        $shipments = $run->shipments()->get();
        if ($run->status !== 'open' || $shipments->isEmpty()) {
            throw ValidationException::withMessages(['run' => __('أسند شحنة واحدة على الأقل إلى الجولة قبل خروجها.')]);
        }
        foreach ($shipments as $s) {
            Shipments::advance($s, 'out_for_delivery', $run->point, $user, __('مع :name في الجولة :number', ['name' => $run->driver->name, 'number' => $run->number]));
        }
        $run->forceFill(['status' => 'out', 'started_at' => now(), 'cod_expected' => round($shipments->sum('cod_amount'), 2)])->save();

        return $run;
    }

    /**
     * إثبات التسليم: اسم المستلم وصلته، ورمز التسليم (إلزامي في الاستلام من نقطة أو خزانة، واختياري للمندوب)، والتوقيع والصورة
     * والهوية حسب نوع الشحن، وطريقة تحصيل المبلغ إن وُجد. الموقع (lat/lng) يُحفظ إن أرسله الجهاز.
     */
    public static function deliver(Shipment $s, array $d, ?string $signature = null, ?UploadedFile $photo = null, ?User $user = null): Shipment
    {
        if (! in_array('delivered', Shipments::next($s), true)) {
            throw ValidationException::withMessages(['status' => __('لا يمكن تسليم الشحنة :number وهي «:status».', ['number' => $s->number, 'status' => $s->statusLabel()])]);
        }
        $extra = $s->extra ?? [];
        $errors = [];
        if (blank($d['recipient_name'] ?? null)) {
            $errors['recipient_name'] = __('اكتب اسم من استلم الشحنة.');
        }
        $code = preg_replace('/\D/', '', (string) ($d['code'] ?? ''));
        if ($code !== '' && $code !== (string) $s->delivery_code) {
            $errors['code'] = __('رمز التسليم غير صحيح.');
        } elseif ($code === '' && $s->status === 'ready_for_pickup') {
            $errors['code'] = __('اطلب من المستلم رمز التسليم الذي وصله في الرسالة.');
        }
        if (! empty($extra['id_check']) && blank($d['id_number'] ?? null)) {
            $errors['id_number'] = __('نوع الشحنة يتطلب رقم هوية المستلم.');
        }
        if (! empty($extra['signature']) && blank($signature)) {
            $errors['signature'] = __('نوع الشحنة يتطلب توقيع المستلم.');
        }
        if (! empty($extra['photo']) && ! $photo) {
            $errors['photo'] = __('نوع الشحنة يتطلب صورة عند التسليم.');
        }
        $method = $d['cod_method'] ?? null;
        if ($s->cod_amount > 0 && ! isset(self::COD_METHODS[$method])) {
            $errors['cod_method'] = __('اختر طريقة تحصيل :amount.', ['amount' => number_format($s->cod_amount, 2)]);
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        $png = $signature ? DeliveryReceipts::decodeSignature($signature) : null;

        $dir = 'shipments/pod/'.$s->establishment_id;
        $paths = [];
        if ($png) {
            $paths['pod_signature_path'] = $dir.'/'.$s->id.'-sig-'.bin2hex(random_bytes(6)).'.png';
            Storage::disk('local')->put($paths['pod_signature_path'], $png);
        }
        if ($photo) {
            $paths['pod_photo_path'] = $photo->storeAs($dir, $s->id.'-photo-'.bin2hex(random_bytes(6)).'.'.($photo->extension() ?: 'jpg'), 'local');
        }
        $lat = isset($d['lat']) && is_numeric($d['lat']) && abs((float) $d['lat']) <= 90 ? round((float) $d['lat'], 6) : null;
        $lng = isset($d['lng']) && is_numeric($d['lng']) && abs((float) $d['lng']) <= 180 ? round((float) $d['lng'], 6) : null;
        $pod = array_filter([
            'name' => trim((string) $d['recipient_name']), 'relation' => isset(self::RELATIONS[$d['relation'] ?? '']) ? $d['relation'] : null,
            'id_number' => $d['id_number'] ?? null, 'lat' => $lat, 'lng' => $lng, 'code_ok' => $code !== '' ? true : null,
            'by' => $user?->name,
        ], fn ($v) => $v !== null && $v !== '');

        DB::transaction(function () use ($s, $paths, $pod, $method, $user) {
            $s->forceFill($paths + ['pod' => $pod, 'cod_collected' => $s->cod_amount > 0 ? $s->cod_amount : 0, 'cod_method' => $s->cod_amount > 0 ? $method : null])->save();
            Shipments::advance($s, 'delivered', $s->status === 'ready_for_pickup' ? $s->destination : null, $user,
                __('استلمها :name', ['name' => $pod['name']]).(isset($pod['relation']) ? ' ('.__(self::RELATIONS[$pod['relation']]).')' : ''));
            if ($s->run_id) {
                self::recount($s->run);
            }
        });

        return $s;
    }

    /** بيانات نافذة التسليم للشحنة (deliverShipment في courier/_deliver) */
    public static function dialog(Shipment $s, string $cur): array
    {
        $extra = $s->extra ?? [];

        return ['url' => route('courier.shipments.deliver', $s), 'number' => $s->number, 'receiver' => $s->receiver_name,
            'cod' => $s->cod_amount > 0, 'cod_label' => number_format($s->cod_amount, 2).' '.$cur,
            'id' => ! empty($extra['id_check']), 'sig' => ! empty($extra['signature']), 'photo' => ! empty($extra['photo'])];
    }

    /** تعذّر التسليم: السبب إلزامي، وتعود الشحنة مع المندوب عند إغلاق الجولة */
    public static function fail(Shipment $s, string $note, ?User $user = null): Shipment
    {
        return Shipments::advance($s, 'failed', null, $user, $note);
    }

    /**
     * إغلاق الجولة بعد تسجيل نتيجة كل شحنة: ما تعذّر تسليمه يعود إلى محطة الجولة، ويُسجَّل المبلغ النقدي الذي سلّمه المندوب
     * مقابل ما حصّله.
     */
    public static function closeRun(CourierRun $run, float $handed, ?User $user = null): CourierRun
    {
        if ($run->status !== 'out') {
            throw ValidationException::withMessages(['run' => __('الجولة :number «:status».', ['number' => $run->number, 'status' => $run->statusLabel()])]);
        }
        $pending = $run->shipments()->where('status', 'out_for_delivery')->pluck('number');
        if ($pending->isNotEmpty()) {
            throw ValidationException::withMessages(['run' => __('سجّل نتيجة كل شحنة قبل إغلاق الجولة: :list.', ['list' => $pending->implode('، ')])]);
        }
        DB::transaction(function () use ($run, $handed, $user) {
            foreach ($run->shipments()->where('status', 'failed')->get() as $s) {
                Shipments::advance($s, 'at_hub', $run->point, $user, __('عادت مع المندوب من الجولة :number', ['number' => $run->number]));
                $s->forceFill(['run_id' => null, 'driver_id' => null])->save();
            }
            self::recount($run);
            $run->forceFill(['status' => 'closed', 'closed_at' => now(), 'closed_by' => $user?->id, 'cod_handed' => round(max(0, $handed), 2)])->save();
        });

        return $run;
    }

    /** ما حصّله المندوب نقدًا في الجولة (الشبكة لا تدخل عهدته) */
    private static function recount(CourierRun $run): void
    {
        $run->forceFill(['cod_collected' => round((float) $run->shipments()->where('cod_method', 'cash')->sum('cod_collected'), 2)])->save();
    }

    /** رقم متسلسل يومي لكل منشأة: MF-261211-1 */
    private static function newNumber(string $model, Establishment $est, string $prefix): string
    {
        $base = $prefix.'-'.now(config('app.display_timezone'))->format('ymd').'-';
        $n = $model::query()->where('establishment_id', $est->id)->where('number', 'like', $base.'%')->count() + 1;
        while ($model::query()->where(['establishment_id' => $est->id, 'number' => $base.$n])->exists()) {
            $n++;
        }

        return $base.$n;
    }
}
