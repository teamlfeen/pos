<?php

namespace App\PublicApi;

use App\Jobs\DeliverWebhook;
use App\Models\ApiEvent;
use App\Models\ApiWebhook;
use App\Models\ApiWebhookDelivery;
use App\Models\Appointment;
use App\Models\Establishment;
use App\Models\Invoice;
use App\Models\KitchenTicket;
use App\Models\OnlineOrder;
use App\Models\Party;
use App\Models\Product;
use App\Models\RestaurantOrder;
use App\Models\Shipment;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\WorkOrder;
use App\Notifications\StaffUpdate;
use App\Support\PublicHost;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Webhooks الصادرة (TAS-3371، المرحلة 3). تغيّر النماذج يُسجَّل حدثًا بعد حفظ المعاملة (afterCommit، وحدث واحد لكل كائن في المعاملة)،
 * ثم يُرسل إلى كل نقطة استقبال مشتركة فيه بطلب POST موقّع: ‎Lfeen-Signature: t=<unix>,v1=HMAC-SHA256(secret, "t.body")‎.
 * النجاح رد 2xx خلال 10 ثوانٍ، وإلا تُعاد المحاولة حتى 8 مرات خلال نحو يوم (webhooks:retry كل دقيقة)،
 * وتتوقف النقطة تلقائيًا بعد فشل متواصل 3 أيام ويُنبَّه مالكو المنشأة. لا يُسجَّل حدث لمنشأة بلا نقطة مشتركة فيه.
 */
class Webhooks
{
    /** الحدث => [التسمية، المجموعة] */
    public const EVENTS = [
        'product.created' => ['إضافة منتج', 'products'],
        'product.updated' => ['تعديل منتج', 'products'],
        'product.deleted' => ['حذف منتج', 'products'],
        'stock.changed' => ['تغيّر رصيد صنف', 'inventory'],
        'customer.created' => ['إضافة عميل', 'customers'],
        'customer.updated' => ['تعديل عميل أو رصيده', 'customers'],
        'invoice.created' => ['إصدار فاتورة أو مردود', 'sales'],
        'order.created' => ['طلب إلكتروني جديد', 'orders'],
        'order.updated' => ['تغيّر حالة طلب', 'orders'],
        'booking.created' => ['حجز جديد', 'bookings'],
        'booking.updated' => ['تغيّر حالة حجز أو موعده', 'bookings'],
        'work_order.created' => ['أمر عمل جديد', 'work_orders'],
        'work_order.updated' => ['تغيّر حالة أمر عمل', 'work_orders'],
        'shipment.created' => ['شحنة جديدة', 'shipments'],
        'shipment.updated' => ['تغيّر حالة شحنة', 'shipments'],
        'restaurant_order.created' => ['طلب مطعم جديد', 'restaurant'],
        'restaurant_order.updated' => ['تغيّر حالة طلب مطعم', 'restaurant'],
        'kitchen_ticket.created' => ['تذكرة مطبخ جديدة', 'restaurant'],
        'kitchen_ticket.updated' => ['تغيّر حالة تذكرة مطبخ', 'restaurant'],
    ];

    public const GROUPS = ['products' => 'المنتجات', 'inventory' => 'المخزون', 'customers' => 'العملاء', 'sales' => 'الفواتير', 'orders' => 'الطلبات الإلكترونية',
        'bookings' => 'الحجوزات', 'work_orders' => 'أوامر العمل', 'shipments' => 'الشحنات', 'restaurant' => 'المطعم'];

    /** الدقائق قبل كل إعادة محاولة: 8 محاولات خلال نحو 28 ساعة */
    public const BACKOFF = [1, 5, 30, 120, 300, 600, 600];

    public const MAX_ATTEMPTS = 8;

    public const DISABLE_AFTER_DAYS = 3;

    public const TIMEOUT = 10;

    /** المنشآت التي لها نقطة فعّالة => أحداثها (يُحمَّل مرة لكل طلب) */
    private ?array $subs = null;

    /** "منشأة|حدث|كائن" => [منشأة، حدث، بانٍ] بانتظار حفظ المعاملة */
    private array $pending = [];

    /** يسجّل مستمعي النماذج (من AppServiceProvider) */
    public static function listen(): void
    {
        $guard = fn (Closure $fn) => function ($m) use ($fn) {
            try {
                $fn($m);
            } catch (Throwable $e) {
                report($e); // لا تُفشل العملية الأصلية بسبب Webhooks
            }
        };

        Product::saved($guard(function (Product $p) {
            $changed = array_diff(array_keys($p->getChanges()), ['updated_at']);
            if ($p->wasRecentlyCreated || $changed) {
                self::emit($p->establishment_id, $p->wasRecentlyCreated ? 'product.created' : 'product.updated', $p->id,
                    fn (Establishment $est) => ($m = Product::withTrashed()->find($p->id)) ? ['object' => (new Catalog($est))->product($m)] : null);
            }
        }));
        Product::deleted($guard(function (Product $p) {
            $obj = ['id' => $p->public_id, 'object' => 'product', 'sku' => $p->sku, 'deleted' => true];
            self::emit($p->establishment_id, 'product.deleted', $p->id, fn () => ['object' => $obj]);
        }));
        StockMovement::created($guard(function (StockMovement $m) {
            if (app(self::class)->anyActive()) {
                $estId = Product::withTrashed()->whereKey($m->product_id)->value('establishment_id');
                self::emit($estId, 'stock.changed', $m->product_id,
                    fn (Establishment $est) => ($p = Product::withTrashed()->find($m->product_id)) ? ['object' => (new Inventory($est))->stock($p)] : null);
            }
        }));
        Party::saved($guard(function (Party $p) {
            $changed = array_diff(array_keys($p->getChanges()), ['updated_at']);
            if ($p->is_customer && ($p->wasRecentlyCreated || $changed)) {
                self::emit($p->establishment_id, $p->wasRecentlyCreated || $p->wasChanged('is_customer') ? 'customer.created' : 'customer.updated', $p->id,
                    fn (Establishment $est) => ($m = Party::find($p->id)) ? ['object' => (new Customers($est))->present($m)] : null);
            }
        }));
        Invoice::saved($guard(function (Invoice $i) {
            if ($i->status !== 'draft' && ($i->wasRecentlyCreated || ($i->wasChanged('status') && $i->getRawOriginal('status') === 'draft'))) {
                self::emit($i->establishment_id, 'invoice.created', $i->id,
                    fn (Establishment $est) => ($m = Invoice::find($i->id)) ? ['object' => (new Sales($est))->invoice($m)] : null);
            }
        }));
        OnlineOrder::saved($guard(function (OnlineOrder $o) {
            if (in_array($o->status, OnlineOrder::UNPAID, true)) {
                return;
            }
            $before = $o->wasRecentlyCreated ? null : $o->getRawOriginal('status');
            $build = fn (array $extra = []) => fn (Establishment $est) => ($m = OnlineOrder::find($o->id)) ? ['object' => (new Sales($est))->order($m)] + $extra : null;
            if ($o->wasRecentlyCreated || in_array($before, OnlineOrder::UNPAID, true)) {
                self::emit($o->establishment_id, 'order.created', $o->id, $build());
            } elseif ($o->wasChanged('status')) {
                self::emit($o->establishment_id, 'order.updated', $o->id, $build(['previous_attributes' => ['status' => $before]]));
            }
        }));
        // المرحلة 4: الحجوزات وأوامر العمل والشحنات والمطعم — الإنشاء وتغيّر الحالة (ومعه previous_attributes)
        $status = function (string $class, string $prefix, Closure $present, array $watch = []) use ($guard) {
            $class::saved($guard(function ($m) use ($prefix, $present, $watch, $class) {
                $changed = array_values(array_filter(['status', ...$watch], fn ($c) => $m->wasChanged($c)));
                if (! $m->wasRecentlyCreated && ! $changed) {
                    return;
                }
                $prev = $m->wasRecentlyCreated ? [] : collect($changed)->mapWithKeys(fn ($c) => [$c => $m->getRawOriginal($c)])->all();
                $prev = collect($prev)->map(fn ($v, $c) => $v && str_ends_with($c, '_at') ? Carbon::parse($v, config('app.timezone'))->toIso8601ZuluString() : $v)->all();
                self::emit($m->establishment_id, $prefix.($m->wasRecentlyCreated ? '.created' : '.updated'), $m->id,
                    fn (Establishment $est) => ($fresh = $class::find($m->id)) ? ['object' => $present($est, $fresh)] + ($prev ? ['previous_attributes' => $prev] : []) : null);
            }));
        };
        $status(Appointment::class, 'booking', fn ($est, $m) => (new Appointments($est))->present($m), ['starts_at']);
        $status(WorkOrder::class, 'work_order', fn ($est, $m) => (new WorkOrders($est))->present($m));
        $status(Shipment::class, 'shipment', fn ($est, $m) => (new Shipping($est))->present($m, true));
        $status(RestaurantOrder::class, 'restaurant_order', fn ($est, $m) => (new Restaurant($est))->order($m));
        $status(KitchenTicket::class, 'kitchen_ticket', fn ($est, $m) => (new Restaurant($est))->ticket($m));
    }

    /** بيانات نقطة الاستقبال من الإعدادات أو الواجهة البرمجية: رابط https عام، وحدث واحد على الأقل (* = كلها) */
    public static function endpointData(array $in, bool $partial = false): array
    {
        $req = $partial ? 'sometimes' : 'required';
        $d = Validator::make($in, [
            'url' => [$req, 'url', 'max:500'],
            'description' => ['nullable', 'string', 'max:150'],
            'events' => [$partial ? 'sometimes' : 'nullable', 'array'], 'events.*' => [Rule::in(['*', ...array_keys(self::EVENTS)])],
        ])->validate();
        // مجموعة مربعات اختيار: لا علامة required في الواجهة، فالحد الأدنى يُفحص هنا
        if ((! $partial || array_key_exists('events', $d)) && empty($d['events'])) {
            throw ValidationException::withMessages(['events' => __('اختر حدثًا واحدًا على الأقل.')]);
        }
        if (isset($d['url'])) {
            $parts = parse_url($d['url']);
            if (($parts['scheme'] ?? '') !== 'https' && ! app()->environment(['local', 'testing'])) {
                throw ValidationException::withMessages(['url' => __('رابط الاستقبال يجب أن يبدأ بـ https://')]);
            }
            if (! PublicHost::allows($parts['host'] ?? null)) {
                throw ValidationException::withMessages(['url' => __('رابط الاستقبال يجب أن يكون عنوانًا عامًا على الإنترنت.')]);
            }
        }
        if (isset($d['events'])) {
            $d['events'] = in_array('*', $d['events'], true) ? ['*'] : array_values(array_unique($d['events']));
        }

        return array_intersect_key($d, array_flip(['url', 'description', 'events']));
    }

    /** نقطة الاستقبال في الواجهة البرمجية (السرّ لا يُرجع إلا عند الإنشاء) */
    public static function present(ApiWebhook $h): array
    {
        return ['id' => $h->public_id, 'object' => 'webhook_endpoint', 'url' => $h->url, 'description' => $h->description, 'events' => $h->events,
            'status' => $h->is_active ? 'enabled' : 'disabled', 'disabled_reason' => $h->disabled_reason,
            'failing_since' => $h->failing_since?->toIso8601ZuluString(), 'created_at' => $h->created_at?->toIso8601ZuluString()];
    }

    /** حدث لكائن: يُبنى بعد حفظ المعاملة، والتكرار في المعاملة نفسها حدث واحد بآخر حالة */
    public static function emit(?int $estId, string $type, int|string $key, Closure $build): void
    {
        $self = app(self::class);
        if (! $estId || ! $self->subscribed($estId, $type)) {
            return;
        }
        $k = $estId.'|'.$type.'|'.$key;
        // التعديل التالي للإنشاء في المعاملة نفسها جزء منه
        if (str_ends_with($type, '.updated') && isset($self->pending[$estId.'|'.substr($type, 0, -8).'.created|'.$key])) {
            return;
        }
        $self->pending[$k] = [$estId, $type, $build];
        DB::afterCommit(fn () => $self->flush($k));
    }

    private function flush(string $k): void
    {
        if (! isset($this->pending[$k])) {
            return;
        }
        [$estId, $type, $build] = $this->pending[$k];
        unset($this->pending[$k]);
        try {
            $est = Establishment::find($estId);
            $data = $est ? $build($est) : null;
            if ($data !== null) {
                $this->record($est, $type, $data);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    public function anyActive(): bool
    {
        return (bool) $this->subscriptions();
    }

    private function subscriptions(): array
    {
        return $this->subs ??= ApiWebhook::query()->where('is_active', true)->get(['establishment_id', 'events'])
            ->groupBy('establishment_id')->map(fn ($g) => $g->pluck('events')->flatten()->unique()->values()->all())->all();
    }

    public function subscribed(int $estId, string $type): bool
    {
        $events = $this->subscriptions()[$estId] ?? [];

        return in_array('*', $events, true) || in_array($type, $events, true);
    }

    /** بعد إضافة نقطة أو تعديلها */
    public static function forget(): void
    {
        app(self::class)->subs = null;
    }

    /** يحفظ الحدث وينشئ إرسالًا لكل نقطة فعّالة مشتركة فيه */
    public function record(Establishment $est, string $type, array $data, ?ApiWebhook $only = null): ApiEvent
    {
        $event = ApiEvent::create(['establishment_id' => $est->id, 'type' => $type, 'data' => $data, 'created_at' => now()]);
        $hooks = $only ? collect([$only]) : ApiWebhook::query()->where('establishment_id', $est->id)->where('is_active', true)->get()->filter->listensTo($type);
        foreach ($hooks as $hook) {
            $d = $event->deliveries()->create(['api_webhook_id' => $hook->id, 'next_attempt_at' => now(), 'manual' => (bool) $only]);
            $only ? $this->deliver($d) : DeliverWebhook::dispatch($d->id);
        }

        return $event;
    }

    /** حدث ping تجريبي إلى نقطة واحدة، يُرسل فورًا */
    public function ping(ApiWebhook $hook): ApiWebhookDelivery
    {
        $event = $this->record($hook->establishment, 'ping', ['object' => ['id' => $hook->public_id, 'object' => 'webhook_endpoint', 'url' => $hook->url]], $hook);

        return $event->deliveries()->latest('id')->first();
    }

    /** إعادة إرسال يدوية: محاولة واحدة جديدة فورًا، حتى للنقطة الموقوفة */
    public function resend(ApiWebhookDelivery $d): ApiWebhookDelivery
    {
        $new = $d->event->deliveries()->create(['api_webhook_id' => $d->api_webhook_id, 'next_attempt_at' => now(), 'manual' => true]);
        $this->deliver($new);

        return $new->refresh();
    }

    public static function signature(string $secret, int $t, string $body): string
    {
        return 't='.$t.',v1='.hash_hmac('sha256', $t.'.'.$body, $secret);
    }

    public function deliver(ApiWebhookDelivery $d): void
    {
        $hook = $d->webhook;
        $event = $d->event;
        if (! $hook || ! $event || $d->status !== 'pending') {
            return;
        }
        if (! $hook->is_active && ! $d->manual) {
            $d->update(['status' => 'failed', 'next_attempt_at' => null, 'error' => 'endpoint_disabled']);

            return;
        }
        $body = json_encode($event->payload(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $t = now()->getTimestamp();
        $started = microtime(true);
        $status = $response = $error = null;
        try {
            if (! PublicHost::allows(parse_url($hook->url, PHP_URL_HOST))) {
                throw new RuntimeException('blocked_host');
            }
            $r = Http::timeout(self::TIMEOUT)->connectTimeout(5)->withoutRedirecting()
                ->withHeaders(['User-Agent' => 'LFEEN-Webhooks/1.0', 'Lfeen-Event' => $event->type, 'Lfeen-Event-Id' => $event->public_id,
                    'Lfeen-Delivery' => $d->public_id, 'Lfeen-Signature' => self::signature($hook->secret, $t, $body)])
                ->withBody($body, 'application/json')->post($hook->url);
            $status = $r->status();
            $response = Str::limit($r->body(), 1000, '');
            $error = $r->successful() ? null : 'http_'.$status;
        } catch (Throwable $e) {
            $error = Str::limit($e->getMessage(), 250, '');
        }

        $attempts = $d->attempts + 1;
        $final = $error === null || $d->manual || $attempts >= self::MAX_ATTEMPTS;
        $d->update(['attempts' => $attempts, 'status' => $error === null ? 'succeeded' : ($final ? 'failed' : 'pending'),
            'next_attempt_at' => $final ? null : now()->addMinutes(self::BACKOFF[$attempts - 1]),
            'response_status' => $status, 'response_body' => $response, 'error' => $error, 'duration_ms' => (int) round((microtime(true) - $started) * 1000)]);

        $error === null ? $this->healthy($hook) : $this->failing($hook);
    }

    private function healthy(ApiWebhook $hook): void
    {
        if ($hook->failing_since) {
            $hook->update(['failing_since' => null]);
        }
    }

    /** فشل متواصل 3 أيام يوقف النقطة ويلغي إرسالاتها المعلقة وينبّه المالكين */
    private function failing(ApiWebhook $hook): void
    {
        $hook->failing_since ??= now();
        if ($hook->is_active && $hook->failing_since->lte(now()->subDays(self::DISABLE_AFTER_DAYS))) {
            $hook->fill(['is_active' => false, 'disabled_reason' => 'failing'])->save();
            $hook->deliveries()->where('status', 'pending')->update(['status' => 'failed', 'next_attempt_at' => null, 'error' => 'endpoint_disabled']);
            self::forget();
            User::query()->where('establishment_id', $hook->establishment_id)->where('role', 'owner')->where('is_active', true)->get()
                ->each(fn ($u) => StaffUpdate::send($u, null, new StaffUpdate('webhook_disabled', __('أُوقفت نقطة استقبال Webhooks'),
                    __('تعذّر الإرسال إلى :url منذ :days أيام، فأُوقفت. أصلح الخادم المستقبِل ثم فعّلها من «الواجهة البرمجية».', ['url' => $hook->url, 'days' => self::DISABLE_AFTER_DAYS]),
                    'api_webhook', $hook->id, 'bad')));

            return;
        }
        $hook->isDirty() && $hook->save();
    }

    /** الإرسالات المستحقة (webhooks:retry كل دقيقة)، ومنها ما لم يلتقطه الطابور خلال 5 دقائق */
    public function retryDue(int $limit = 200): int
    {
        $rows = ApiWebhookDelivery::query()->where('status', 'pending')
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('attempts', '>', 0)->where('next_attempt_at', '<=', now()))
                ->orWhere(fn ($w) => $w->where('attempts', 0)->where('next_attempt_at', '<=', now()->subMinutes(5))))
            ->orderBy('id')->limit($limit)->get();
        $rows->each(fn ($d) => $this->deliver($d));

        return $rows->count();
    }
}
