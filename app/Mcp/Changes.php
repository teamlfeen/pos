<?php

namespace App\Mcp;

use App\Jobs\RefreshLoyaltyCards;
use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Category;
use App\Models\Establishment;
use App\Models\McpChange;
use App\Models\McpGrant;
use App\Models\MerchantReminder;
use App\Models\ModifierGroup;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\OnlineStoreZone;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\Role;
use App\Models\StoreBanner;
use App\Models\StorePage;
use App\Models\User;
use App\Services\StorePayments;
use App\Support\StoreMarks;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use RuntimeException;

/**
 * سجل تعديلات المساعد الذكي (TAS-2839). كل تعديل لقطة «قبل» و«بعد» لهدف واحد:
 * store_design (تصميم متجر كامل)، theme (ألوان الهوية)، page وproduct وcategory (حقول السجل؛ before = null للجديد)،
 * categories_order ({id: sort})، store وbanner (حقول المتجر والبنر، TAS-2905)، logo ({logo: مسار})،
 * payments ({card|tabby|tamara: on} فقط، بلا مفاتيح الحسابات، TAS-2907).
 * digital_codes سجل فقط (الرموز سرية لا تُحفظ، فلا تراجع). الربط الذي يحتاج موافقة يحفظ التعديل pending حتى يعتمده التاجر.
 */
class Changes
{
    public const MODELS = ['page' => StorePage::class, 'product' => Product::class, 'category' => Category::class, 'store' => OnlineStore::class, 'banner' => StoreBanner::class,
        'promotion' => Promotion::class, 'branch' => Branch::class, 'register' => CashRegister::class, 'role' => Role::class, 'zone' => OnlineStoreZone::class, 'reminder' => MerchantReminder::class];

    /** سجلات TAS-2967: تُقارن بقيمها الخام (التواريخ نص، وJSON مفكوك) */
    public const RAW_MODELS = ['promotion', 'branch', 'register', 'role', 'zone', 'reminder'];

    public const TYPES = ['store_design' => 'تصميم المتجر', 'theme' => 'ألوان الهوية', 'page' => 'صفحة', 'product' => 'منتج', 'category' => 'تصنيف', 'categories_order' => 'ترتيب التصنيفات',
        'store' => 'متجر', 'banner' => 'بنر', 'logo' => 'الشعار', 'digital_codes' => 'رموز رقمية', 'payments' => 'طرق الدفع', 'order_form' => 'نموذج طلب منتج', 'order' => 'طلب', 'access' => 'صلاحيات الربط',
        'vehicle' => 'سيارة', 'vehicle_settings' => 'قالب السيارات والتمويل', 'vehicle_lead' => 'طلب سيارة', 'store_compare' => 'مقارنة المنتجات', 'gifting_settings' => 'إعدادات الهدايا والتوصيل', 'prices' => 'أسعار', 'reorder_levels' => 'حدود إعادة الطلب', 'establishment' => 'إعدادات المنشأة', 'promotion' => 'عرض أو كود خصم',
        'branch' => 'فرع', 'register' => 'صندوق', 'role' => 'دور', 'zone' => 'منطقة توصيل', 'branch_menu' => 'منيو الفرع', 'menu_default' => 'المنيو الافتراضي', 'branch_menu_design' => 'تصميم منيو الفرع', 'branch_brand' => 'هوية الفرع', 'menu_design' => 'تصميم المنيو', 'store_marks' => 'شارات الذيل والعلامات التجارية', 'reminder' => 'تذكير',
        'journal_entry' => 'قيد يومية', 'journal_reversal' => 'عكس قيد', 'voucher' => 'سند قبض أو صرف', 'purchase_order' => 'أمر شراء', 'email' => 'بريد',
        'party' => 'عميل أو مورد', 'stock_count' => 'جرد رصيد', 'quotation' => 'عرض سعر', 'modifier_group' => 'مجموعة إضافات'];

    /** أنواع تُسجَّل للاطلاع فقط ولا يُتراجع عنها: الرموز السرية، وتنفيذ الطلبات (TAS-2928)، وتغيير التاجر للصلاحيات */
    public const LOG_ONLY = ['digital_codes', 'order', 'access', 'vehicle_lead'];

    /** تعديل نُفّذ مباشرة ويُسجَّل للاطلاع فقط (بلا قبل وبعد، ولا تراجع) */
    public static function log(McpGrant $grant, string $tool, string $summary, ?int $id, string $type = 'digital_codes', ?array $after = null): McpChange
    {
        return McpChange::create([
            'establishment_id' => $grant->establishment_id, 'mcp_grant_id' => $grant->id, 'tool' => $tool, 'summary' => mb_substr($summary, 0, 255),
            'target_type' => $type, 'target_id' => $id, 'before' => null, 'after' => $after, 'status' => 'applied',
        ]);
    }

    /** يسجل التعديل وينشره، أو يتركه بانتظار الموافقة */
    public static function record(McpGrant $grant, string $tool, string $summary, string $type, ?int $id, ?array $before, ?array $after): McpChange
    {
        // السجل والتنفيذ في معاملة واحدة: عملية فشلت (قيد غير متوازن، فترة مقفلة…) لا تترك سجلًا «منشورًا» بلا أثر
        return DB::transaction(function () use ($grant, $tool, $summary, $type, $id, $before, $after) {
            $change = McpChange::create([
                'establishment_id' => $grant->establishment_id, 'mcp_grant_id' => $grant->id, 'tool' => $tool, 'summary' => mb_substr($summary, 0, 255),
                'target_type' => $type, 'target_id' => $id, 'before' => $before, 'after' => $after, 'status' => ($approval = $grant->needsApproval($tool)) ? 'pending' : 'applied',
            ]);
            if (! $approval) {
                self::write($change, $after);
            }

            return $change;
        });
    }

    /**
     * الحالة التي يبني عليها التعديل التالي: آخر تعديل معلّق للهدف نفسه (حتى لا يضيع عند الاعتماد)، وإلا الحالة الحالية.
     */
    public static function base(McpGrant $grant, string $type, ?int $id, callable $live): ?array
    {
        $pending = $id ? McpChange::where('establishment_id', $grant->establishment_id)->where('status', 'pending')->where('target_type', $type)->where('target_id', $id)->latest('id')->first() : null;

        return $pending ? $pending->after : $live();
    }

    public static function approve(McpChange $change, User $by): void
    {
        self::assertStatus($change, 'pending');
        DB::transaction(function () use ($change, $by) {
            $change = McpChange::lockForUpdate()->findOrFail($change->id);
            self::assertStatus($change, 'pending');
            // التعديل مبني على حالة محددة (before): الحالية، أو «بعد» تعديل معلّق أقدم للهدف نفسه (base).
            // اعتماد الأحدث يشمل الأقدم المبني عليه فيُعتمدان معًا، واعتماد لقطة قديمة فوق ما تغيّر بعدها يُرفض حتى لا يضيع
            $earlier = $change->target_id && $change->before !== null
                ? McpChange::where('establishment_id', $change->establishment_id)->where('target_type', $change->target_type)->where('target_id', $change->target_id)
                    ->where('status', 'pending')->where('id', '<', $change->id)->orderBy('id')->lockForUpdate()->get()
                : collect();
            if ($change->before !== null && $change->target_id && ! in_array($change->target_type, self::LOG_ONLY, true)) {
                $now = self::current($change);
                $chain = $earlier->isNotEmpty() && $now == $earlier->first()->before;
                if ($now != $change->before && ! $chain) {
                    throw new RuntimeException(__('تغيّر هذا العنصر بعد التعديل، فلا يمكن اعتماده تلقائيًا. اطلب من المساعد إعادة التعديل.'));
                }
                $earlier = $chain ? $earlier : collect();
            }
            self::write($change, $change->after);
            $change->forceFill(['status' => 'applied', 'decided_by' => $by->id, 'decided_at' => now()])->save();
            $earlier->each(fn (McpChange $c) => $c->forceFill(['status' => 'applied', 'decided_by' => $by->id, 'decided_at' => now()])->save());
        });
    }

    public static function reject(McpChange $change, User $by): void
    {
        // بعد القفل: تعديل اعتُمد وطُبّق في اللحظة نفسها لا يُسجَّل «مرفوضًا» فيضيع التراجع عنه (BUG-4339)
        DB::transaction(function () use ($change, $by) {
            $locked = McpChange::lockForUpdate()->findOrFail($change->id);
            self::assertStatus($locked, 'pending');
            $locked->forceFill(['status' => 'rejected', 'decided_by' => $by->id, 'decided_at' => now()])->save();
        });
        $change->refresh();
    }

    /** التراجع يعيد «قبل»، بشرط ألا يكون الهدف قد تغيّر بعد التعديل (وإلا يضيع ما بعده) */
    public static function undo(McpChange $change, ?User $by = null): void
    {
        self::assertStatus($change, 'applied');
        if ($change->target_type === 'digital_codes') {
            throw new RuntimeException(__('الرموز المستوردة لا يُتراجع عنها من هنا: ألغِها من صفحة المنتج.'));
        }
        if (in_array($change->target_type, self::LOG_ONLY, true)) {
            throw new RuntimeException(__('هذا سجل للاطلاع، ولا يُتراجع عنه من هنا.'));
        }
        if (in_array($change->target_type, Actions::TYPES, true)) {
            DB::transaction(function () use ($change, $by) {
                $locked = McpChange::lockForUpdate()->findOrFail($change->id);
                self::assertStatus($locked, 'applied');
                Actions::undo($locked);
                $locked->forceFill(['status' => 'undone', 'decided_by' => $by?->id, 'decided_at' => now()])->save();
            });
            $change->refresh();

            return;
        }
        if ($change->target_type === 'store' && $change->before === null && OnlineOrder::where('online_store_id', $change->target_id)->exists()) {
            throw new RuntimeException(__('في المتجر طلبات، فلا يُحذف. أوقفه بدلًا من ذلك.'));
        }
        if (! self::unchangedSince($change)) {
            throw new RuntimeException(__('تغيّر هذا العنصر بعد التعديل، فلا يمكن التراجع عنه تلقائيًا.'));
        }
        DB::transaction(function () use ($change, $by) {
            self::write($change, $change->before);
            $change->forceFill(['status' => 'undone', 'decided_by' => $by?->id, 'decided_at' => now()])->save();
        });
    }

    /** رابط معاينة موقّع (ساعتان) لتعديل التصميم أو الصفحة قبل اعتماده */
    public static function previewUrl(McpChange $change): ?string
    {
        $store = match ($change->target_type) {
            'store_design' => OnlineStore::find($change->target_id),
            'page' => OnlineStore::find($change->after['online_store_id'] ?? 0),
            default => null,
        };

        return $store && $change->status === 'pending' ? URL::temporarySignedRoute('store.mcp-preview', now()->addHours(2), [$store->slug, $change->public_id]) : null;
    }

    private static function assertStatus(McpChange $change, string $status): void
    {
        if ($change->status !== $status) {
            throw new RuntimeException(__('حالة التعديل لا تسمح بهذا الإجراء.'));
        }
    }

    private static function unchangedSince(McpChange $change): bool
    {
        return self::current($change) == $change->after;
    }

    /** الحالة الحالية للهدف بالشكل المحفوظ في السجل (للمقارنة قبل التراجع) */
    private static function current(McpChange $change): ?array
    {
        $after = (array) $change->after;

        return match ($change->target_type) {
            'store_design' => OnlineStore::find($change->target_id)?->design,
            'theme' => Establishment::find($change->target_id)?->settings['theme'] ?? null,
            'logo' => ['logo' => Establishment::find($change->target_id)?->settings['invoice']['logo'] ?? null],
            'payments' => ($store = OnlineStore::find($change->target_id)) ? collect($after)->map(fn ($v, $m) => (bool) (StorePayments::setting($store, $m)['on'] ?? true))->all() : null,
            'categories_order' => Category::whereIn('id', array_keys($after))->pluck('sort', 'id')->map(fn ($s) => (int) $s)->all(),
            'order_form' => ($p = Product::withTemplates()->find($change->target_id)) ? ['order_form' => $p->order_form] : null,
            'modifier_group' => ($g = ModifierGroup::find($change->target_id)) ? self::modifierGroup($g) : null,
            'vehicle' => ($p = Product::withTemplates()->with('variants')->find($change->target_id)) ? ['head' => $p->vehicle, 'variants' => $p->variants->mapWithKeys(fn ($v) => [$v->id => $v->vehicle])->all()] : null,
            'vehicle_settings' => (array) (Establishment::find($change->target_id)?->settings['vehicles'] ?? []),
            'store_compare' => OnlineStore::find($change->target_id)?->compare_settings,
            'gifting_settings' => (array) (Establishment::find($change->target_id)?->settings['gifting'] ?? []),
            'branch_menu' => ['layout' => Branch::find($change->target_id)?->menu_layout],
            'menu_default' => (array) (Establishment::find($change->target_id)?->settings['menu_layout'] ?? []),
            'branch_menu_design' => ['design' => Branch::find($change->target_id)?->menu_design],
            'branch_brand' => ['brand' => Branch::find($change->target_id)?->brand],
            'store_marks' => ($st = OnlineStore::find($change->target_id)) ? StoreMarks::snapshot($st) : null,
            'menu_design' => (array) (Establishment::find($change->target_id)?->settings['menu_design'] ?? []),
            'prices' => Product::withTemplates()->where('establishment_id', $change->establishment_id)->whereIn('id', array_keys($after))->pluck('price', 'id')->map(fn ($v) => round((float) $v, 2))->all(),
            'reorder_levels' => self::reorderLevels(array_keys($after)),
            'establishment' => ($e = Establishment::find($change->target_id)) ? self::estPaths($e, array_keys($after)) : null,
            default => in_array($change->target_type, self::RAW_MODELS, true)
                ? (($m = self::MODELS[$change->target_type]::find($change->target_id)) ? self::raw($m, array_keys($after ?: (array) $change->before)) : null)
                : (($m = self::MODELS[$change->target_type]::find($change->target_id)) ? array_intersect_key(self::attributes($m), $after ?: array_flip(array_keys((array) $change->before))) : null),
        };
    }

    /** لقطة مجموعة الإضافات (TAS-3640): قواعدها وخياراتها بترتيبها والأصناف المربوطة (الآباء فقط) */
    public static function modifierGroup(ModifierGroup $g): array
    {
        return [
            'group' => ['name' => $g->name, 'name_en' => $g->name_en, 'min_select' => (int) $g->min_select, 'max_select' => $g->max_select, 'allow_qty' => (bool) $g->allow_qty, 'is_active' => (bool) $g->is_active],
            'options' => $g->options()->get()->map(fn ($o) => ['id' => $o->id, 'item_id' => $o->item_id, 'name' => $o->name, 'name_en' => $o->name_en, 'price' => round((float) $o->price, 2), 'is_default' => (bool) $o->is_default,
                'max_qty' => $o->max_qty, 'product_id' => $o->product_id, 'quantity' => $o->product_id ? round((float) $o->quantity, 4) : null])->all(),
            'products' => $g->products()->whereNull('products.parent_id')->pluck('products.id')->sort()->values()->all(),
        ];
    }

    /** يكتب لقطة المجموعة: null = حذف، والخيار بلا رقم أو برقم من غيرها يُنشأ، وما ليس في اللقطة يُحذف، والصنف الأب يُربط مع أحجامه */
    private static function writeModifierGroup(McpChange $change, ?array $state): void
    {
        $g = $change->target_id ? ModifierGroup::where('establishment_id', $change->establishment_id)->whereKey($change->target_id)->first() : null;
        if ($state === null) {
            $g?->delete();

            return;
        }
        if (! $g) {
            $g = ModifierGroup::create(['establishment_id' => $change->establishment_id, 'sort' => (int) ModifierGroup::where('establishment_id', $change->establishment_id)->max('sort') + 1] + $state['group']);
            $change->forceFill(['target_id' => $g->id])->save();
        } else {
            $g->update($state['group']);
        }
        $keep = [];
        foreach ($state['options'] as $n => $o) {
            $row = Arr::except($o, ['id']) + ['sort' => $n + 1];
            $opt = ! empty($o['id']) ? $g->options()->find($o['id']) : null;
            $opt ? $opt->update($row) : $opt = $g->options()->create($row);
            $keep[] = $opt->id;
        }
        $g->options()->whereNotIn('id', $keep)->delete();
        $ids = Product::linkable()->where('establishment_id', $change->establishment_id)->whereIn('id', $state['products'])->pluck('id');
        $g->products()->sync($ids->merge(Product::whereIn('parent_id', $ids)->pluck('id')));
        // عند النشر تُحفظ اللقطة بأرقام الخيارات الجديدة، فيعرف التراجع أنها لم تتغير بعده
        if ($state == $change->after) {
            $change->forceFill(['after' => self::modifierGroup($g)])->save();
        }
    }

    /** قيم السجل الخام لمفاتيح محددة (JSON مفكوك) */
    public static function raw($model, array $keys): array
    {
        return collect($model->getAttributes())->only($keys)->map(fn ($v, $k) => $model->hasCast($k, ['array', 'json']) && is_string($v) ? json_decode($v, true) : $v)->all();
    }

    /** قيم مسارات المنشأة: settings.a.b من الإعدادات، وغيرها أعمدة */
    public static function estPaths(Establishment $est, array $paths): array
    {
        $settings = $est->settings ?? [];

        return collect($paths)->mapWithKeys(fn ($p) => [$p => str_starts_with($p, 'settings.') ? data_get($settings, substr($p, 9)) : $est->getAttribute($p)])->all();
    }

    public static function applyEstPaths(Establishment $est, array $state): void
    {
        $settings = $est->settings ?? [];
        foreach ($state as $path => $value) {
            if (str_starts_with($path, 'settings.')) {
                $value === null ? Arr::forget($settings, substr($path, 9)) : data_set($settings, substr($path, 9), $value);
            } else {
                $est->setAttribute($path, $value);
            }
        }
        $est->setAttribute('settings', $settings);
    }

    /** حدود إعادة الطلب بمفاتيح "موقع:منتج" */
    public static function reorderLevels(array $keys): array
    {
        $out = [];
        foreach ($keys as $key) {
            [$loc, $prod] = array_map('intval', explode(':', $key));
            $v = DB::table('stock_levels')->where('location_id', $loc)->where('product_id', $prod)->value('reorder_level');
            $out[$key] = $v === null || (float) $v <= 0 ? null : round((float) $v, 3);
        }

        return $out;
    }

    private static function attributes($model): array
    {
        return collect($model->attributesToArray())->map(fn ($v) => is_float($v) ? round($v, 4) : $v)->all();
    }

    /** يكتب لقطة على الهدف: null = حذف (أو إيقاف المنتج الذي له حركة)، والسجل غير الموجود يُنشأ */
    private static function write(McpChange $change, ?array $state): void
    {
        if (in_array($change->target_type, Actions::TYPES, true)) {
            Actions::run($change); // يُستدعى بـ after عند النشر أو الاعتماد، والتراجع في undo

            return;
        }
        switch ($change->target_type) {
            case 'store_design':
                OnlineStore::whereKey($change->target_id)->firstOrFail()->forceFill(['design' => $state])->save();

                return;
            case 'theme':
                $est = Establishment::findOrFail($change->target_id);
                $settings = $est->settings ?? [];
                if ($state === null) {
                    unset($settings['theme']);
                } else {
                    $settings['theme'] = $state;
                }
                $est->update(['settings' => $settings]);

                return;
            case 'logo':
                $est = Establishment::findOrFail($change->target_id);
                $settings = $est->settings ?? [];
                $settings['invoice'] = array_merge($settings['invoice'] ?? [], ['logo' => $state['logo'] ?? null]);
                $est->update(['settings' => $settings]);

                return;
            case 'payments':
                $store = OnlineStore::whereKey($change->target_id)->firstOrFail();
                $settings = (array) ($store->payment_settings ?? []);
                foreach ((array) $state as $method => $on) {
                    $settings[$method] = ['on' => (bool) $on] + ($settings[$method] ?? []) + ['mode' => 'platform'];
                }
                $store->update(['payment_settings' => $settings]);

                return;
            case 'vehicle':
                $car = Product::withTemplates()->where('establishment_id', $change->establishment_id)->whereKey($change->target_id)->firstOrFail();
                $car->forceFill(['vehicle' => $state['head'] ?? null])->save();
                foreach ((array) ($state['variants'] ?? []) as $id => $v) {
                    Product::withTemplates()->where('parent_id', $car->id)->whereKey((int) $id)->first()?->forceFill(['vehicle' => $v ?: null])->save();
                }

                return;
            case 'vehicle_settings':
                $est = Establishment::whereKey($change->target_id)->firstOrFail();
                $settings = $est->settings ?? [];
                if ($state) {
                    $settings['vehicles'] = $state;
                } else {
                    unset($settings['vehicles']);
                }
                $est->forceFill(['settings' => $settings])->save();

                return;
            case 'branch_menu':
                Branch::whereKey($change->target_id)->firstOrFail()->forceFill(['menu_layout' => $state['layout'] ?? null])->save();

                return;
            case 'store_marks':
                StoreMarks::restore(OnlineStore::whereKey($change->target_id)->firstOrFail(), $state);

                return;
            case 'branch_brand':
                Branch::whereKey($change->target_id)->firstOrFail()->forceFill(['brand' => $state['brand'] ?? null])->save();

                return;
            case 'branch_menu_design':
                Branch::whereKey($change->target_id)->firstOrFail()->forceFill(['menu_design' => $state['design'] ?? null])->save();

                return;
            case 'menu_design':
                $est = Establishment::whereKey($change->target_id)->firstOrFail();
                $settings = $est->settings ?? [];
                if ($state) {
                    $settings['menu_design'] = $state;
                } else {
                    unset($settings['menu_design']);
                }
                $est->forceFill(['settings' => $settings])->save();

                return;
            case 'menu_default':
                $est = Establishment::whereKey($change->target_id)->firstOrFail();
                $settings = $est->settings ?? [];
                if ($state) {
                    $settings['menu_layout'] = $state;
                } else {
                    unset($settings['menu_layout']);
                }
                $est->forceFill(['settings' => $settings])->save();

                return;
            case 'gifting_settings':
                $est = Establishment::whereKey($change->target_id)->firstOrFail();
                $settings = $est->settings ?? [];
                if ($state) {
                    $settings['gifting'] = $state;
                } else {
                    unset($settings['gifting']);
                }
                $est->forceFill(['settings' => $settings])->save();

                return;
            case 'store_compare':
                OnlineStore::whereKey($change->target_id)->where('establishment_id', $change->establishment_id)->firstOrFail()->forceFill(['compare_settings' => $state])->save();

                return;
            case 'order_form':
                Product::withTemplates()->where('establishment_id', $change->establishment_id)->whereKey($change->target_id)->firstOrFail()->forceFill(['order_form' => $state['order_form'] ?? null])->save();

                return;
            case 'prices':
                foreach ((array) $state as $id => $price) {
                    Product::withTemplates()->where('establishment_id', $change->establishment_id)->whereKey((int) $id)->update(['price' => $price]);
                }

                return;
            case 'reorder_levels':
                foreach ((array) $state as $key => $level) {
                    [$loc, $prod] = array_map('intval', explode(':', $key));
                    DB::table('stock_levels')->updateOrInsert(['location_id' => $loc, 'product_id' => $prod], ['reorder_level' => $level ?? 0]);
                }

                return;
            case 'establishment':
                $est = Establishment::whereKey($change->target_id)->firstOrFail();
                self::applyEstPaths($est, (array) $state);
                $est->save();
                // تصميم بطاقة العميل: تتحدث البطاقات المضافة إلى المحافظ (وعند التراجع أيضًا)
                if (array_key_exists('settings.loyalty.card', (array) $state)) {
                    RefreshLoyaltyCards::dispatch($est->id, null)->afterCommit();
                }

                return;
            case 'modifier_group':
                self::writeModifierGroup($change, $state);

                return;
            case 'categories_order':
                foreach ((array) $state as $id => $sort) {
                    Category::where('establishment_id', $change->establishment_id)->whereKey($id)->update(['sort' => (int) $sort]);
                }

                return;
        }
        $class = self::MODELS[$change->target_type];
        $model = $change->target_id ? $class::where('id', $change->target_id)->first() : null;
        if ($state === null) {
            if ($model instanceof Product && DB::table('invoice_items')->where('product_id', $model->id)->exists()) {
                $model->update(['is_active' => false]); // منتج بيع فعلًا لا يُحذف، يُوقف
            } else {
                $model?->delete();
            }

            return;
        }
        if ($model) {
            $model->forceFill($state)->save();

            return;
        }
        $model = (new $class)->forceFill($state); // اللقطة فيها مالكها (establishment_id أو online_store_id)
        $model->save();
        $change->forceFill(['target_id' => $model->id])->save();
    }
}
