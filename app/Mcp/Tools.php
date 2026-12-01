<?php

namespace App\Mcp;

use App\Models\Category;
use App\Models\Invoice;
use App\Models\McpChange;
use App\Models\McpGrant;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\StorePage;
use App\Services\StorePageBlocks;
use App\Support\CustomTheme;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * أدوات MCP (TAS-2839): لكل أداة صلاحيتها ووصفها ومخطط مدخلاتها. القراءة مباشرة، وكل كتابة تمر بـ Changes
 * (سجل، وتراجع، وموافقة التاجر إن طلبها). المعرّفات العامة public_id، ولا يرى المساعد إلا منشأة الربط.
 */
class Tools
{
    /** مفاتيح التصميم التي يعدّلها المساعد (بلا الصور والبنرات والنوافذ: تُرفع من لوحة التحكم) */
    public const DESIGN_KEYS = ['sections', 'announcements', 'announce_mode', 'announce_shape', 'announce_close', 'hero', 'strip', 'toplinks',
        'listing', 'buybar', 'pdp', 'icons', 'bottomnav', 'footer', 'checkout'];

    public function __construct(private McpGrant $grant) {}

    /** تعريف الأدوات: [الاسم => [الصلاحية، قراءة فقط، الوصف، الخصائص، المطلوب]] */
    public static function definitions(): array
    {
        $store = ['type' => 'string', 'description' => 'معرّف المتجر (id من list_stores). يُترك إذا كان للمنشأة متجر واحد.'];
        $id = fn ($d) => ['type' => 'string', 'description' => $d];

        return [
            'list_stores' => ['store.read', true, 'المتاجر الإلكترونية للمنشأة: الاسم والرابط والحالة وطرق الاستلام.', [], []],
            'get_store_design' => ['store.read', true, 'تصميم المتجر بعد التطبيع لجهاز (general مشترك، desktop، mobile) مع ألوان الهوية وقائمة الأقسام وصفحات المتجر. ابدأ بها قبل أي تعديل.',
                ['store' => $store, 'device' => ['type' => 'string', 'enum' => ['general', 'desktop', 'mobile']]], []],
            'list_pages' => ['store.read', true, 'صفحات المتجر (من نحن، الولاء…) بأقسامها.', ['store' => $store, 'page' => $id('رقم الصفحة لعرض أقسامها كاملة')], []],
            'list_categories' => ['products.read', true, 'التصنيفات بترتيبها وعدد منتجاتها.', [], []],
            'list_products' => ['products.read', true, 'المنتجات (بحث بالاسم أو الرمز، وتصفية بالتصنيف)، 50 في الصفحة.',
                ['search' => ['type' => 'string'], 'category' => $id('معرّف التصنيف'), 'page' => ['type' => 'integer', 'minimum' => 1]], []],
            'get_product' => ['products.read', true, 'تفاصيل منتج.', ['product' => $id('معرّف المنتج')], ['product']],
            'dashboard_summary' => ['dashboard.read', true, 'ملخص المبيعات (الصافي وعدد الفواتير ومتوسطها) وطلبات المتجر الجديدة والأكثر مبيعًا لفترة.',
                ['period' => ['type' => 'string', 'enum' => ['today', 'week', 'month']]], []],
            'list_changes' => [null, true, 'سجل تعديلات المساعد: المنشورة والمعلّقة بانتظار موافقة التاجر والمتراجع عنها.', ['status' => ['type' => 'string', 'enum' => array_keys(McpChange::STATUSES)]], []],
            'update_store_design' => ['store.design', false, 'يعدّل مفاتيح من تصميم المتجر (دمج على المفتاح كله، بالشكل نفسه الذي تعيده get_store_design). المفاتيح: '.implode('، ', self::DESIGN_KEYS).'. dry_run=true يعيد النتيجة دون حفظ.',
                ['store' => $store, 'device' => ['type' => 'string', 'enum' => ['general', 'desktop', 'mobile'], 'description' => 'general = المشترك (الافتراضي)'],
                    'design' => ['type' => 'object', 'description' => 'المفاتيح الجديدة وقيمها'], 'summary' => ['type' => 'string', 'description' => 'وصف قصير للتعديل يراه التاجر'], 'dry_run' => ['type' => 'boolean']], ['design']],
            'set_brand_colors' => ['store.design', false, 'لونا الهوية (الأساسي والثانوي) بصيغة #RRGGBB، للوضع الفاتح أو الداكن أو كليهما. الثانوي اختياري (يُشتق تلقائيًا).',
                ['primary' => ['type' => 'string'], 'secondary' => ['type' => 'string'], 'mode' => ['type' => 'string', 'enum' => ['light', 'dark', 'both']]], ['primary']],
            'save_page' => ['store.design', false, 'ينشئ صفحة في المتجر أو يعدّلها بأقسام: '.implode('، ', array_keys(StorePageBlocks::TYPES)).'. كل قسم {type, ...حقوله، style}.',
                ['store' => $store, 'page' => $id('رقم الصفحة للتعديل (يُترك للجديدة)'), 'title' => ['type' => 'string'], 'title_en' => ['type' => 'string'],
                    'blocks' => ['type' => 'array', 'items' => ['type' => 'object']], 'show_in' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => array_keys(StorePageBlocks::SHOW_IN)]],
                    'is_active' => ['type' => 'boolean']], ['title', 'blocks']],
            'save_category' => ['products.write', false, 'ينشئ تصنيفًا أو يعدّل اسمه وأبه.', ['category' => $id('للتعديل'), 'name' => ['type' => 'string'], 'name_en' => ['type' => 'string'], 'parent' => $id('التصنيف الأب')], ['name']],
            'save_product' => ['products.write', false, 'ينشئ منتجًا (مخزني أو خدمة) أو يعدّل اسمه ووصفه وسعره وتصنيفه وحالته. الأسعار بالريال شاملة حسب إعداد المنشأة.',
                ['product' => $id('للتعديل'), 'name' => ['type' => 'string'], 'name_en' => ['type' => 'string'], 'description' => ['type' => 'string'], 'description_en' => ['type' => 'string'],
                    'price' => ['type' => 'number', 'minimum' => 0], 'cost' => ['type' => 'number', 'minimum' => 0], 'category' => $id('معرّف التصنيف'), 'type' => ['type' => 'string', 'enum' => ['stock', 'service']],
                    'sku' => ['type' => 'string'], 'is_active' => ['type' => 'boolean'], 'is_sellable' => ['type' => 'boolean']], []],
            'reorder_categories' => ['products.order', false, 'ترتيب التصنيفات: قائمة معرّفاتها بالترتيب المطلوب (غير المذكورة بعدها).', ['order' => ['type' => 'array', 'items' => ['type' => 'string']]], ['order']],
            'set_featured_products' => ['products.order', false, 'الأصناف المميزة في رئيسية المتجر بالترتيب (قسم featured).', ['store' => $store, 'products' => ['type' => 'array', 'items' => ['type' => 'string']]], ['products']],
            'undo_change' => [null, false, 'يتراجع عن تعديل منشور أجراه المساعد (من list_changes).', ['change' => $id('معرّف التعديل')], ['change']],
        ];
    }

    /** الأدوات المتاحة للربط بصلاحياته (list_changes دائمًا، وundo_change لمن له صلاحية كتابة) */
    public function available(): array
    {
        $writer = (bool) array_intersect($this->grant->scopes ?? [], ['store.design', 'products.write', 'products.order']);

        return array_filter(self::definitions(), fn ($d, $name) => $d[0] ? $this->grant->allows($d[0]) : ($name === 'list_changes' || $writer), ARRAY_FILTER_USE_BOTH);
    }

    public function listing(): array
    {
        return array_values(array_map(fn ($d, $name) => [
            'name' => $name, 'description' => $d[2],
            'inputSchema' => ['type' => 'object', 'properties' => (object) $d[3], 'required' => $d[4], 'additionalProperties' => $name === 'update_store_design' || $name === 'save_page'],
            'annotations' => ['readOnlyHint' => $d[1], 'destructiveHint' => false, 'openWorldHint' => false],
        ], $this->available(), array_keys($this->available())));
    }

    /** ينفذ أداة ويعيد [النتيجة، خطأ؟] — أخطاء المدخلات والقواعد تعود رسالة للمساعد لا استثناء */
    public function call(string $name, array $args): array
    {
        if (! isset($this->available()[$name])) {
            return [['error' => isset(self::definitions()[$name]) ? __('هذا الربط لا يملك صلاحية هذه الأداة. يغيّرها التاجر من الإعدادات ← المساعدات الذكية.') : __('أداة غير معروفة.')], true];
        }
        try {
            return [$this->{Str::camel($name)}($args), false];
        } catch (ValidationException $e) {
            return [['error' => __('مدخلات غير صحيحة.'), 'fields' => $e->errors()], true];
        } catch (RuntimeException $e) {
            return [['error' => $e->getMessage()], true];
        }
    }

    // ───────────── القراءة ─────────────

    private function listStores(): array
    {
        return OnlineStore::with('branch:id,name')->where('establishment_id', $this->grant->establishment_id)->orderBy('id')->get()
            ->map(fn (OnlineStore $s) => ['id' => $s->public_id, 'name' => $s->title(), 'url' => $s->url(), 'active' => (bool) $s->is_active,
                'branch' => $s->branch?->name, 'pickup' => (bool) $s->pickup, 'delivery' => (bool) $s->delivery])->all();
    }

    private function getStoreDesign(array $a): array
    {
        $store = $this->store($a);
        $device = $this->device($a);

        return [
            'store' => ['id' => $store->public_id, 'name' => $store->title(), 'url' => $store->url()],
            'device' => $device ?? 'general', 'has_own_design' => $device ? $store->hasDeviceDesign($device) : null,
            'design' => array_intersect_key($store->designed($device), array_flip([...self::DESIGN_KEYS, 'featured'])),
            'editable_keys' => self::DESIGN_KEYS,
            'home_sections' => collect(OnlineStore::SECTIONS)->map(fn ($l) => __($l))->all(),
            'brand_colors' => array_map(fn ($m) => ['primary' => $m['primary'], 'secondary' => $m['secondary']], array_intersect_key(CustomTheme::settings($this->grant->establishment), array_flip(['light', 'dark']))),
            'pages' => $store->pages()->orderBy('sort')->get()->map(fn (StorePage $p) => ['id' => $p->id, 'title' => $p->title, 'slug' => $p->slug, 'active' => $p->is_active])->all(),
        ];
    }

    private function listPages(array $a): array
    {
        $store = $this->store($a);
        if (filled($a['page'] ?? null)) {
            $p = $store->pages()->whereKey((int) $a['page'])->first() ?? throw new RuntimeException(__('الصفحة غير موجودة.'));

            return ['id' => $p->id, 'title' => $p->title, 'title_en' => $p->title_en, 'slug' => $p->slug, 'active' => $p->is_active, 'show_in' => $p->show_in ?? [], 'blocks' => $p->sections()];
        }

        return ['block_types' => collect(StorePageBlocks::TYPES)->map(fn ($t) => __($t[0]))->all(),
            'pages' => $store->pages()->orderBy('sort')->get()->map(fn (StorePage $p) => ['id' => $p->id, 'title' => $p->title, 'slug' => $p->slug, 'active' => $p->is_active,
                'show_in' => $p->show_in ?? [], 'blocks' => array_column($p->sections(), 'type')])->all()];
    }

    private function listCategories(): array
    {
        $counts = Product::where('establishment_id', $this->grant->establishment_id)->whereNotNull('category_id')->reorder()->groupBy('category_id')->selectRaw('category_id, count(*) as n')->pluck('n', 'category_id');
        $cats = Category::where('establishment_id', $this->grant->establishment_id)->orderBy('sort')->orderBy('name')->get();
        $pub = $cats->pluck('public_id', 'id');

        return $cats->map(fn (Category $c) => ['id' => $c->public_id, 'name' => $c->name, 'name_en' => $c->name_en, 'parent' => $c->parent_id ? $pub[$c->parent_id] ?? null : null,
            'sort' => (int) $c->sort, 'products' => (int) ($counts[$c->id] ?? 0)])->all();
    }

    private function listProducts(array $a): array
    {
        $q = Product::with('category:id,public_id,name')->where('establishment_id', $this->grant->establishment_id)->whereNull('parent_id')
            ->when(filled($a['search'] ?? null), fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', '%'.$a['search'].'%')->orWhere('name_en', 'like', '%'.$a['search'].'%')->orWhere('sku', $a['search'])))
            ->when(filled($a['category'] ?? null), fn ($q) => $q->where('category_id', $this->category($a['category'])->id))
            ->orderBy('name');
        $page = max(1, (int) ($a['page'] ?? 1));
        $total = (clone $q)->count();

        return ['total' => $total, 'page' => $page, 'pages' => (int) ceil($total / 50),
            'products' => $q->forPage($page, 50)->get()->map(fn (Product $p) => $this->productRow($p))->all()];
    }

    private function getProduct(array $a): array
    {
        $p = $this->product($a['product'] ?? null);

        return $this->productRow($p) + ['description' => $p->description, 'description_en' => $p->description_en, 'cost' => (float) $p->cost, 'unit' => $p->unit,
            'has_variants' => (bool) $p->has_variants, 'image' => $p->image_path ? true : false];
    }

    private function dashboardSummary(array $a): array
    {
        $from = match ($a['period'] ?? 'today') {
            'week' => now()->subDays(6)->startOfDay(), 'month' => now()->startOfMonth(), default => now()->startOfDay()
        };
        $est = $this->grant->establishment_id;
        $inv = Invoice::where('establishment_id', $est)->where('status', 'issued')->where('issued_at', '>=', $from);
        $sales = (clone $inv)->where('kind', 'sale');
        $net = (float) (clone $sales)->sum('total') - (float) (clone $inv)->where('kind', 'credit_note')->sum('total');
        $count = (clone $sales)->count();
        $top = DB::table('invoice_items')->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->where('invoices.establishment_id', $est)->where('invoices.status', 'issued')->where('invoices.kind', 'sale')->where('invoices.issued_at', '>=', $from)
            ->groupBy('invoice_items.product_id')->selectRaw('invoice_items.product_id, sum(invoice_items.quantity) as qty, sum(invoice_items.line_total) as amount')
            ->orderByDesc('amount')->limit(5)->get();
        $names = Product::withTemplates()->whereIn('id', $top->pluck('product_id'))->pluck('name', 'id');

        return ['period' => $a['period'] ?? 'today', 'from' => $from->toDateString(), 'net_sales' => round($net, 2), 'invoices' => $count,
            'average' => $count ? round((float) (clone $sales)->sum('total') / $count, 2) : 0,
            'new_online_orders' => OnlineOrder::whereIn('online_store_id', OnlineStore::where('establishment_id', $est)->select('id'))->where('status', 'new')->count(),
            'top_products' => $top->map(fn ($r) => ['name' => $names[$r->product_id] ?? '—', 'quantity' => (float) $r->qty, 'amount' => round((float) $r->amount, 2)])->all(),
            'currency' => 'SAR'];
    }

    private function listChanges(array $a): array
    {
        return McpChange::where('establishment_id', $this->grant->establishment_id)->when(filled($a['status'] ?? null), fn ($q) => $q->where('status', $a['status']))
            ->latest('id')->limit(30)->get()->map(fn (McpChange $c) => ['id' => $c->public_id, 'tool' => $c->tool, 'summary' => $c->summary,
                'status' => $c->status, 'at' => $c->created_at->toIso8601String(), 'preview_url' => Changes::previewUrl($c)])->all();
    }

    // ───────────── الكتابة ─────────────

    private function updateStoreDesign(array $a): array
    {
        $store = $this->store($a);
        $device = $this->device($a);
        $patch = (array) ($a['design'] ?? []);
        $bad = array_diff(array_keys($patch), self::DESIGN_KEYS);
        if ($bad || ! $patch) {
            throw new RuntimeException(__('مفاتيح غير مسموحة: :keys. المسموح: :allowed.', ['keys' => implode(', ', $bad) ?: '—', 'allowed' => implode(', ', self::DESIGN_KEYS)]));
        }
        // الروابط في أي مستوى: داخلية أو http(s) أو هاتف أو بريد فقط (لا javascript: ولا data:)
        array_walk_recursive($patch, function ($v, $k) {
            if (in_array($k, ['link', 'href', 'url', 'target'], true) && is_string($v) && $v !== '' && ! preg_match('~^(/(?!/)|#|https?://|tel:|mailto:)~i', $v) && preg_match('~^[a-z][a-z0-9+.-]*:~i', $v)) {
                throw new RuntimeException(__('رابط غير مسموح: :v', ['v' => mb_substr($v, 0, 60)]));
            }
        });
        if (strlen(json_encode($patch)) > 60000) {
            throw new RuntimeException(__('التعديل أكبر من المسموح.'));
        }
        $before = Changes::base($this->grant, 'store_design', $store->id, fn () => $store->design);
        $after = (array) ($before ?? []);
        foreach ($patch as $key => $value) {
            // مفاتيح الجهاز تُحفظ في devices[device]، والمشتركة (التذييل وإتمام الطلب) دائمًا في الجذر
            if ($device && in_array($key, OnlineStore::DEVICE_KEYS, true)) {
                $after['devices'][$device][$key] = $value;
            } else {
                $after[$key] = $value;
            }
        }
        $probe = (clone $store)->forceFill(['design' => $after]);
        try {
            $result = array_intersect_key($probe->designed($device), $patch); // التطبيع نفسه الذي يعرضه المتجر
        } catch (Throwable) {
            throw new RuntimeException(__('بنية التصميم غير صالحة: استعمل الشكل الذي تعيده get_store_design.'));
        }
        if ($a['dry_run'] ?? false) {
            return ['dry_run' => true, 'result' => $result];
        }
        $change = Changes::record($this->grant, 'update_store_design', $a['summary'] ?? __('تعديل تصميم «:store»: :keys', ['store' => $store->title(), 'keys' => implode('، ', array_keys($patch))]), 'store_design', $store->id, $before, $after);

        return $this->changeResult($change) + ['result' => $result];
    }

    private function setBrandColors(array $a): array
    {
        $d = $this->validate($a, ['primary' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'], 'secondary' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'], 'mode' => ['nullable', 'in:light,dark,both']]);
        $est = $this->grant->establishment;
        $before = Changes::base($this->grant, 'theme', $est->id, fn () => $est->settings['theme'] ?? null);
        $theme = CustomTheme::clean((array) ($before ?? []));
        foreach (($d['mode'] ?? 'light') === 'both' ? ['light', 'dark'] : [$d['mode'] ?? 'light'] as $m) {
            $theme[$m]['primary'] = strtolower($d['primary']);
            $theme[$m]['secondary'] = isset($d['secondary']) ? strtolower($d['secondary']) : null;
        }
        $change = Changes::record($this->grant, 'set_brand_colors', __('ألوان الهوية: :p', ['p' => $d['primary'].(isset($d['secondary']) ? ' / '.$d['secondary'] : '')]), 'theme', $est->id, $before, $theme);

        return $this->changeResult($change) + ['warnings' => CustomTheme::warnings($theme)];
    }

    private function savePage(array $a): array
    {
        $store = $this->store($a);
        $d = $this->validate($a, ['title' => ['required', 'string', 'max:120'], 'title_en' => ['nullable', 'string', 'max:120'], 'blocks' => ['required', 'array', 'max:40'],
            'show_in' => ['nullable', 'array'], 'show_in.*' => [Rule::in(array_keys(StorePageBlocks::SHOW_IN))], 'is_active' => ['nullable', 'boolean']]);
        $page = filled($a['page'] ?? null) ? ($store->pages()->whereKey((int) $a['page'])->first() ?? throw new RuntimeException(__('الصفحة غير موجودة.'))) : null;
        $blocks = StorePageBlocks::normalize($d['blocks']);
        if (! $blocks) {
            throw new RuntimeException(__('لا يوجد قسم صالح في الصفحة. الأنواع: :types.', ['types' => implode(', ', array_keys(StorePageBlocks::TYPES))]));
        }
        $after = ['title' => $d['title'], 'title_en' => $d['title_en'] ?? null, 'blocks' => $blocks, 'show_in' => array_values(array_unique($d['show_in'] ?? [])) ?: null,
            'is_active' => (bool) ($d['is_active'] ?? $page?->is_active ?? true), 'online_store_id' => $store->id];
        if (! $page) {
            $base = Str::limit(Str::slug($d['title_en'] ?? '') ?: Str::slug($d['title'], '-', 'ar') ?: 'page', 50, '');
            for ($slug = $base, $n = 2; $store->pages()->where('slug', $slug)->exists(); $n++) {
                $slug = $base.'-'.$n;
            }
            $after += ['slug' => $slug, 'sort' => $store->pages()->count() + 1, 'template' => 'blank'];
        }
        $before = $page ? array_intersect_key($page->attributesToArray(), $after) : null;
        $change = Changes::record($this->grant, 'save_page', ($page ? __('تعديل صفحة') : __('صفحة جديدة')).' «'.$d['title'].'»', 'page', $page?->id, $before, $after);

        return $this->changeResult($change) + ['page_id' => $change->target_id, 'url' => $change->status === 'applied' ? route('store.page', [$store->slug, $after['slug'] ?? $page->slug]) : null];
    }

    private function saveCategory(array $a): array
    {
        $est = $this->grant->establishment_id;
        $d = $this->validate($a, ['name' => ['required', 'string', 'max:255'], 'name_en' => ['nullable', 'string', 'max:255']]);
        $cat = filled($a['category'] ?? null) ? $this->category($a['category']) : null;
        $parent = filled($a['parent'] ?? null) ? $this->category($a['parent']) : null;
        if ($cat && $parent && $parent->id === $cat->id) {
            throw new RuntimeException(__('لا يكون التصنيف أبًا لنفسه.'));
        }
        $after = ['name' => $d['name'], 'name_en' => $d['name_en'] ?? null, 'parent_id' => $parent?->id] + ($cat ? [] : ['establishment_id' => $est, 'sort' => (int) Category::where('establishment_id', $est)->max('sort') + 1]);
        $before = $cat ? array_intersect_key($cat->attributesToArray(), $after) : null;
        $change = Changes::record($this->grant, 'save_category', ($cat ? __('تعديل تصنيف') : __('تصنيف جديد')).' «'.$d['name'].'»', 'category', $cat?->id, $before, $after);

        return $this->changeResult($change) + ['category_id' => $change->target_id ? Category::find($change->target_id)?->public_id : null];
    }

    private function saveProduct(array $a): array
    {
        $est = $this->grant->establishment_id;
        $p = filled($a['product'] ?? null) ? $this->product($a['product']) : null;
        $d = $this->validate($a, [
            'name' => [$p ? 'sometimes' : 'required', 'string', 'max:255'], 'name_en' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'], 'description_en' => ['nullable', 'string', 'max:5000'],
            'price' => [$p ? 'sometimes' : 'required', 'numeric', 'min:0', 'max:9999999'], 'cost' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'type' => ['nullable', 'in:stock,service'], 'is_active' => ['nullable', 'boolean'], 'is_sellable' => ['nullable', 'boolean'],
            'sku' => ['nullable', 'alpha_dash', 'max:50', Rule::unique('products', 'sku')->where('establishment_id', $est)->ignore($p?->id)],
        ]);
        $after = collect($d)->only(['name', 'name_en', 'description', 'description_en', 'price', 'cost', 'is_active', 'is_sellable', 'sku'])->all();
        if (array_key_exists('category', $a)) {
            $after['category_id'] = filled($a['category']) ? $this->category($a['category'])->id : null;
        }
        if (! $p) {
            $after += ['establishment_id' => $est, 'type' => $d['type'] ?? 'stock', 'unit' => 'pcs', 'cost' => 0, 'is_active' => true, 'is_sellable' => true, 'is_purchasable' => true,
                'sku' => $after['sku'] ?? $this->nextSku()];
        }
        if (! $after) {
            throw new RuntimeException(__('لا يوجد ما يُعدَّل.'));
        }
        $before = $p ? array_intersect_key($p->attributesToArray(), $after) : null;
        $change = Changes::record($this->grant, 'save_product', ($p ? __('تعديل منتج') : __('منتج جديد')).' «'.($after['name'] ?? $p->name).'»', 'product', $p?->id, $before, $after);

        return $this->changeResult($change) + ['product_id' => $change->target_id ? Product::withTemplates()->find($change->target_id)?->public_id : null];
    }

    private function reorderCategories(array $a): array
    {
        $cats = Category::where('establishment_id', $this->grant->establishment_id)->orderBy('sort')->orderBy('name')->get();
        $byPub = $cats->keyBy('public_id');
        $ids = collect((array) ($a['order'] ?? []))->map(fn ($p) => $byPub[$p]->id ?? throw new RuntimeException(__('تصنيف غير موجود: :id', ['id' => $p])))->unique();
        $order = $ids->merge($cats->pluck('id')->diff($ids))->values();
        $after = $order->mapWithKeys(fn ($id, $i) => [$id => $i + 1])->all();
        $before = $cats->pluck('sort', 'id')->map(fn ($s) => (int) $s)->all();
        $change = Changes::record($this->grant, 'reorder_categories', __('ترتيب التصنيفات'), 'categories_order', null, array_intersect_key($before, $after), $after);

        return $this->changeResult($change);
    }

    private function setFeaturedProducts(array $a): array
    {
        $store = $this->store($a);
        $ids = collect((array) ($a['products'] ?? []))->map(fn ($p) => $this->product($p)->id)->unique()->values()->all();
        $before = Changes::base($this->grant, 'store_design', $store->id, fn () => $store->design);
        $after = array_replace((array) ($before ?? []), ['featured' => $ids]);
        $change = Changes::record($this->grant, 'set_featured_products', __('الأصناف المميزة في «:store» (:n)', ['store' => $store->title(), 'n' => count($ids)]), 'store_design', $store->id, $before, $after);

        return $this->changeResult($change);
    }

    private function undoChange(array $a): array
    {
        $c = McpChange::where('establishment_id', $this->grant->establishment_id)->where('public_id', (string) ($a['change'] ?? ''))->first() ?? throw new RuntimeException(__('التعديل غير موجود.'));
        Changes::undo($c, $this->grant->user);

        return ['undone' => $c->public_id, 'summary' => $c->summary];
    }

    // ───────────── مساعدات ─────────────

    private function changeResult(McpChange $c): array
    {
        return ['change_id' => $c->public_id, 'status' => $c->status,
            'message' => $c->status === 'pending' ? __('حُفظ التعديل بانتظار موافقة التاجر من الإعدادات ← المساعدات الذكية، ولن يظهر للعملاء قبلها.') : __('نُشر التعديل، ويمكن التراجع عنه بـ undo_change.'),
            'preview_url' => Changes::previewUrl($c)];
    }

    private function store(array $a): OnlineStore
    {
        $q = OnlineStore::with('establishment', 'branch')->where('establishment_id', $this->grant->establishment_id);
        if (filled($a['store'] ?? null)) {
            return (clone $q)->where(fn ($w) => $w->where('public_id', $a['store'])->orWhere('slug', $a['store']))->first() ?? throw new RuntimeException(__('المتجر غير موجود.'));
        }
        $all = $q->limit(2)->get();

        return $all->count() === 1 ? $all->first() : throw new RuntimeException($all->isEmpty() ? __('لا يوجد متجر إلكتروني لهذه المنشأة.') : __('للمنشأة أكثر من متجر: حدّد store من list_stores.'));
    }

    private function device(array $a): ?string
    {
        $d = $a['device'] ?? 'general';

        return isset(OnlineStore::DESIGN_DEVICES[$d]) ? $d : null;
    }

    private function category(mixed $id): Category
    {
        return Category::where('establishment_id', $this->grant->establishment_id)->where('public_id', (string) $id)->first() ?? throw new RuntimeException(__('التصنيف غير موجود: :id', ['id' => $id]));
    }

    private function product(mixed $id): Product
    {
        return Product::withTemplates()->where('establishment_id', $this->grant->establishment_id)->where('public_id', (string) $id)->first() ?? throw new RuntimeException(__('المنتج غير موجود: :id', ['id' => $id]));
    }

    private function productRow(Product $p): array
    {
        return ['id' => $p->public_id, 'sku' => $p->sku, 'name' => $p->name, 'name_en' => $p->name_en, 'type' => $p->type, 'price' => (float) $p->price,
            'category' => $p->category ? ['id' => $p->category->public_id, 'name' => $p->category->name] : null, 'active' => (bool) $p->is_active, 'sellable' => (bool) $p->is_sellable];
    }

    private function validate(array $a, array $rules): array
    {
        return Validator::make($a, $rules)->validate();
    }

    private function nextSku(): string
    {
        $n = Product::withTemplates()->where('establishment_id', $this->grant->establishment_id)->count() + 1;
        do {
            $sku = 'P'.str_pad((string) $n++, 5, '0', STR_PAD_LEFT);
        } while (Product::withTemplates()->where('establishment_id', $this->grant->establishment_id)->where('sku', $sku)->exists());

        return $sku;
    }
}
