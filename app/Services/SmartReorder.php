<?php

namespace App\Services;

use App\Models\Establishment;
use App\Models\Location;
use App\Models\Party;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\User;
use App\Notifications\StaffUpdate;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * الطلبيات الذكية: يجمع اللي ناقص في كل موقع (المقترح من سرعة البيع وحد الطلب) مع طلبات الشراء الداخلية المعتمدة،
 * ويقسّمها حسب المورد (المفضل للصنف، أو آخر مورد اشترينا منه) ← أمر شراء لكل (مورد، موقع).
 * الكمية بوحدة الشراء الافتراضية، والتكلفة آخر سعر عند نفس المورد (أو تكلفة الصنف).
 * الأصناف اللي عليها مسودة أمر شراء للموقع ما تنقترح مرة ثانية.
 */
class SmartReorder
{
    public const MODES = [
        'off' => 'يدوي — أراجع الصفحة بنفسي',
        'notify' => 'تنبيه يومي بالأصناف التي تحتاج إلى طلب',
        'draft' => 'إنشاء مسودات أوامر الشراء تلقائيًا كل يوم ثم تنبيه',
        'send' => 'إنشاء أوامر الشراء وإرسالها بالبريد تلقائيًا كل يوم للموردين الذين لهم بريد، والباقي مسودات',
    ];

    public function __construct(private readonly PurchaseOrderService $orders, private readonly PurchaseRequestService $requests) {}

    /** @return array{mode:string, target:int} */
    public static function settings(Establishment $est): array
    {
        $s = $est->settings['smart_reorder'] ?? [];

        return ['mode' => isset(self::MODES[$s['mode'] ?? '']) ? $s['mode'] : 'off', 'target' => isset(StockPlanning::TARGETS[(int) ($s['target'] ?? 0)]) ? (int) $s['target'] : 30];
    }

    /**
     * @return array{groups: Collection, drafted: int} groups = [{key, supplier, location, phone, lines, total, request_ids}]،
     *                                                   والمجموعة بدون مورد supplier = null (آخر القائمة).
     */
    public function proposals(int $estId, Collection $locationIds, ?int $target = null): array
    {
        $target ??= self::settings(Establishment::findOrFail($estId))['target'];
        $locationIds = $locationIds->map(fn ($v) => (int) $v)->values();
        $plan = StockPlanning::plan($estId, $locationIds, 30, $target)->keyBy(fn ($r) => $r->location_id.':'.$r->product_id);

        // أصناف في أوامر مفتوحة لكل موقع: المسودة تمنع الاقتراح، والمرسل يغطي الطلب الداخلي اللي انعتمد قبله
        $open = DB::table('purchase_order_items as i')->join('purchase_orders as o', 'o.id', '=', 'i.purchase_order_id')
            ->where('o.establishment_id', $estId)->whereIn('o.location_id', $locationIds)->whereIn('o.status', ['draft', 'sent', 'partial'])
            ->get(['o.location_id', 'i.product_id', 'o.status', 'o.number', 'o.created_at'])->groupBy(fn ($r) => $r->location_id.':'.$r->product_id);

        $need = [];
        foreach ($plan->where('suggested', '>', 0) as $k => $r) {
            $need[$k] = ['location_id' => $r->location_id, 'product_id' => $r->product_id, 'qty' => (float) $r->suggested, 'pr_qty' => 0, 'requests' => [], 'reasons' => array_values(array_filter([self::reason($r), self::seasonReason($r)]))];
        }
        $prs = PurchaseRequest::with('items')->where('establishment_id', $estId)->whereIn('location_id', $locationIds)->where('status', 'approved')->orderBy('id')->get();
        foreach ($prs as $pr) {
            foreach ($pr->items as $i) {
                $k = $pr->location_id.':'.$i->product_id;
                $covered = collect($open[$k] ?? [])->contains(fn ($o) => $o->status !== 'draft' && (string) $o->created_at >= (string) ($pr->reviewed_at ?? $pr->created_at));
                if ($i->finalQuantity() <= 0 || $covered) {
                    continue;
                }
                $need[$k] ??= ['location_id' => $pr->location_id, 'product_id' => $i->product_id, 'qty' => 0, 'pr_qty' => 0, 'requests' => [], 'reasons' => []];
                $need[$k]['pr_qty'] += $i->finalQuantity() * (float) ($i->unit_factor ?: 1);
                $need[$k]['requests'][$pr->id] = $pr->number;
            }
        }
        $drafted = 0;
        foreach ($need as $k => $n) {
            if (collect($open[$k] ?? [])->contains('status', 'draft')) {
                $drafted++;
                unset($need[$k]);
            }
        }
        if (! $need) {
            return ['groups' => collect(), 'drafted' => $drafted];
        }

        // ما تصنعه المنشأة يُنتَج بأمر إنتاج ولا يُطلب من مورّد (TAS-3602)
        $products = Product::with('units')->where('establishment_id', $estId)->where('in_house', false)->whereIn('id', array_column($need, 'product_id'))->get()->keyBy('id');
        $last = $this->lastSuppliers($estId, $products->keys());
        $suppliers = Party::with('branches')->where('establishment_id', $estId)->where('is_supplier', true)
            ->whereIn('id', $products->pluck('preferred_supplier_id')->merge($last)->filter()->unique())->get()->keyBy('id');
        $locations = Location::with('branch')->whereIn('id', $locationIds)->get()->keyBy('id');

        $groups = [];
        foreach ($need as $k => $n) {
            $p = $products[$n['product_id']] ?? null;
            if (! $p) {
                continue;
            }
            $sid = $p->preferred_supplier_id && isset($suppliers[$p->preferred_supplier_id]) ? $p->preferred_supplier_id : (isset($suppliers[$last[$p->id] ?? 0]) ? $last[$p->id] : null);
            $base = max($n['qty'], $n['pr_qty']); // الطلب الداخلي والمقترح لنفس الحاجة — الأكبر يكفي الاثنين
            if ($n['requests']) {
                $n['reasons'][] = 'طلب داخلي '.implode('، ', $n['requests']);
            }
            $unit = $p->units->firstWhere('is_default_purchase', true);
            $factor = $unit ? (float) $unit->factor : 1.0;
            $g = ($sid ?? 0).':'.$n['location_id'];
            $groups[$g] ??= ['key' => $g, 'supplier' => $sid ? $suppliers[$sid] : null, 'location' => $locations[$n['location_id']], 'lines' => [], 'request_ids' => []];
            $groups[$g]['lines'][] = [
                'product_id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'preferred' => (bool) $p->preferred_supplier_id,
                'unit_id' => $unit?->id, 'unit_name' => $unit?->name ?? Product::unitLabel($p->unit), 'factor' => $factor,
                'base_qty' => $base, 'quantity' => (float) ceil(round($base / $factor, 3)),
                'stock' => $plan[$k]->stock ?? null, 'cover' => $plan[$k]->cover ?? null, 'reasons' => $n['reasons'], 'request_ids' => array_keys($n['requests']),
                'base_cost' => (float) $p->cost, 'unit_cost' => $unit && $unit->cost !== null ? (float) $unit->cost : round((float) $p->cost * $factor, 2),
            ];
            $groups[$g]['request_ids'] = array_values(array_unique([...$groups[$g]['request_ids'], ...array_keys($n['requests'])]));
        }

        // آخر سعر عند نفس المورد (للوحدة الأساسية) أدق من متوسط التكلفة
        foreach ($groups as &$g) {
            $costs = $g['supplier'] ? $this->orders->lastCosts($estId, $g['supplier']->id) : [];
            foreach ($g['lines'] as &$l) {
                if (($costs[$l['product_id']]['cost'] ?? null) !== null) {
                    $l['unit_cost'] = round($costs[$l['product_id']]['cost'] * $l['factor'], 2);
                }
                $l['total'] = round($l['quantity'] * $l['unit_cost'], 2);
            }
            unset($l);
            usort($g['lines'], fn ($a, $b) => [$a['cover'] ?? INF, $a['name']] <=> [$b['cover'] ?? INF, $b['name']]);
            $g['total'] = round(array_sum(array_column($g['lines'], 'total')), 2);
            $g['phone'] = $g['supplier'] ? ($g['supplier']->branches->firstWhere('is_default', true)?->phone ?: $g['supplier']->phone) : null;
        }
        unset($g);

        return ['groups' => collect($groups)->sortBy(fn ($g) => [$g['supplier'] ? 0 : 1, -$g['total']])->values(), 'drafted' => $drafted];
    }

    /**
     * أمر شراء مسودة لمجموعة (مورد، موقع). $qty [product_id => الكمية بوحدة الشراء] — الصفر أو الغير موجود في $qty يُستبعد لو $qty مرسل.
     * الطلبات الداخلية تنربط بالأمر لما تكون كل أصنافها انطلبت (في هذا الأمر أو أوامر مفتوحة ثانية).
     */
    public function create(User $user, int $supplierId, int $locationId, ?array $qty = null, string $source = 'smart'): PurchaseOrder
    {
        abort_unless($user->branchIds()->contains(Location::findOrFail($locationId)->branch_id), 403);
        $group = $this->proposals($user->establishment_id, collect([$locationId]))['groups']->first(fn ($g) => $g['supplier']?->id === $supplierId)
            ?? throw ValidationException::withMessages(['smart' => __('لا توجد أصناف مقترحة لهذا المورد في هذا الموقع — ربما طُلبت قبل قليل.')]);
        $items = [];
        foreach ($group['lines'] as $l) {
            $q = $qty === null ? $l['quantity'] : round((float) ($qty[$l['product_id']] ?? 0), 3);
            if ($q > 0) {
                $items[] = ['product_id' => $l['product_id'], 'unit_id' => $l['unit_id'], 'quantity' => $q, 'unit_cost' => $l['unit_cost'],
                    'description' => $l['request_ids'] ? implode(' · ', array_filter($l['reasons'], fn ($r) => str_starts_with($r, 'طلب داخلي'))) : null];
            }
        }
        if (! $items) {
            throw ValidationException::withMessages(['smart' => __('اختر صنفًا واحدًا على الأقل بكمية أكبر من صفر.')]);
        }

        return DB::transaction(fn () => $this->draft($user, $group['supplier'], $locationId, $items, $group['request_ids'], $source));
    }

    /**
     * مراجعة الشراء المقترح ← مسودة لكل (مورد، موقع) في خطوة واحدة.
     * $lines ["<location_id>:<product_id>" => ['qty' => بوحدة الشراء، 'supplier_id' => ?int]] — المستبعد لا يُرسل أو كميته صفر.
     * المورد المرسل يتقدّم على المقترح (للأصناف بلا مورد أو لتغيير المورد)، و$savePreferred يحفظه موردًا مفضلًا للصنف.
     * الصنف الذي لم يعد مقترحًا (طُلب قبل قليل) أو بلا مورد يُتخطّى ويُعدّ في skipped.
     *
     * @return array{orders: Collection<int, PurchaseOrder>, skipped: int}
     */
    public function createDrafts(User $user, array $lines, bool $savePreferred = false, string $source = 'smart'): array
    {
        $estId = $user->establishment_id;
        $allowed = Location::whereIn('branch_id', $user->branchIds())->pluck('id');
        $locIds = collect(array_keys($lines))->map(fn ($k) => (int) explode(':', (string) $k)[0])->unique()->intersect($allowed)->values();
        $proposed = [];
        foreach ($locIds->isEmpty() ? [] : $this->proposals($estId, $locIds)['groups'] as $g) {
            foreach ($g['lines'] as $l) {
                $proposed[$g['location']->id.':'.$l['product_id']] = $l + ['supplier_id' => $g['supplier']?->id];
            }
        }
        $supplierIds = collect($lines)->pluck('supplier_id')->merge(array_column($proposed, 'supplier_id'))->filter()->map(fn ($v) => (int) $v)->unique();
        $suppliers = Party::with('branches')->where('establishment_id', $estId)->where('is_supplier', true)->whereIn('id', $supplierIds)->get()->keyBy('id');

        $groups = [];
        $skipped = 0;
        $prefer = [];
        foreach ($lines as $k => $in) {
            $q = round((float) ($in['qty'] ?? 0), 3);
            if ($q <= 0) {
                continue;
            }
            $l = $proposed[$k] ?? null;
            $sid = (int) ($in['supplier_id'] ?? 0) ?: ($l['supplier_id'] ?? null);
            if (! $l || ! $sid || ! isset($suppliers[$sid])) {
                $skipped++;

                continue;
            }
            if ($savePreferred && $sid !== $l['supplier_id']) {
                $prefer[$l['product_id']] = $sid;
            }
            $loc = (int) explode(':', (string) $k)[0];
            $groups[$sid.':'.$loc] ??= ['supplier' => $suppliers[$sid], 'location_id' => $loc, 'lines' => []];
            $groups[$sid.':'.$loc]['lines'][] = ['line' => $l, 'qty' => $q, 'changed' => $sid !== $l['supplier_id']];
        }
        if (! $groups) {
            throw ValidationException::withMessages(['smart' => $skipped
                ? __('الأصناف المحددة بلا مورد أو طُلبت قبل قليل — اختر المورد ثم أعد المحاولة.')
                : __('اختر صنفًا واحدًا على الأقل بكمية أكبر من صفر.')]);
        }

        $orders = DB::transaction(function () use ($user, $estId, $groups, $prefer, $source) {
            foreach ($prefer as $pid => $sid) {
                Product::whereKey($pid)->where('establishment_id', $estId)->update(['preferred_supplier_id' => $sid]);
            }
            $out = collect();
            foreach ($groups as $g) {
                // المورد المختار يدويًا: آخر سعر عنده إن وُجد، وإلا التكلفة المقترحة
                $costs = collect($g['lines'])->contains('changed', true) ? $this->orders->lastCosts($estId, $g['supplier']->id) : [];
                $items = [];
                $requests = [];
                foreach ($g['lines'] as ['line' => $l, 'qty' => $q, 'changed' => $changed]) {
                    $cost = $changed && ($costs[$l['product_id']]['cost'] ?? null) !== null ? round($costs[$l['product_id']]['cost'] * $l['factor'], 2) : $l['unit_cost'];
                    $items[] = ['product_id' => $l['product_id'], 'unit_id' => $l['unit_id'], 'quantity' => $q, 'unit_cost' => $cost,
                        'description' => $l['request_ids'] ? implode(' · ', array_filter($l['reasons'], fn ($r) => str_starts_with($r, 'طلب داخلي'))) : null];
                    $requests = [...$requests, ...$l['request_ids']];
                }
                $out->push($this->draft($user, $g['supplier'], $g['location_id'], $items, array_values(array_unique($requests)), $source));
            }

            return $out;
        });

        return ['orders' => $orders, 'skipped' => $skipped];
    }

    /** يحفظ المسودة ويربط الطلبات الداخلية التي صارت كل أصنافها في أوامر مفتوحة */
    private function draft(User $user, Party $supplier, int $locationId, array $items, array $requestIds, string $source): PurchaseOrder
    {
        $days = $supplier->payment_terms_days ?? null;
        $po = $this->orders->save(null, [
            'location_id' => $locationId, 'party_id' => $supplier->id, 'items' => $items, 'source' => $source,
            'supplier_branch_id' => $supplier->branches->firstWhere('is_default', true)?->id,
            'payment_terms' => $days ? "آجل {$days} يوم" : null,
            'terms' => $user->establishment->settings['po_terms'] ?? null,
            'notes' => $source === 'auto' ? 'أنشأه النظام من الطلبيات الذكية' : null,
        ], $user);
        $done = $this->fullyOrdered($requestIds, $locationId);
        if ($done) {
            $this->requests->markOrdered($done, $po, $user);
        }

        return $po;
    }

    /** أمر لكل مورد في المواقع المحددة (المجموعة بدون مورد تنتظر تحديد المورد) */
    public function createAll(User $user, Collection $locationIds, string $source = 'smart'): Collection
    {
        $groups = $this->proposals($user->establishment_id, $locationIds)['groups']->filter(fn ($g) => $g['supplier']);

        return $groups->map(fn ($g) => $this->create($user, $g['supplier']->id, $g['location']->id, null, $source))->values();
    }

    /** إرسال للمورد: يصير «مرسل» برابط عام، ويرجّع رابط واتساب جاهز على جوال فرعه الافتراضي (أو جواله) */
    public function send(PurchaseOrder $po): ?string
    {
        $this->orders->send($po);
        $po->loadMissing('supplier', 'branch.establishment');
        $branchPhone = $po->supplier_branch_id ? \App\Models\PartyAddress::where('party_id', $po->party_id)->find($po->supplier_branch_id)?->phone : null;
        $phone = preg_replace('/\D/', '', (string) ($branchPhone ?: $po->supplier->phone));
        if (! $phone) {
            return null;
        }
        $text = "السلام عليكم، مرفق أمر الشراء {$po->number} من {$po->branch->establishment->name}"
            .($po->expected_on ? ' — التسليم المطلوب '.$po->expected_on->toDateString() : '').":\n".\App\Support\StoreDomain::route('purchase-orders.public', $po->public_token);

        return 'https://wa.me/'.preg_replace('/^0/', '966', $phone).'?text='.rawurlencode($text);
    }

    /** يرسل كل أمر لمورد له بريد من بريد فرعه أو المنشأة، ويصير «مرسلًا»؛ والباقي يبقى مسودة. يرجّع عدد المرسل */
    private function mailAll(Collection $orders): int
    {
        $mail = app(\App\Mailbox\MailService::class);
        $sent = 0;
        foreach ($orders as $po) {
            $po->loadMissing('supplier');
            if (! $po->supplier?->email || ! \App\Models\MailAccount::for($po->establishment_id, $po->branch_id)) {
                continue;
            }
            \App\Mailbox\MailService::$paused = true;
            try {
                $this->orders->send($po);
            } finally {
                \App\Mailbox\MailService::$paused = false;
            }
            $mail->sendDocument($po, [], null, true);
            $sent++;
        }

        return $sent;
    }

    /** الجدول اليومي: تنبيه أو مسودات أو إرسال بالبريد حسب إعداد المنشأة. يرجّع [أصناف، موردين، أوامر] */
    public function runDaily(Establishment $est): array
    {
        $s = self::settings($est);
        $owner = User::where('establishment_id', $est->id)->where('role', 'owner')->where('is_active', true)->orderBy('id')->first();
        // منشأة أوقفت إضافة الطلبيات الذكية لا يُرسل لها شيء ولو بقي إعدادها (TAS-3963)
        if ($s['mode'] === 'off' || ! $owner || ! \App\Support\Addons::on($est, 'smart_purchasing')) {
            return [0, 0, 0];
        }
        $locs = Location::whereIn('branch_id', $est->branches()->pluck('id'))->where('is_active', true)->pluck('id');
        $groups = $this->proposals($est->id, $locs, $s['target'])['groups'];
        $items = $groups->sum(fn ($g) => count($g['lines']));
        $suppliers = $groups->filter(fn ($g) => $g['supplier'])->pluck('supplier.id')->unique()->count();
        if (! $items) {
            return [0, 0, 0];
        }
        $orders = in_array($s['mode'], ['draft', 'send'], true) ? $this->createAll($owner, $locs, 'auto') : collect();
        $created = $orders->count();
        $mailed = $s['mode'] === 'send' ? $this->mailAll($orders) : 0;
        $title = match (true) {
            $mailed > 0 => "أُرسل {$mailed} أمر شراء للموردين بالبريد".($created > $mailed ? ' و'.($created - $mailed).' مسودة تحتاج إرسالًا' : ''),
            $created > 0 => "أُنشئت {$created} مسودة أمر شراء من الطلبيات الذكية",
            default => "{$items} صنف يحتاج طلب من {$suppliers} مورد",
        };
        $body = $created ? 'راجعها وأرسلها للموردين بضغطة'.($groups->contains(fn ($g) => ! $g['supplier']) ? ' — وفيه أصناف بدون مورد تحتاج تحديد' : '')
            : 'افتح الطلبيات الذكية وأنشئ أوامر الشراء بضغطة';
        User::where('establishment_id', $est->id)->where('is_active', true)->get()->filter(fn ($u) => $u->can('purchase'))
            ->each(fn ($u) => StaffUpdate::send($u, null, new StaffUpdate('smart_reorder', $title, $body, 'smart_reorder', 0, 'warn')));

        return [$items, $suppliers, $created];
    }

    /** آخر مورد اشترينا منه كل صنف [product_id => party_id] */
    private function lastSuppliers(int $estId, Collection $productIds): array
    {
        $ranked = DB::table('purchase_items')->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->where('purchases.establishment_id', $estId)->where('purchases.kind', 'purchase')->where('purchases.status', '!=', 'cancelled')
            ->whereIn('purchase_items.product_id', $productIds)->where('purchase_items.quantity', '>', 0)
            ->selectRaw('purchase_items.product_id, purchases.party_id, ROW_NUMBER() OVER (PARTITION BY purchase_items.product_id ORDER BY purchases.purchase_date DESC, purchases.id DESC) rn');

        return DB::query()->fromSub($ranked, 'x')->where('rn', 1)->pluck('party_id', 'product_id')->map(fn ($v) => (int) $v)->all();
    }

    /** الطلبات اللي كل أصنافها صارت في أوامر مفتوحة للموقع (بعد حفظ الأمر الحالي) */
    private function fullyOrdered(array $ids, int $locationId): array
    {
        if (! $ids) {
            return [];
        }
        $inOrders = DB::table('purchase_order_items as i')->join('purchase_orders as o', 'o.id', '=', 'i.purchase_order_id')
            ->where('o.location_id', $locationId)->whereIn('o.status', ['draft', 'sent', 'partial'])->distinct()->pluck('i.product_id')->all();

        return PurchaseRequest::with('items')->whereIn('id', $ids)->where('status', 'approved')->get()
            ->filter(fn ($r) => $r->items->every(fn ($i) => $i->finalQuantity() <= 0 || in_array($i->product_id, $inOrders)))->pluck('id')->all();
    }

    /** أثر الموسم على الكمية المقترحة (Seasonality) */
    public static function seasonReason(object $r): ?string
    {
        $f = (float) ($r->season ?? 1);

        return abs($f - 1) < 0.05 ? null : ($f > 1 ? __('موسم قادم: الكمية ×:factor', ['factor' => rtrim(rtrim(number_format($f, 2), '0'), '.')]) : __('ركود قادم: الكمية ×:factor', ['factor' => rtrim(rtrim(number_format($f, 2), '0'), '.')]));
    }

    private static function reason(object $r): string
    {
        $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.');
        if ($r->stock <= 0) {
            return __('نفد من المخزون');
        }
        if ($r->cover !== null && $r->cover < 14) {
            return __('ينفد خلال :days يوم', ['days' => max(1, (int) ceil($r->cover))]);
        }
        if ((float) $r->reorder_level > 0 && $r->stock <= (float) $r->reorder_level) {
            return __('تحت حد الطلب (:level)', ['level' => $qty($r->reorder_level)]);
        }

        return __('يغطي :days يوم فقط', ['days' => $qty($r->cover ?? 0)]);
    }
}
