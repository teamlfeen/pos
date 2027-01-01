<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Category;
use App\Models\DiningTable;
use App\Models\KitchenTicket;
use App\Models\Product;
use App\Models\ProductRelation;
use App\Models\RestaurantOrder;
use App\Models\SoldOutItem;
use App\Models\TableRequest;
use App\Models\User;
use App\Notifications\StaffUpdate;
use App\Support\MenuReceipt;
use App\Support\RichText;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * رمز QR الطاولة: قائمة الطعام العامة، وطلب الضيف منها (لا يصل المطبخ قبل أن يؤكده الكاشير أو النادل)،
 * واستدعاء النادل وطلب الحساب. التأكيد يضيف الأصناف إلى طلب الطاولة المفتوح (أو يفتحه) ويرسل الفرق إلى المطبخ.
 */
class TableRequests
{
    /** أقصى عدد لطلبات الأصناف المعلّقة على الطاولة الواحدة (يمنع الإغراق من رابط مكشوف) */
    public const MAX_PENDING = 3;

    /** حد الطلبات المنتظرة على رمز منطقة الجلوس بلا ترقيم (TAS-3937) */
    public const MAX_PENDING_AREA = 15;

    public function __construct(private readonly RestaurantOrders $orders) {}

    /**
     * ما يتيحه رمز الطاولة (establishments.settings.table_qr): auto = يصل المطبخ مباشرة (الافتراضي)،
     * وconfirm = ينتظر تأكيد الكاشير أو النادل، وmenu = القائمة للعرض فقط.
     */
    public const MODES = ['auto', 'confirm', 'menu'];

    public static function mode(Branch $branch): string
    {
        $m = $branch->establishment->settings['table_qr'] ?? 'auto';

        return in_array($m, self::MODES, true) ? $m : 'confirm'; // «order» القديمة = بتأكيد
    }

    public static function ordering(Branch $branch): bool
    {
        return self::mode($branch) !== 'menu';
    }

    /**
     * أصناف القائمة مجمّعة بترتيب التصنيفات: السعر شامل الضريبة بسعر الفرع، والإضافات بأسعارها، والنافد اليوم معطّل.
     *
     * @return list<array{id: ?int, name: string, items: list<array>}>
     */
    public function menu(Branch $branch, ?array $layout = null): array
    {
        $est = $branch->establishment;
        $out = SoldOutItem::ids($branch->id);
        $incl = (bool) $est->prices_include_vat;
        $products = Product::with('branchPrices', 'taxRate', 'parent:id,name,name_en,description,description_en,image_path,gallery,option_images,variant_options,unavailable_at,back_at', 'modifierGroups', 'brand:id,name')
            ->where(['establishment_id' => $est->id, 'is_active' => true, 'is_sellable' => true])->inChannel('menu')->orderBy('name')->get();
        $cats = Category::query()->where('establishment_id', $est->id)->orderBy('sort')->orderBy('name')->get(['id', 'public_id', 'name', 'name_en', 'image_path', 'icon'])->keyBy('id');
        // الأسماء بلغة القائمة: الإنجليزي إن كُتب، وإلا العربي
        $en = app()->getLocale() === 'en';
        $tr = fn ($m, string $f = 'name') => $en && filled($m->{$f.'_en'}) ? $m->{$f.'_en'} : $m->{$f};
        $gross = fn (float $price, float $vat) => Pricing::line(1, $price, 0, $vat, $incl)['line_total'];
        // اسم الخيار بلغة القائمة (TAS-3404): الحجم باسمه الإنجليزي إن كُتب، وعنوان القسم («الحجم») مترجمًا
        $optLabel = fn (Product $p) => $en && filled($p->variant_en) ? $p->variant_en : $p->variantLabel();

        // «يُطلب معه» (TAS-3125): المكملة من الصنف أو من أصله، والأصل (قالب المتغيرات) يُستبدل بأول متغير له في المنيو
        $firstVariant = $products->whereNotNull('parent_id')->groupBy('parent_id')->map(fn ($v) => $v->first()->id);
        $complements = ProductRelation::where(['establishment_id' => $est->id, 'kind' => 'complement'])
            ->whereIn('product_id', $products->pluck('id')->merge($firstVariant->keys()))->orderBy('sort')->orderBy('id')->get(['product_id', 'related_id'])
            ->groupBy('product_id')->map(fn ($r) => $r->map(fn ($r) => $firstVariant->get($r->related_id, $r->related_id))->unique()->values());
        $rel = fn (Product $p) => $complements->get($p->id, collect())->merge($complements->get($p->parent_id, collect()))
            ->reject(fn ($id) => $id === $p->id || $id === $firstVariant->get($p->parent_id))->unique()->take(6)->values()->all() ?: null;

        $extras = Product::extraCategoryMap($products); // التصنيفات الإضافية (TAS-3751): الصنف في كل أقسامه
        $food = RestaurantOrders::branchOn($branch); // ملصقات هيئة الغذاء للحصة في المطعم فقط، لا لقيم البقالة لكل 100 غ
        $groups = [];
        foreach ($products as $p) {
            $vat = (float) Tax::forSale($p, $est)['vat_rate'];
            $price = $gross($p->salePrice(null, $branch->id), $vat);
            if ($price <= 0) {
                continue;
            }
            $cids = array_values(array_filter($p->allCategoryIds($extras[$p->id] ?? []), fn ($c) => isset($cats[$c]))) ?: [0];
            $na = BackInStock::unavailable($p);
            $item = [
                'id' => $p->id, 'name' => $p->parent_id ? trim(($p->parent ? $tr($p->parent) : '').' — '.$optLabel($p), ' —') : $tr($p),
                'desc' => ($d = RichText::plain($tr($p, 'description'))) !== '' ? mb_substr($d, 0, 240) : null, 'img' => $p->imageUrl(), 'thumb' => $p->thumbUrl(), 'price' => $price, 'out' => $na || in_array($p->id, $out, true),
                // «غير متاح حاليًا» (TAS-3409): يظهر بشارته وموعد عودته و«نبّهني عند الإتاحة»، ولا يُطلب
                'na' => $na ? ['back' => BackInStock::backAt($p)] : null,
                'note' => (bool) $p->menu_note, // صف «إضافة ملاحظة» في نافذة الصنف (TAS-3428)
                ...(($prep = $p->prepInfo()) ? ['prep' => $prep] : []), // قصة طريقة التحضير (TAS-4284)
                'tags' => array_values(array_intersect(array_keys(Product::MENU_TAGS), $p->menu_tags ?? [])), 'cal' => $p->calories,
                // المنيو الإبداعي (TAS-2973): الاسم باللغة الأخرى تحت الاسم، وأيقونة الصنف
                'name2' => $p->parent_id ? null : (($o = $en ? $p->name : $p->name_en) && $o !== $tr($p) ? $o : null), 'icon' => $p->menu_icon,
                // البقالة (TAS-2970): ما كُتب فقط، فتبقى صفحة المطعم خفيفة
                ...array_filter([
                    'gallery' => count($g = $p->galleryUrls()) > 1 ? $g : null, 'video' => $p->videoInfo(), 'size' => $p->sizeLabel(),
                    'allergens' => array_column($p->allergenList(), 'code') ?: null, 'nutrition' => $p->nutritionRows() ?: null,
                    'specs' => Product::localizedSpecs($p->specs) ?: null, 'brand' => $p->brand?->name, 'rel' => $rel($p),
                    // ملصقات هيئة الغذاء (TAS-3958): الكافيين بالملغ، وعلامة الملح المرتفع، ودقائق حرق السعرات
                    'caf' => $food ? $p->caffeineMg() : null, 'salt' => $food && $p->highSalt() ?: null, 'burn' => $food ? Product::burnText($p->calories) : null,
                ]),
                'q' => $p->orderRules(),
                // خيارات الشراء (TAS-3046): المتغير يُجمع تحت أصله في بطاقة واحدة
                ...($p->parent_id ? ['parent' => $p->parent_id, 'opt' => $optLabel($p), 'otitle' => collect((array) $p->parent?->variant_options)->pluck('name')->map(fn ($n) => __((string) $n))->join(' / ') ?: null, 'odesc' => RichText::plain($tr($p, 'variant_desc')) ?: null, 'sort' => (int) $p->variant_sort,
                    'pname' => $p->parent ? $tr($p->parent) : null, 'pdesc' => ($d = $p->parent ? RichText::plain($tr($p->parent, 'description')) : '') !== '' ? mb_substr($d, 0, 240) : null] : []),
                'mods' => $p->modifierGroups->filter(fn ($g) => $g->options->isNotEmpty())->map(fn ($g) => [
                    'id' => $g->id, 'name' => $tr($g), 'min' => (int) $g->min_select, 'max' => $g->max_select ? (int) $g->max_select : null, 'qty' => (bool) $g->allow_qty,
                    'options' => $g->options->reject->isOut()->map(fn ($o) => ['id' => $o->id, 'name' => $tr($o), 'price' => (float) $o->price > 0 ? $gross((float) $o->price, $vat) : 0.0, 'img' => $o->imageUrl(), 'def' => (bool) $o->is_default, 'max' => $o->max_qty])->values()->all(),
                ])->values()->all(),
            ];
            foreach ($cids as $cid) {
                $groups[$cid][] = $item;
            }
        }
        $groups = array_map(self::withOptions(...), $groups);
        $menu = [];
        foreach ($cats as $id => $c) {
            if (isset($groups[$id])) {
                // شكل القسم (TAS-2914): صورة التصنيف، ثم أيقونته، ثم صورة أول صنف فيه
                $menu[] = ['id' => $id, 'name' => $tr($c), 'img' => $c->imageUrl() ?? ($c->icon ? null : collect($groups[$id])->firstWhere('img')['thumb'] ?? null),
                    'icon' => $c->icon ? (string) $c->iconSvg('size-full') : null, 'items' => $groups[$id]];
            }
        }
        if (isset($groups[0])) {
            $menu[] = ['id' => null, 'name' => __('أخرى'), 'img' => collect($groups[0])->firstWhere('img')['thumb'] ?? null, 'items' => $groups[0]];
        }

        // منيو الفرع (TAS-2947): المخفي فيه لا يظهر، والأقسام بترتيبه
        return BranchMenu::apply($menu, $layout ?? BranchMenu::for($branch));
    }

    /**
     * خيارات الشراء (TAS-3046): متغيرات الصنف الواحد («بوكس 10» و«بوكس 20»…) بطاقة واحدة باسم الأصل ووصفه وأقل سعر،
     * وفيها opts: لكل خيار رقم المتغير واسمه ووصفه وسعره ونفاده وقاعدة كميته وإضافاته. الطلب يبقى برقم المتغير نفسه.
     * المتغير الوحيد يبقى صنفًا مستقلًا باسمه الكامل.
     */
    private static function withOptions(array $items): array
    {
        $by = collect($items)->filter(fn ($i) => isset($i['parent']))->groupBy('parent')->filter(fn ($g) => $g->count() > 1);
        $out = [];
        $done = [];
        foreach ($items as $i) {
            $pid = $i['parent'] ?? null;
            if (! $pid || ! $by->has($pid)) {
                $out[] = array_diff_key($i, array_flip(['parent', 'opt', 'odesc', 'sort', 'pname', 'pdesc', 'otitle']));

                continue;
            }
            if (isset($done[$pid])) {
                continue;
            }
            $done[$pid] = true;
            $opts = $by[$pid]->sortBy([['sort', 'asc'], ['price', 'asc']])->values();
            $first = $opts->firstWhere('out', false) ?? $opts->first();
            $prices = $opts->where('out', false)->pluck('price');
            $out[] = array_diff_key([
                'id' => $first['id'], 'name' => $first['pname'] ?? $first['name'], 'desc' => $first['pdesc'],
                'img' => $opts->firstWhere('img')['img'] ?? null, 'thumb' => $opts->firstWhere('img')['thumb'] ?? null,
                'price' => (float) ($prices->min() ?? $opts->min('price')), 'from' => $prices->unique()->count() > 1,
                'out' => $opts->every(fn ($o) => $o['out']),
                'na' => $opts->every(fn ($o) => $o['na']) ? $first['na'] : null,
                'otitle' => $first['otitle'] ?? null, 'opts' => $opts->map(fn ($o) => ['id' => $o['id'], 'name' => $o['opt'], 'desc' => $o['odesc'], 'price' => $o['price'], 'out' => $o['out'], 'na' => (bool) $o['na'], 'q' => $o['q'], 'mods' => $o['mods'], 'img' => $o['img'], 'thumb' => $o['thumb'] ?? $o['img'],
                    // صور الخيار نفسه وفيديوه (null يمحو معرض الخيار الأول عند التبديل)، وما يُطلب معه
                    'gallery' => $o['gallery'] ?? null, 'video' => $o['video'] ?? null, 'rel' => $o['rel'] ?? null])->all(),
            ] + $first, array_flip(['parent', 'opt', 'odesc', 'sort', 'pname', 'pdesc']));
        }

        return $out;
    }

    /** @return list<int> الأكثر طلبًا في الفرع آخر 30 يومًا (فواتير البيع، بلا المرتجعات)؛ أكثر من حد القسم ليبقى العدد بعد النافد */
    public static function popular(Branch $branch, int $limit = 24): array
    {
        return Cache::remember('menu.popular.'.$branch->id, 600, fn () => DB::table('invoice_items')
            ->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->where('invoices.branch_id', $branch->id)->where('invoices.status', 'issued')->whereNull('invoices.original_invoice_id')
            ->where('invoices.issued_at', '>=', now()->subDays(30))
            ->groupBy('invoice_items.product_id')->orderByRaw('SUM(invoice_items.quantity) DESC')->limit($limit)
            ->pluck('invoice_items.product_id')->map(fn ($id) => (int) $id)->all());
    }

    /** طلب أصناف من الضيف: يُتحقق من الأصناف والإضافات والنفاد، ويُحفظ بانتظار التأكيد */
    public function order(DiningTable $table, array $data): TableRequest
    {
        $branch = $table->branch;
        $est = $branch->establishment;
        BranchMenu::assertOpen($branch);
        // المنطقة بلا ترقيم (TAS-3937): زبائن كثيرون على رمز واحد، فحدها أكبر، وكل طلب بمكان كاتبه
        $place = $table->open_seating ? (mb_substr(trim((string) ($data['place'] ?? '')), 0, 50) ?: null) : null;
        if (TableRequest::query()->where(['dining_table_id' => $table->id, 'kind' => 'order', 'status' => 'pending'])->count() >= ($table->open_seating ? self::MAX_PENDING_AREA : self::MAX_PENDING)) {
            throw ValidationException::withMessages(['items' => __('لديك طلبات بانتظار التأكيد. انتظر قليلًا أو اطلب النادل.')]);
        }
        [$items, $total] = $this->lines($branch, $data['items']);
        $req = TableRequest::create([
            'establishment_id' => $est->id, 'branch_id' => $branch->id, 'dining_table_id' => $table->id, 'place' => $place, 'kind' => 'order',
            'items' => $items, 'total' => round($total, 2), 'guests' => $data['guests'] ?? null, 'notes' => trim((string) ($data['notes'] ?? '')) ?: null,
        ]);
        $what = implode(__('، '), array_map(fn ($i) => $i['quantity'].' × '.$i['name'], array_slice($items, 0, 4))).(count($items) > 4 ? '…' : '');
        // الإرسال المباشر: يُضاف إلى طلب الطاولة ويصل المطبخ دون تدخل، على أول صندوق في الفرع
        // الإرسال اليدوي والطباعة الواحدة (TAS-2969): طلب الضيف ينتظر أن يرسله الكاشير حتى مع «يصل المطبخ مباشرة»
        $register = self::mode($branch) === 'auto' && ! RestaurantOrders::cashierSends($branch) ? (CashRegister::forOrders($branch) ?? CashRegister::query()->where('branch_id', $branch->id)->orderBy('id')->first()) : null;
        if ($register) {
            [$order] = $this->accept($req, null, $register);
            $this->notify($req->refresh(), __('«:t» طلبت، ووصل الطلب إلى المطبخ (رقم :n)', ['t' => self::where($req), 'n' => $order->number]), $what);

            return $req;
        }
        $this->notify($req, __('طلب جديد من «:t»', ['t' => self::where($req)]), $what);

        return $req;
    }

    /**
     * أصناف طلب الضيف بعد التحقق: موجودة في القائمة وغير نافدة، والإضافات صحيحة، والسعر شامل الضريبة بسعر الفرع.
     *
     * @return array{0: list<array>, 1: float}
     */
    public function lines(Branch $branch, array $lines): array
    {
        $est = $branch->establishment;
        $products = Product::with('branchPrices', 'taxRate', 'modifierGroups', 'parent:id,unavailable_at,back_at')->where(['establishment_id' => $est->id, 'is_active' => true, 'is_sellable' => true])->inChannel('menu')
            ->whereIn('id', array_column($lines, 'product_id'))->get()->keyBy('id');
        $out = SoldOutItem::ids($branch->id);
        $layout = BranchMenu::for($branch);
        $items = [];
        $total = 0.0;
        foreach ($lines as $l) {
            $p = $products[(int) $l['product_id']] ?? throw ValidationException::withMessages(['items' => __('صنف لم يعد في القائمة. حدّث الصفحة.')]);
            BranchMenu::assertVisible($branch, $p, $layout);
            if (in_array($p->id, $out, true)) {
                throw ValidationException::withMessages(['items' => __('«:name» نفد اليوم. احذفه من السلة.', ['name' => $p->name])]);
            }
            if (BackInStock::unavailable($p)) {
                throw ValidationException::withMessages(['items' => __('«:name» غير متاح حاليًا. احذفه من السلة.', ['name' => $p->name])]);
            }
            $mods = Modifiers::resolve($p, (array) ($l['modifiers'] ?? []));
            $qty = round((float) $l['quantity'], 3);
            $p->assertOrderQuantity($qty); // خطوة الكمية وحدّاها (TAS-2970): الحبة بالعدد الصحيح، والموزون بخطوته
            $priced = Pricing::line($qty, $p->salePrice(null, $branch->id) + Modifiers::extra($mods), 0, (float) Tax::forSale($p, $est)['vat_rate'], (bool) $est->prices_include_vat);
            $unit = $priced['line_total'];
            $total += $unit;
            $items[] = array_filter([
                'product_id' => $p->id, 'name' => $p->name, 'quantity' => $qty, 'total' => $unit, 'vat' => $priced['vat'], // الضريبة لإيصال الزبون (TAS-3140)
                'modifiers' => Modifiers::ids($mods) ?: null, 'mods' => Modifiers::text($mods) ?: null, 'note' => $p->menu_note ? (trim((string) ($l['note'] ?? '')) ?: null) : null, // صنف بلا ملاحظة: تُتجاهل (TAS-3428)
            ], fn ($v) => $v !== null);
        }

        return [$items, $total];
    }

    /** استدعاء النادل أو طلب الحساب: الطلب المعلّق من النوع نفسه لا يتكرر */
    public function call(DiningTable $table, string $kind, ?string $place = null): TableRequest
    {
        // في المنطقة بلا ترقيم يُستدعى النادل إلى مكان الزبون، فالاستدعاء المكرر لكل مكان على حدة
        $place = $table->open_seating ? (mb_substr(trim((string) $place), 0, 50) ?: null) : null;
        $pending = TableRequest::query()->where(['dining_table_id' => $table->id, 'kind' => $kind, 'status' => 'pending', 'place' => $place])->first();
        if ($pending) {
            return $pending;
        }
        $req = TableRequest::create(['establishment_id' => $table->establishment_id, 'branch_id' => $table->branch_id, 'dining_table_id' => $table->id, 'place' => $place, 'kind' => $kind]);
        $this->notify($req, $kind === 'bill' ? __('«:t» تطلب الحساب', ['t' => self::where($req)]) : __('«:t» تستدعي النادل', ['t' => self::where($req)]), '');

        return $req;
    }

    /**
     * تأكيد الطلب: أصنافه تُضاف إلى طلب الطاولة المفتوح (أو يُفتح طلب جديد) ويُرسل الفرق إلى المطبخ.
     * الاستدعاء وطلب الحساب يُعلَّمان «تم».
     *
     * @return array{0: ?RestaurantOrder, 1: list<KitchenTicket>}
     */
    public function accept(TableRequest $req, ?User $user, CashRegister $register, bool $cashier = true): array
    {
        return DB::transaction(function () use ($req, $user, $register, $cashier) {
            $req = $this->pending($req, $register);
            if ($req->kind !== 'order') {
                $this->close($req, 'done', $user);

                return [null, []];
            }
            // طلب المنيو بلا طاولة، أو المدفوع إلكترونيًا (TAS-3389): طلب مطعم مستقل بفاتورته
            if ($req->service && (! $req->dining_table_id || $req->paid_at)) {
                return $this->acceptMenu($req, $user, $register, $cashier);
            }
            // المنطقة بلا ترقيم (TAS-3937): يُضاف إلى طلب المكان نفسه إن كان مفتوحًا، وإلا طلب جديد بوصف المكان (أو اسم الزبون)
            $area = $req->diningTable?->open_seating;
            $place = $area ? ($req->place ?: (mb_substr((string) ($req->contact['name'] ?? ''), 0, 50) ?: null)) : null;
            $order = RestaurantOrder::query()->where(['dining_table_id' => $req->dining_table_id, 'status' => 'open'])
                ->when($area, fn ($q) => $place ? $q->where('seat_label', $place) : $q->whereRaw('1 = 0'))->lockForUpdate()->first();
            $lines = array_map(fn ($i) => array_filter([
                'product_id' => $i['product_id'], 'unit_id' => $i['unit_id'] ?? null, 'quantity' => $i['quantity'], 'price' => $i['price'] ?? null, 'discount' => $i['discount'] ?? null,
                'note' => $i['note'] ?? null, 'modifiers' => isset($i['modifiers']) ? Modifiers::ids($i['modifiers']) : null,
            ], fn ($v) => $v !== null), $order?->items ?? []);
            foreach ($req->items as $i) {
                $lines[] = ['product_id' => $i['product_id'], 'quantity' => $i['quantity'], 'note' => $i['note'] ?? null, 'modifiers' => $i['modifiers'] ?? []];
            }
            $note = implode(' — ', array_filter([$req->service ? __('من المنيو: :c', ['c' => MenuOrdering::line($req)]) : null, $req->notes ? __('ملاحظة الطاولة: :n', ['n' => $req->notes]) : null])) ?: null;
            $data = [
                'service' => 'dine_in', 'table_id' => $req->dining_table_id, 'guests' => $order?->guests ?? $req->guests, 'items' => $lines,
            ] + ($area ? ['seat_label' => $place] : []) + [
                'total' => round((float) ($order?->total ?? 0) + (float) $req->total, 2), 'revision' => $order?->revision,
            ] + ($note ? ['notes' => mb_substr(implode(' — ', array_filter([$order?->notes, $note])), 0, 500)] : []);
            [$order, $tickets] = $this->orders->save($user, $register, $data, $order, $cashier);
            $this->close($req, 'accepted', $user, $order->id);

            return [$order, $tickets];
        });
    }

    /**
     * طلب المنيو بلا طاولة (استلام، أو من السيارة، أو توصيل، أو محلي بلا طاولة): طلب مطعم جديد بنوعه وبيانات الزبون،
     * ورسوم التوصيل سطر بصنف «رسوم التوصيل» (لا يصل المطبخ).
     *
     * @return array{0: RestaurantOrder, 1: list<KitchenTicket>}
     */
    private function acceptMenu(TableRequest $req, ?User $user, CashRegister $register, bool $cashier = true): array
    {
        [$order, $tickets] = $this->orders->save($user, $register, $this->menuOrderData($req), null, $cashier);
        $this->close($req, 'accepted', $user, $order->id);

        return [$order, $tickets];
    }

    /** بيانات طلب المطعم من طلب المنيو: الأصناف والرسوم وبيانات الزبون والموعد (وتُعاد بعد تعديل المجدول، TAS-3403) */
    public function menuOrderData(TableRequest $req): array
    {
        $c = (array) $req->contact;
        $service = MenuOrdering::SERVICE[$req->service] ?? 'takeaway';
        $lines = array_map(fn ($i) => ['product_id' => $i['product_id'], 'quantity' => $i['quantity'], 'note' => $i['note'] ?? null, 'modifiers' => $i['modifiers'] ?? []], $req->items ?? []);
        if (($c['fee'] ?? 0) > 0) {
            $lines[] = ['product_id' => OnlineOrderService::deliveryProduct($req->establishment_id)->id, 'quantity' => 1, 'price' => (float) $c['fee']];
        }
        $label = MenuOrdering::requestLabel($req);
        $data = [
            'service' => $service, 'guests' => $req->guests, 'items' => $lines, 'total' => (float) $req->total, 'party_id' => $req->party_id,
            'delivery' => $service === 'dine_in' ? null : array_intersect_key($c, array_flip(['name', 'phone', 'time', 'car', 'spot', 'address', 'landmark', 'map', 'gift'])),
            'notes' => mb_substr(implode(' — ', array_filter([__('طلب من المنيو (:m)', ['m' => $label]), $service === 'dine_in' ? MenuOrdering::line($req) : self::extras($c), $req->notes])), 0, 500),
        ];
        // المجدول يصل المطبخ قبل موعده بمدة التحضير، لا لحظة التأكيد
        if ($c['at'] ?? null) {
            $minutes = MenuOrdering::settings($req->branch)[$req->service]['minutes'] ?? 0;
            $data['release_at'] = Carbon::createFromFormat('Y-m-d H:i', $c['at'], config('app.display_timezone'))->subMinutes($minutes)->tz(config('app.timezone'));
        }
        if ($req->dining_table_id && $req->diningTable) { // المدفوع إلكترونيًا لطاولة: يُقدَّم إليها ويبقى حسابها مستقلًا
            $data['notes'] = mb_substr(__('الطاولة: :t', ['t' => self::where($req)]).' — '.$data['notes'], 0, 500);
        }
        if ($req->paid_at) {
            // TAS-3398: المدفوع لا يُحجز بقاعدة «الدفع قبل التحضير»، وفاتورته تصدر عند تسليمه لا عند قبوله
            $data['notes'] = mb_substr(MenuPayments::paidLabel($req).' — '.$data['notes'], 0, 500);
            $data['prepaid'] = true;
        }

        return $data;
    }

    /** ما لا تحمله بيانات التوصيل في طلب المطعم: الموعد المجدول، ونقطة الاستلام، ومنطقة التوصيل */
    private static function extras(array $c): ?string
    {
        return collect([($c['at'] ?? null) ? __('مجدول: :time', ['time' => $c['time'] ?? $c['at']]) : null,
            ($c['point'] ?? null) ? __('نقطة الاستلام: :p', ['p' => $c['point']]) : null, ($c['zone'] ?? null) ? __('المنطقة: :z', ['z' => $c['zone']]) : null])->filter()->implode(' — ') ?: null;
    }

    public function reject(TableRequest $req, User $user, CashRegister $register, ?string $reason = null): void
    {
        DB::transaction(function () use ($req, $register, $user, $reason) {
            $req = $this->pending($req, $register);
            if (filled($reason = trim((string) $reason))) {
                $req->contact = [...(array) $req->contact, 'reject_reason' => $reason]; // يراه الضيف في حالة طلبه (TAS-3657)
            }
            $this->close($req, 'rejected', $user);
            // المدفوع إلكترونيًا (TAS-3389): يُرد المبلغ إلى الوسيلة نفسها
            app(MenuPayments::class)->refund($req, __('اعتذر المطعم عن طلب المنيو :ref', ['ref' => MenuReceipt::ref($req)]));
        });
    }

    /** للنافذة في نقطة البيع وتطبيق النادل */
    public static function payload(TableRequest $r): array
    {
        return [
            'id' => $r->id, 'key' => $r->public_id, 'kind' => $r->kind, 'kind_label' => $r->kindLabel(), 'table_id' => $r->dining_table_id,
            'table' => $r->diningTable ? self::where($r) : MenuOrdering::requestLabel($r), 'place' => $r->place,
            'service' => $r->service, 'service_label' => MenuOrdering::requestLabel($r),
            'contact' => $r->service ? MenuOrdering::line($r) : null, 'scheduled' => $r->contact['at'] ?? null, 'map' => $r->contact['map'] ?? null,
            // بطاقة الطلب بأسطر منفصلة (BUG-3557): الاسم والجوال، والموعد محسوبًا الآن وهل فات، وبقية التفاصيل
            'name' => $r->contact['name'] ?? null, 'phone' => $r->contact['phone'] ?? null, 'when' => $r->service ? MenuOrdering::dueAt($r) : null,
            'details' => $r->service ? (MenuOrdering::details($r) ?: null) : null,
            'items' => $r->items ?? [], 'total' => (float) $r->total, 'paid' => $r->paid_at !== null, 'paid_label' => $r->paid_at ? MenuPayments::paidLabel($r) : null, 'guests' => $r->guests, 'notes' => $r->notes, 'minutes' => (int) $r->created_at->diffInMinutes(now()),
        ];
    }

    private function pending(TableRequest $req, CashRegister $register): TableRequest
    {
        $req = TableRequest::query()->lockForUpdate()->findOrFail($req->id);
        abort_unless($req->branch_id === $register->branch_id, 404);
        if ($req->status !== 'pending') {
            throw ValidationException::withMessages(['request' => __('عولج هذا الطلب من جهاز آخر.')]);
        }

        return $req;
    }

    /** اسم الطاولة، أو «المنطقة · مكان الزبون» للمنطقة بلا ترقيم (TAS-3937) */
    public static function where(TableRequest $r): string
    {
        return implode(' · ', array_filter([$r->diningTable?->name, $r->place]));
    }

    private function close(TableRequest $req, string $status, ?User $user, ?int $orderId = null): void
    {
        $req->fill(['status' => $status, 'handled_by' => $user?->id, 'handled_at' => now(), 'restaurant_order_id' => $orderId])->save();
    }

    /** إشعار من يبيع في الفرع (جرس الويب وتطبيق النادل) */
    /**
     * وصول طلب المنيو للمتجر (عند إرساله، أو بعد تأكد دفعه الإلكتروني): بالقبول التلقائي (TAS-3935) يُقبل فورًا ويصل قسم التجهيز
     * بلا مستخدم («قُبل تلقائيًا» في سجله)، والمجدول يُحجز حتى موعد تحضيره. وما تعذّر قبوله يبقى بانتظار القبول. ثم يُبلَّغ الموظفون.
     */
    public function arrive(TableRequest $req, string $title, string $body): ?RestaurantOrder
    {
        $order = null;
        $branch = $req->branch;
        if ($req->status === 'pending' && $req->service && $branch && MenuOrdering::acceptMode($branch) === 'auto' && ! RestaurantOrders::cashierSends($branch)
            && ($register = CashRegister::forOrders($branch) ?? CashRegister::query()->where('branch_id', $branch->id)->orderBy('id')->first())) {
            try {
                [$order] = $this->accept($req, null, $register);
            } catch (ValidationException $e) {
                Log::info('Menu order not auto-accepted', ['request' => $req->id, 'error' => collect($e->errors())->flatten()->first()]);
            }
        }
        $this->notify($req, $order ? __(':t — قُبل تلقائيًا (رقم :n)', ['t' => $title, 'n' => $order->number]) : $title, $body);

        return $order;
    }

    public function announce(TableRequest $req, string $title, string $body): void
    {
        $this->notify($req, $title, $body);
    }

    private function notify(TableRequest $req, string $title, string $body): void
    {
        User::query()->where(['establishment_id' => $req->establishment_id, 'is_active' => true])->get()
            ->filter(fn (User $u) => $u->can('sell') && $u->canAccessBranch($req->branch_id))
            ->each(fn (User $u) => StaffUpdate::send($u, null, new StaffUpdate('table.request', $title, $body, 'table_request', $req->id, 'info')));
    }
}
