<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\MenuOrderChange;
use App\Models\OnlinePayment;
use App\Models\PayRequest;
use App\Models\TableRequest;
use App\Models\User;
use App\Support\MenuReceipt;
use App\Support\StoreDomain;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * تعديل الطلبات المجدولة من المنيو (TAS-3403).
 * التاجر يقترح تعديلًا (الموعد، أو الأصناف والكميات، أو الملاحظة) بسبب، فيقبله العميل أو يرفضه، والرفض يلغي الطلب ويرد المدفوع.
 * والعميل يطلب تعديلًا إن سمح الفرع وقبل المهلة، فيقبله التاجر أو يرفضه، ويبقى الطلب الأصلي قائمًا حتى القرار.
 * القبول يطبّق التعديل: الفرق السالب يُرد إلى وسيلة الدفع نفسها، والموجب على طلب مدفوع يُحصّل برابط دفع ثم يُطبّق.
 * طريقة الاستلام لا تُعدَّل هنا (تغيّر المنطقة والرسوم ووسائل الدفع): يُلغى الطلب ويُطلب من جديد.
 */
class MenuOrderChanges
{
    /** مهلة العميل للرد على عرض التاجر (بالساعات)، ولا تتجاوز موعد إرسال الطلب إلى المطبخ */
    public const REPLY_HOURS = 2;

    /** دقائق رابط دفع الفرق */
    public const PAY_MINUTES = 30;

    public function __construct(private readonly TableRequests $requests, private readonly RestaurantOrders $orders) {}

    /** إعداد الفرع: هل يعدّل العميل طلبه المجدول، وحتى كم دقيقة قبل الموعد */
    public static function settings(Branch $branch): array
    {
        $s = (array) (($branch->menu_ordering ?? [])['changes'] ?? []);

        return ['customer' => (bool) ($s['customer'] ?? false), 'until' => max(0, min(1440, (int) ($s['until'] ?? 60)))];
    }

    /** موعد الطلب المجدول بتوقيت الخادم، أو null */
    public static function at(TableRequest $req): ?Carbon
    {
        $at = ((array) $req->contact)['at'] ?? null;

        return $at ? Carbon::createFromFormat('Y-m-d H:i', $at, config('app.display_timezone'))->tz(config('app.timezone')) : null;
    }

    /** وقت إرسال الطلب إلى المطبخ (الموعد ناقص مدة التحضير): بعده لا يُعدَّل */
    public static function releaseAt(TableRequest $req): ?Carbon
    {
        if (! $at = self::at($req)) {
            return null;
        }
        $order = $req->restaurant_order_id ? $req->restaurantOrder : null;

        return $order?->release_at ?? $at->copy()->subMinutes(MenuOrdering::settings($req->branch)[$req->service]['minutes'] ?? 0);
    }

    /** لماذا لا يُعدَّل الطلب الآن، أو null إن كان قابلًا للتعديل */
    public static function blocker(TableRequest $req): ?string
    {
        if ($req->kind !== 'order' || ! $req->service || ! self::at($req)) {
            return __('التعديل متاح للطلبات المجدولة فقط.');
        }
        if ($req->status === 'accepted') {
            $order = $req->restaurantOrder;
            if (! $order || $order->status !== 'open' || ! $order->held) {
                return __('وصل الطلب إلى المطبخ، فلا يُعدَّل.');
            }
        } elseif ($req->status !== 'pending') {
            return __('لم يعد هذا الطلب قابلًا للتعديل.');
        }
        if (self::releaseAt($req)->lte(now())) {
            return __('حان وقت تحضير الطلب، فلا يُعدَّل.');
        }

        return null;
    }

    /** آخر وقت يطلب فيه العميل تعديلًا، أو null إن لم يسمح الفرع */
    public static function customerUntil(TableRequest $req): ?Carbon
    {
        $s = self::settings($req->branch);
        if (! $s['customer'] || ! $at = self::at($req)) {
            return null;
        }

        return Carbon::instance(min($at->copy()->subMinutes($s['until']), self::releaseAt($req)));
    }

    public static function canCustomerPropose(TableRequest $req): bool
    {
        return ! self::blocker($req) && ($u = self::customerUntil($req)) && $u->isFuture() && ! self::open($req);
    }

    /** العرض المفتوح على الطلب (واحد فقط في كل وقت) */
    public static function open(TableRequest $req): ?MenuOrderChange
    {
        return MenuOrderChange::where('table_request_id', $req->id)->whereIn('status', MenuOrderChange::OPEN)->latest('id')->first();
    }

    /** نسخة الطلب الحالية للمقارنة */
    public static function snapshot(TableRequest $req): array
    {
        $c = (array) $req->contact;

        return ['items' => $req->items ?? [], 'total' => (float) $req->total, 'fee' => (float) ($c['fee'] ?? 0), 'at' => $c['at'] ?? null, 'time' => $c['time'] ?? null, 'notes' => $req->notes];
    }

    /**
     * عرض تعديل جديد. $data: items (product_id، quantity، modifiers، note)، وat اختياري من المواعيد المتاحة، وnotes، وreason.
     *
     * @param  'merchant'|'customer'  $by
     */
    public function propose(TableRequest $req, string $by, array $data, ?User $user = null): MenuOrderChange
    {
        return DB::transaction(function () use ($req, $by, $data, $user) {
            $req = TableRequest::with('branch.establishment', 'restaurantOrder')->lockForUpdate()->findOrFail($req->id);
            if ($why = self::blocker($req)) {
                throw ValidationException::withMessages(['change' => $why]);
            }
            if (self::open($req)) {
                throw ValidationException::withMessages(['change' => __('على الطلب تعديل بانتظار القرار. انتظر الرد أو اسحبه أولًا.')]);
            }
            if ($by === 'customer' && ! (($u = self::customerUntil($req)) && $u->isFuture())) {
                throw ValidationException::withMessages(['change' => __('انتهت مهلة تعديل الطلب. تواصل مع المطعم.')]);
            }
            $before = self::snapshot($req);
            [$items, $total] = $this->requests->lines($req->branch, $data['items']);
            $after = ['items' => $items, 'total' => round($total + $before['fee'], 2), 'fee' => $before['fee'], 'at' => $before['at'], 'time' => $before['time'],
                'notes' => array_key_exists('notes', $data) ? (trim((string) $data['notes']) ?: null) : $before['notes']];
            if (! empty($data['at']) && $data['at'] !== $before['at']) {
                if (! MenuOrdering::slotOk($req->branch, $req->service, $data['at'])) {
                    throw ValidationException::withMessages(['at' => __('الموعد غير متاح. اختر موعدًا آخر من القائمة.')]);
                }
                $t = Carbon::createFromFormat('Y-m-d H:i', $data['at'], config('app.display_timezone'));
                $after['at'] = $data['at'];
                $after['time'] = MenuOrdering::dayLabel($t, now()->tz(config('app.display_timezone'))).' '.$t->format('H:i');
            }
            if (self::same($before, $after)) {
                throw ValidationException::withMessages(['change' => __('لم يتغير شيء في الطلب.')]);
            }
            $release = self::releaseAt($req);
            $change = MenuOrderChange::create([
                'establishment_id' => $req->establishment_id, 'table_request_id' => $req->id, 'proposed_by' => $by, 'status' => 'pending', 'user_id' => $by === 'merchant' ? $user?->id : null,
                'reason' => Str::limit(trim((string) ($data['reason'] ?? '')), 300, '') ?: null, 'before' => $before, 'after' => $after,
                'diff' => round($after['total'] - $before['total'], 2),
                'expires_at' => $by === 'merchant' ? Carbon::instance(min($release, now()->addHours(self::REPLY_HOURS))) : $release,
            ]);
            $ref = MenuReceipt::ref($req);
            if ($by === 'customer') {
                DB::afterCommit(fn () => $this->requests->announce($req, __('طلب تعديل على الطلب المجدول :ref', ['ref' => $ref]), self::summary($change)));
            }

            return $change;
        });
    }

    /**
     * قبول العرض من الطرف الآخر. يُرجع رابط دفع الفرق إن احتاج الطلب المدفوع إلى مبلغ إضافي، وإلا null بعد تطبيق التعديل.
     *
     * @param  'merchant'|'customer'  $by
     */
    public function accept(MenuOrderChange $change, string $by, ?User $user = null): ?string
    {
        return DB::transaction(function () use ($change, $by, $user) {
            [$change, $req] = $this->lockOpen($change, $by, 'pending');
            if ($why = self::blocker($req)) {
                throw ValidationException::withMessages(['change' => $why]);
            }
            $paid = MenuPayments::payment($req) !== null;
            if ($paid && (float) $change->diff > 0.004) {
                // الطلب مدفوع والتعديل يزيده: يُحصّل الفرق برابط دفع، ويُطبّق عند الدفع
                $pay = $this->payLink($req, $change);
                $change->update(['status' => 'awaiting_payment', 'pay_request_id' => $pay->id, 'decided_at' => now(), 'decided_by' => $by === 'merchant' ? $user?->id : null,
                    'expires_at' => Carbon::instance(min(self::releaseAt($req), now()->addMinutes(self::PAY_MINUTES)))]);

                return StoreDomain::route('store.lfeen', $pay->token);
            }
            $this->apply($change, $req, $by === 'merchant' ? $user : null);

            return null;
        });
    }

    /**
     * رفض العرض: عرض التاجر إذا رفضه العميل يُلغى الطلب كله ويُرد المدفوع إلى الوسيلة نفسها،
     * وطلب العميل إذا رفضه التاجر يبقى الطلب الأصلي كما هو.
     *
     * @param  'merchant'|'customer'  $by
     */
    public function reject(MenuOrderChange $change, string $by, ?User $user = null, ?string $reason = null): void
    {
        DB::transaction(function () use ($change, $by, $user, $reason) {
            [$change, $req] = $this->lockOpen($change, $by, 'pending');
            $change->update(['status' => 'rejected', 'decided_at' => now(), 'decided_by' => $by === 'merchant' ? $user?->id : null]
                + ($reason ? ['reason' => Str::limit(trim(($change->reason ? $change->reason.' — ' : '').$reason), 300, '')] : []));
            if ($change->proposed_by !== 'merchant') {
                return;
            }
            $label = __('رفض العميل تعديل الطلب المجدول :ref', ['ref' => MenuReceipt::ref($req)]);
            if ($req->status === 'accepted' && $req->restaurantOrder) {
                $this->orders->cancel($req->restaurantOrder, null); // يرد المدفوع إلى الوسيلة نفسها (TAS-3398)
            } else {
                $req->update(['status' => 'rejected', 'handled_at' => now()]);
                app(MenuPayments::class)->refund($req, $label);
            }
            DB::afterCommit(fn () => $this->requests->announce($req, $label, __('أُلغي الطلب وأُعيد المبلغ المدفوع إن وُجد.')));
        });
    }

    /** صاحب العرض يسحبه قبل القرار (أو قبل دفع الفرق) */
    public function cancel(MenuOrderChange $change, string $by): void
    {
        DB::transaction(function () use ($change, $by) {
            $change = MenuOrderChange::lockForUpdate()->findOrFail($change->id);
            if ($change->proposed_by !== $by || ! $change->isOpen()) {
                throw ValidationException::withMessages(['change' => __('لم يعد هذا التعديل بانتظار القرار.')]);
            }
            $this->closePay($change);
            $change->update(['status' => 'cancelled', 'decided_at' => now()]);
        });
    }

    /** العروض التي انتهت مهلتها: تُغلق ويبقى الطلب الأصلي (الأمر restaurant:release-scheduled قبل إرسال المجدول) */
    public function expire(): int
    {
        $n = 0;
        MenuOrderChange::whereIn('status', MenuOrderChange::OPEN)->where('expires_at', '<=', now())->orderBy('id')->limit(200)->get()
            ->each(function (MenuOrderChange $c) use (&$n) {
                DB::transaction(function () use ($c, &$n) {
                    $c = MenuOrderChange::lockForUpdate()->find($c->id);
                    if ($c && $c->isOpen() && $c->expires_at->lte(now())) {
                        $this->closePay($c);
                        $c->update(['status' => 'expired']);
                        $n++;
                    }
                });
            });

        return $n;
    }

    /**
     * دفعة مؤكدة على رابط فرق التعديل (من PosPayLinks::settle داخل معاملته): يُطبّق التعديل.
     * false = لم يعد ينتظر الدفع (سُحب، أو انتهت مهلته، أو وصل الطلب المطبخ)، فتُسترد الدفعة.
     */
    public function paid(PayRequest $pay, OnlinePayment $p): bool
    {
        $change = MenuOrderChange::where('pay_request_id', $pay->id)->lockForUpdate()->first();
        $req = $change ? TableRequest::with('branch.establishment', 'restaurantOrder')->lockForUpdate()->find($change->table_request_id) : null;
        if (! $change || ! $req || $change->status !== 'awaiting_payment' || $pay->status !== 'open' || abs((float) $p->amount - (float) $change->diff) > 0.005 || self::blocker($req)) {
            return false;
        }
        $pay->update(['status' => 'paid', 'paid_at' => now()]);
        $this->apply($change, $req, null);

        return true;
    }

    /** رابط دفع الفرق انتهى أو أُلغي قبل الدفع: يبقى العرض حتى مهلته، ويُعاد الزبون إلى إيصاله */
    public static function receiptUrl(PayRequest $pay): ?string
    {
        $change = MenuOrderChange::with('tableRequest.branch')->where('pay_request_id', $pay->id)->first();
        $req = $change?->tableRequest;

        return $req ? StoreDomain::route('branch.menu.receipt', [$req->branch->menuKey(), $req->public_id]) : null;
    }

    /**
     * يطبّق التعديل على طلب المنيو وطلب المطعم المحجوز: الأصناف والإجمالي والموعد والملاحظة، ثم يرد الفرق السالب على المدفوع.
     */
    private function apply(MenuOrderChange $change, TableRequest $req, ?User $user): void
    {
        $a = $change->after;
        $contact = (array) $req->contact;
        $contact['at'] = $a['at'];
        $contact['time'] = $a['time'];
        $req->fill(['items' => $a['items'], 'total' => $a['total'], 'notes' => $a['notes'], 'contact' => $contact])->save();
        if ($req->status === 'accepted' && ($order = $req->restaurantOrder)) {
            $this->orders->reschedule($order, $this->requests->menuOrderData($req));
        }
        $refund = 0.0;
        if ((float) $change->diff < -0.004 && ($p = MenuPayments::payment($req))) {
            $refund = round(min(-(float) $change->diff, StorePayments::refundable($p)), 2);
            $reason = __('تعديل الطلب المجدول :ref', ['ref' => MenuReceipt::ref($req)]);
            DB::afterCommit(fn () => app(StorePayments::class)->refundReturn($p->fresh(), $refund, $reason)
                || Log::warning('Menu order change refund failed', ['change' => $change->id, 'payment' => $p->id]));
        }
        $change->update(['status' => 'accepted', 'decided_at' => $change->decided_at ?? now(), 'refunded' => $refund ?: null]
            + ($change->decided_at ? [] : ['decided_by' => $user?->id]));
        if ($change->proposed_by === 'merchant') {
            DB::afterCommit(fn () => $this->requests->announce($req, __('قبل العميل تعديل الطلب المجدول :ref', ['ref' => MenuReceipt::ref($req)]), self::summary($change)));
        }
    }

    /** رابط دفع الفرق على متجر الفرع (يُعرف بـ purpose=menu_change، ويُطبّق التعديل عند الدفع) */
    private function payLink(TableRequest $req, MenuOrderChange $change): PayRequest
    {
        $orig = PayRequest::findOrFail($req->pay_request_id);
        $diff = (float) $change->diff;

        return PayRequest::create([
            'establishment_id' => $req->establishment_id, 'online_store_id' => $orig->online_store_id, 'table_request_id' => $req->id, 'party_id' => $req->party_id,
            'purpose' => 'menu_change', 'token' => rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='), 'source' => 'customer',
            'sender_name' => $orig->sender_name, 'methods' => $orig->methods, 'phone' => $orig->phone, 'amount' => $diff, 'status' => 'open',
            'expires_at' => now()->addMinutes(self::PAY_MINUTES),
            'sale' => ['reference' => MenuReceipt::ref($req), 'vat' => 0, 'lines' => [[
                'name' => __('فرق تعديل الطلب :ref', ['ref' => MenuReceipt::ref($req)]), 'sku' => 'change', 'quantity' => 1.0, 'price' => $diff, 'line_total' => $diff,
            ]]],
        ]);
    }

    private function closePay(MenuOrderChange $change): void
    {
        if ($change->pay_request_id) {
            PayRequest::whereKey($change->pay_request_id)->where('status', 'open')->update(['status' => 'cancelled', 'cancelled_at' => now()]);
        }
    }

    /**
     * يقفل العرض وطلبه، ويتحقق أن القرار من الطرف الآخر وأن العرض ما زال مفتوحًا في مهلته.
     *
     * @return array{0: MenuOrderChange, 1: TableRequest}
     */
    private function lockOpen(MenuOrderChange $change, string $by, string $status): array
    {
        $change = MenuOrderChange::lockForUpdate()->findOrFail($change->id);
        $req = TableRequest::with('branch.establishment', 'restaurantOrder')->lockForUpdate()->findOrFail($change->table_request_id);
        if ($change->proposed_by === $by) {
            throw ValidationException::withMessages(['change' => __('القرار للطرف الآخر.')]);
        }
        if ($change->status !== $status || $change->expires_at->lte(now())) {
            throw ValidationException::withMessages(['change' => __('لم يعد هذا التعديل بانتظار القرار.')]);
        }

        return [$change, $req];
    }

    private static function same(array $a, array $b): bool
    {
        $key = fn (array $s) => json_encode([array_map(fn ($i) => [$i['product_id'], (float) $i['quantity'], $i['modifiers'] ?? [], $i['note'] ?? null], $s['items']), $s['at'], $s['notes']]);

        return $key($a) === $key($b);
    }

    /** وصف مختصر للفرق: الموعد والأصناف والمبلغ */
    public static function summary(MenuOrderChange $c): string
    {
        $b = $c->before;
        $a = $c->after;
        $parts = [];
        if ($a['at'] !== $b['at']) {
            $parts[] = __('الموعد: :from ← :to', ['from' => self::when($b['at']), 'to' => self::when($a['at'])]);
        }
        $parts[] = implode(__('، '), array_map(fn ($i) => $i['quantity'].' × '.$i['name'], array_slice($a['items'], 0, 4))).(count($a['items']) > 4 ? '…' : '');
        if (abs((float) $c->diff) > 0.004) {
            $parts[] = __('الإجمالي: :from ← :to', ['from' => number_format((float) $b['total'], 2), 'to' => number_format((float) $a['total'], 2)]);
        }

        return implode(' — ', $parts);
    }

    /** التحقق من عرض التعديل: الأصناف كما في طلب المنيو، والموعد، والملاحظة، والسبب (إجباري للتاجر) */
    public static function rules(bool $merchant = false): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:40'], 'items.*.product_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:500'], 'items.*.modifiers' => ['nullable', 'array', 'max:100'], 'items.*.modifiers.*' => ['integer'],
            'items.*.note' => ['nullable', 'string', 'max:120'],
            'at' => ['nullable', 'date_format:Y-m-d H:i'], 'notes' => ['nullable', 'string', 'max:300'],
            'reason' => [$merchant ? 'required' : 'nullable', 'string', 'max:300'],
        ];
    }

    /** نافذة «اقتراح تعديل» في نقطة البيع: الطلب الحالي، وأصناف المنيو، والمواعيد المتاحة، والعرض المفتوح */
    public static function form(TableRequest $req): array
    {
        $items = collect(app(TableRequests::class)->menu($req->branch))->pluck('items')->flatten(1)->reject(fn ($p) => $p['out'] ?? false)
            ->map(fn ($p) => ['id' => $p['id'], 'name' => $p['name'], 'price' => (float) ($p['price'] ?? 0)])->unique('id')->values();

        return [
            'key' => $req->public_id, 'ref' => MenuReceipt::ref($req), 'blocker' => self::blocker($req), 'current' => ['time' => self::when(((array) $req->contact)['at'] ?? null)] + self::snapshot($req),
            'products' => $items, 'slots' => MenuOrdering::slotsWith($req->branch, $req->service, ((array) $req->contact)['at'] ?? null),
            'open' => ($o = self::open($req)) ? self::payload($o) : null, 'paid' => MenuPayments::payment($req) !== null,
        ];
    }

    /** للإيصال: العرض المفتوح، وهل يعدّل العميل الآن، وسجل التعديلات التي قُرّرت (المقبولة والمرفوضة) */
    public static function forReceipt(TableRequest $req, string $token): array
    {
        $open = self::open($req);
        $can = self::canCustomerPropose($req);
        $pay = $open?->status === 'awaiting_payment' && $open->pay_request_id && ($p = PayRequest::find($open->pay_request_id)) && $p->state() === 'open'
            ? StoreDomain::route('store.lfeen', $p->token) : null;
        $tz = config('app.display_timezone');

        return [
            'open' => $open ? self::payload($open) : null, 'can' => $can, 'paid' => MenuPayments::payment($req) !== null, 'pay_url' => $pay,
            'url' => route('branch.menu.change', [$token, $req->public_id], false),
            'until' => $can ? self::customerUntil($req)->tz($tz)->format('H:i') : null,
            'items' => $can ? array_values($req->items ?? []) : [], 'at' => ((array) $req->contact)['at'] ?? null,
            'slots' => $can ? MenuOrdering::slotsWith($req->branch, $req->service, ((array) $req->contact)['at'] ?? null) : [],
            'history' => MenuOrderChange::where('table_request_id', $req->id)->whereIn('status', ['accepted', 'rejected'])->orderBy('id')->get()->map(fn ($c) => self::payload($c))->all(),
        ];
    }

    /** الموعد بلغة الصفحة: «اليوم 15:30» أو «غدًا 09:00» (النص المحفوظ في الطلب بلغة وقت الطلب) */
    public static function when(?string $at): ?string
    {
        if (! $at) {
            return null;
        }
        $tz = config('app.display_timezone');
        $t = Carbon::createFromFormat('Y-m-d H:i', $at, $tz);

        return MenuOrdering::dayLabel($t, now()->tz($tz)).' '.$t->format('H:i');
    }

    /** أُلغي الطلب لأن العميل رفض اقتراح المطعم (reject يلغي الطلب في هذه الحالة وحدها) */
    public static function cancelledByCustomer(TableRequest $req): bool
    {
        return MenuOrderChange::where(['table_request_id' => $req->id, 'proposed_by' => 'merchant', 'status' => 'rejected'])->exists();
    }

    /** للواجهة (نقطة البيع والإيصال) */
    public static function payload(MenuOrderChange $c): array
    {
        return [
            'id' => $c->id, 'by' => $c->proposed_by, 'status' => $c->status, 'status_label' => $c->statusLabel(), 'reason' => $c->reason,
            'before' => $c->before, 'after' => $c->after, 'diff' => (float) $c->diff, 'refunded' => $c->refunded !== null ? (float) $c->refunded : null,
            'summary' => self::summary($c), 'expires_at' => $c->expires_at->toIso8601String(), 'decided_at' => $c->decided_at?->toIso8601String(),
            'created_at' => $c->created_at->toIso8601String(),
        ];
    }
}
