<?php

namespace App\Services;

use App\Models\Establishment;
use App\Models\OnlineStore;
use App\Models\StoreTheme;
use App\Models\StoreThemeVersion;
use App\Models\User;
use App\Support\CustomTheme;
use App\Support\StoreMotion;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * محرر المتجر والثيمات (TAS-3757).
 *
 * الثيم نسخة مسمّاة من تصميم المتجر (settings بشكل online_stores.design نفسه)، والمنشور واحد لكل متجر.
 * المحرر يحفظ في نسخة العمل فقط، والنشر ينسخها إلى التصميم الحي في معاملة واحدة ويسجّل نسخة للاستعادة.
 * ما يحرره المحرر فوق مفاتيح التصميم القائمة: ترتيب الأقسام وإظهارها لكل صفحة (sections للرئيسية بكل جهاز،
 * وlayouts لصفحات المنتج والقسم والسلة)، وأقسام من «صفحات المتجر» (StorePageBlocks) داخلها بمفتاح b:<id>،
 * وخيارات التصميم (options)، وألوان الهوية (brand)، والكود الخاص (code: CSS أو JavaScript بصلاحية مستقلة).
 * المعاينة قبل الحفظ: المسودة في الذاكرة المؤقتة لكل مستخدم وثيم، والمتجر يعرضها لمن يحمل رمز المحرر الموقّع (?editor=).
 */
class StoreThemes
{
    public const MAX_THEMES = 10;

    public const KEEP_VERSIONS = 20;

    /** الأقسام المضافة في الصفحة الواحدة */
    public const MAX_BLOCKS = 30;

    public const CSS_MAX = 51200;

    public const JS_MAX = 51200;

    public const TOKEN_HOURS = 6;

    /** أنواع أقسام «صفحات المتجر» المتاحة في المحرر (بلا العدّاد والاشتراك وزر الشراء الثابت: لها منطق صفحة الهبوط) */
    public const BLOCK_TYPES = ['hero', 'rich', 'image_text', 'gallery', 'products', 'features', 'steps', 'faq', 'cta', 'stats', 'testimonials', 'loyalty', 'divider', 'scene', 'hotspots', 'builder', 'shelf'];

    public const PAGES = ['home' => 'الصفحة الرئيسية', 'product' => 'صفحة المنتج', 'category' => 'صفحة القسم والبحث', 'cart' => 'السلة'];

    /** محتوى الصفحة الثابت في كل صفحة غير الرئيسية: الأقسام المضافة قبله أو بعده */
    public const MAIN_LABELS = ['product' => 'محتوى الصفحة: المنتج', 'category' => 'محتوى الصفحة: المنتجات والفلاتر', 'cart' => 'محتوى الصفحة: السلة والملخص'];

    public const OPTIONS = [
        'arabic_digits' => ['استخدام الأرقام العربية', 'تظهر الأسعار والكميات بالأرقام العربية (١٢٣) في الواجهة العربية.'],
        'protect' => ['حماية محتوى المتجر', 'تمنع تحديد النصوص ونسخها وحفظ الصور بالزر الأيمن. لا تمنع لقطة الشاشة.'],
        'breadcrumbs' => ['مسار التنقل', 'يظهر «الرئيسية / القسم / المنتج» أعلى صفحتي المنتج والقسم.'],
        'equal_heights' => ['توحيد ارتفاع بطاقات المنتجات', 'بطاقات الصف الواحد بارتفاع واحد، والسعر وزر السلة في أسفلها.'],
    ];

    public const OPTION_DEFAULTS = ['arabic_digits' => false, 'protect' => false, 'breadcrumbs' => true, 'equal_heights' => false];

    public const BRAND_KEYS = ['primary', 'secondary', 'primary_dark', 'secondary_dark'];

    /** شكل بطاقة المنتج في المحرر (TAS-4277): المفتاح وقائمة قيمه */
    public const CARD_KEYS = ['ratio' => OnlineStore::CARD_RATIOS, 'radius' => OnlineStore::CARD_RADIUS, 'frame' => OnlineStore::CARD_FRAMES, 'shadow' => OnlineStore::CARD_SHADOW,
        'cart' => OnlineStore::CARD_CART, 'align' => OnlineStore::CARD_ALIGN, 'actions' => OnlineStore::CARD_ACTIONS, 'btn' => StoreLook::CARD_BTN_STYLES, 'btn_shape' => StoreLook::CARD_BTN_SHAPES, 'fit' => StoreLook::CARD_FITS];

    /** شكل رأس الصفحة في المحرر */
    public const HEADER_SHAPE = ['logo' => StoreLook::LOGO_SIZES, 'logo_at' => StoreLook::LOGO_PLACES, 'name_size' => StoreLook::NAME_SIZES, 'account' => StoreLook::ACCOUNT_STYLES];

    /** صفحات المتجر التي يعمل فيها كود JavaScript الخاص: لا إتمام طلب ولا دفع ولا حساب العميل */
    public const JS_ROUTES = ['store.show', 'store.products', 'store.category', 'store.product', 'store.cart', 'store.page', 'store.search',
        'store.occasion', 'store.digital', 'store.branches', 'store.favorites', 'store.compare', 'store.recent', 'store.policies'];

    /** سبب نسخة منشورة */
    public const NOTES = ['initial' => 'التصميم قبل المحرر', 'publish' => 'نشر', 'restore' => 'استعادة نسخة سابقة'];

    /** ما حُذف من CSS عند التنقية: الرمز => الوصف */
    public const CSS_REMOVED = [
        'tag' => 'الرمز < ووسم </style>',
        'import' => '@import من مصدر غير https',
        'expression' => 'expression()',
        'behavior' => 'الخاصية behavior',
        'binding' => 'الخاصية -moz-binding',
        'url' => 'url() بعنوان javascript: أو data:text',
        'javascript' => 'javascript: وvbscript:',
    ];

    /** النشر نفسه يكتب التصميم الحي: لا يُنسخ إلى الثيم المنشور مرة أخرى */
    private static bool $publishing = false;

    // ─── الثيمات ───────────────────────────────────────────────

    /** الثيم المنشور، وأول زيارة تنقل التصميم الحي إلى ثيم منشور باسم «التصميم الحالي» */
    public static function ensure(OnlineStore $store, ?User $user = null): StoreTheme
    {
        if ($t = self::published($store)) {
            return $t;
        }

        return DB::transaction(function () use ($store, $user) {
            $live = OnlineStore::whereKey($store->id)->lockForUpdate()->firstOrFail();
            if ($t = self::published($store)) {
                return $t;
            }
            $t = StoreTheme::create(['online_store_id' => $store->id, 'name' => __('التصميم الحالي', [], 'ar'), 'status' => 'published',
                'settings' => (array) ($live->design ?? []), 'published_at' => now(), 'created_by' => $user?->id]);
            self::recordVersion($t, (array) $t->settings, 'initial', $user);

            return $t;
        });
    }

    public static function published(OnlineStore $store): ?StoreTheme
    {
        return StoreTheme::where('online_store_id', $store->id)->where('status', 'published')->first();
    }

    /** ثيم جديد: نسخة من المنشور الآن */
    public static function create(OnlineStore $store, string $name, User $user): StoreTheme
    {
        $base = self::ensure($store, $user);
        self::assertRoom($store);

        return StoreTheme::create(['online_store_id' => $store->id, 'name' => $name, 'status' => 'draft', 'settings' => (array) $base->settings, 'created_by' => $user->id]);
    }

    public static function duplicate(StoreTheme $theme, User $user): StoreTheme
    {
        self::assertRoom($theme->store);

        return StoreTheme::create(['online_store_id' => $theme->online_store_id, 'name' => mb_substr(__('نسخة من :name', ['name' => $theme->name]), 0, 80),
            'status' => 'draft', 'settings' => (array) $theme->settings, 'created_by' => $user->id]);
    }

    private static function assertRoom(OnlineStore $store): void
    {
        if (StoreTheme::where('online_store_id', $store->id)->count() >= self::MAX_THEMES) {
            throw ValidationException::withMessages(['name' => __('وصلت إلى الحد الأعلى للثيمات (:n). احذف مسودة لا تحتاجها.', ['n' => self::MAX_THEMES])]);
        }
    }

    public static function delete(StoreTheme $theme): void
    {
        if ($theme->isPublished()) {
            throw ValidationException::withMessages(['theme' => __('لا يُحذف الثيم المنشور. انشر ثيمًا آخر أولًا.')]);
        }
        $store = $theme->store;
        $theme->delete();
        self::pruneDesignImages($store, (array) $theme->settings);
    }

    /** يحفظ حالة المحرر في نسخة العمل (لا يمس المتجر الحي) */
    public static function save(StoreTheme $theme, array $state, User $user): StoreTheme
    {
        $theme->settings = self::applyEditor((array) $theme->settings, $state, Gate::forUser($user)->allows('store-code'));
        $theme->save();
        self::forgetDraft($theme, $user);

        return $theme;
    }

    /** النشر: نسخة العمل تصير التصميم الحي في معاملة واحدة، والثيم المنشور قبله يعود مسودة، وتُسجَّل نسخة */
    public static function publish(StoreTheme $theme, User $user, string $note = 'publish'): void
    {
        $before = [];
        DB::transaction(function () use ($theme, $user, $note, &$before) {
            $store = OnlineStore::whereKey($theme->online_store_id)->lockForUpdate()->firstOrFail();
            $before = (array) ($store->design ?? []);
            StoreTheme::where('online_store_id', $store->id)->where('id', '!=', $theme->id)->where('status', 'published')->update(['status' => 'draft']);
            $theme->forceFill(['status' => 'published', 'published_at' => now()])->save();
            self::$publishing = true;
            try {
                $store->update(['design' => (array) $theme->settings]);
            } finally {
                self::$publishing = false;
            }
            self::recordVersion($theme, (array) $theme->settings, $note, $user);
        });
        self::pruneDesignImages($theme->store, $before);
    }

    /** استعادة نسخة منشورة سابقة: تصير نسخة العمل، وتُنشر فورًا إن كان الثيم منشورًا */
    public static function restore(StoreTheme $theme, StoreThemeVersion $version, User $user): void
    {
        $theme->forceFill(['settings' => (array) $version->settings])->save();
        self::forgetDraft($theme, $user);
        if ($theme->isPublished()) {
            self::publish($theme, $user, 'restore');
        }
    }

    private static function recordVersion(StoreTheme $theme, array $settings, string $note, ?User $user): void
    {
        StoreThemeVersion::create(['store_theme_id' => $theme->id, 'online_store_id' => $theme->online_store_id, 'settings' => $settings, 'note' => $note, 'created_by' => $user?->id]);
        $keep = StoreThemeVersion::where('store_theme_id', $theme->id)->orderByDesc('id')->limit(self::KEEP_VERSIONS)->pluck('id');
        StoreThemeVersion::where('store_theme_id', $theme->id)->whereNotIn('id', $keep)->delete();
    }

    /** هل في نسخة العمل ما لم يُنشر بعد (للثيم المنشور) */
    public static function hasUnpublished(StoreTheme $theme): bool
    {
        return $theme->isPublished() && (array) $theme->settings != (array) ($theme->store->design ?? []);
    }

    /**
     * تعديل التصميم الحي من خارج المحرر (صفحة التصميم، والمساعد الذكي…): يُنسخ إلى الثيم المنشور كل مفتاح تغيّر،
     * فلا يعيد النشر القادم ما غيّره التاجر هناك. ما لم يتغيّر يبقى كما هو في نسخة العمل.
     */
    public static function mirror(OnlineStore $store, array $before, array $after): void
    {
        if (self::$publishing || ! ($theme = self::published($store))) {
            return;
        }
        $settings = (array) $theme->settings;
        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $k) {
            if ($k === 'devices') {
                foreach (array_unique([...array_keys((array) ($before['devices'] ?? [])), ...array_keys((array) ($after['devices'] ?? []))]) as $d) {
                    $b = (array) ($before['devices'][$d] ?? []);
                    $a = (array) ($after['devices'][$d] ?? []);
                    foreach (array_unique([...array_keys($b), ...array_keys($a)]) as $dk) {
                        if (($b[$dk] ?? null) != ($a[$dk] ?? null)) {
                            if (array_key_exists($dk, $a)) {
                                $settings['devices'][$d][$dk] = $a[$dk];
                            } else {
                                unset($settings['devices'][$d][$dk]);
                            }
                        }
                    }
                    if (! array_key_exists($d, (array) ($after['devices'] ?? []))) {
                        unset($settings['devices'][$d]);
                    }
                }
                if (empty($settings['devices'])) {
                    unset($settings['devices']);
                }

                continue;
            }
            if (($before[$k] ?? null) != ($after[$k] ?? null)) {
                if (array_key_exists($k, $after)) {
                    $settings[$k] = $after[$k];
                } else {
                    unset($settings[$k]);
                }
            }
        }
        $theme->forceFill(['settings' => $settings])->saveQuietly();
    }

    // ─── الصور ─────────────────────────────────────────────────

    /** صور يستعملها ثيم أو نسخة منشورة لهذا المتجر: لا تُحذف من القرص وإن خرجت من التصميم الحي */
    public static function keptImages(OnlineStore $store): array
    {
        $out = [];
        foreach ([StoreTheme::where('online_store_id', $store->id)->pluck('settings'), StoreThemeVersion::where('online_store_id', $store->id)->pluck('settings')] as $list) {
            foreach ($list as $s) {
                array_push($out, ...$store->designImages((array) $s));
            }
        }

        return array_values(array_unique($out));
    }

    /** صور الأقسام المضافة (store-pages/) في تصاميم متاجر المنشأة الحية وثيماتها ونسخها */
    public static function blockImages(int $establishmentId): array
    {
        $ids = OnlineStore::where('establishment_id', $establishmentId)->pluck('id');
        $out = [];
        foreach ([OnlineStore::whereIn('id', $ids)->pluck('design'), StoreTheme::whereIn('online_store_id', $ids)->pluck('settings'), StoreThemeVersion::whereIn('online_store_id', $ids)->pluck('settings')] as $list) {
            foreach ($list as $s) {
                array_push($out, ...StorePageBlocks::imagesIn((array) (is_string($s) ? json_decode($s, true) : $s)));
            }
        }

        return array_values(array_unique($out));
    }

    /** يحذف صور تصميم سابق لم يعد يستعملها التصميم الحي ولا ثيم ولا نسخة (صور الأقسام لها تنظيفها في StorePageBlocks) */
    private static function pruneDesignImages(OnlineStore $store, array $before): void
    {
        $store->refresh();
        $gone = array_diff($store->designImages($before), $store->designImages(), self::keptImages($store));
        $gone = array_filter($gone, fn ($p) => ! str_starts_with($p, 'store-pages/'));
        if ($gone) {
            Storage::disk('local')->delete(array_values($gone));
        }
    }

    // ─── المعاينة قبل الحفظ ────────────────────────────────────

    /** رمز المحرر الموقّع: يفتح المتجر بمسودة الثيم لهذا المستخدم ساعات محدودة، ولو على نطاق المتجر الخاص بلا جلسة */
    public static function token(StoreTheme $theme, User $user): string
    {
        $p = rtrim(strtr(base64_encode(json_encode(['t' => $theme->id, 'u' => $user->id, 'e' => now()->addHours(self::TOKEN_HOURS)->timestamp])), '+/', '-_'), '=');

        return $p.'.'.hash_hmac('sha256', 'store-editor|'.$p, (string) config('app.key'));
    }

    /** @return array{theme: StoreTheme, user: User}|null */
    public static function verify(OnlineStore $store, mixed $token): ?array
    {
        if (! is_string($token) || strlen($token) > 400 || substr_count($token, '.') !== 1) {
            return null;
        }
        [$p, $sig] = explode('.', $token);
        if (! hash_equals(hash_hmac('sha256', 'store-editor|'.$p, (string) config('app.key')), $sig)) {
            return null;
        }
        $data = json_decode((string) base64_decode(strtr($p, '-_', '+/')), true);
        if (! is_array($data) || ($data['e'] ?? 0) < now()->timestamp) {
            return null;
        }
        $theme = StoreTheme::where('id', (int) ($data['t'] ?? 0))->where('online_store_id', $store->id)->first();
        $user = User::find((int) ($data['u'] ?? 0));
        if (! $theme || ! $user || ! ($user->is_active ?? true) || (int) $user->establishment_id !== (int) $store->establishment_id || ! Gate::forUser($user)->allows('settings')) {
            return null;
        }

        return ['theme' => $theme, 'user' => $user];
    }

    /** يطبّق المسودة على المتجر في الذاكرة لهذا الطلب إن حمل رمز محرر صالحًا */
    public static function startPreview(OnlineStore $store, Request $request): void
    {
        if (! $request->query->has('editor') || ! ($v = self::verify($store, $request->query('editor')))) {
            return;
        }
        $store->design = Cache::get(self::draftKey($v['theme'], $v['user'])) ?? (array) $v['theme']->settings;
        $store->syncOriginalAttribute('design');
        $request->attributes->set('store_editor', ['theme' => $v['theme']->public_id, 'token' => (string) $request->query('editor'), 'store' => $store->id]);
    }

    /** طلب داخل معاينة المحرر (لا يُعد زيارة، ولا يُفهرس، ويحمل سكربت المحرر) */
    public static function editing(?Request $request = null): ?array
    {
        return ($request ?? request())?->attributes->get('store_editor');
    }

    public static function draftKey(StoreTheme $theme, User $user): string
    {
        return 'store-theme-draft:'.$theme->id.':'.$user->id;
    }

    public static function putDraft(StoreTheme $theme, User $user, array $settings): void
    {
        Cache::put(self::draftKey($theme, $user), $settings, now()->addHours(self::TOKEN_HOURS));
    }

    public static function forgetDraft(StoreTheme $theme, User $user): void
    {
        Cache::forget(self::draftKey($theme, $user));
    }

    /** أنماط المسودة التي تتغيّر فورًا في المعاينة بلا إعادة تحميل: الخط والألوان والخيارات والكود */
    public static function cssParts(OnlineStore $store, array $settings, string $device): array
    {
        $s = clone $store;
        $s->design = $settings;
        $d = $s->designed($device);

        return ['store-look' => StoreLook::css($d, $s), 'store-brand' => self::brandCss($d, $store->establishment), 'store-options' => self::optionsCss($d), 'store-custom-css' => $d['code']['css']];
    }

    // ─── التطبيع (يقرؤه designed() والمحرر) ───────────────────

    public static function options(array $d): array
    {
        $o = (array) ($d['options'] ?? []);

        return collect(self::OPTION_DEFAULTS)->map(fn ($def, $k) => (bool) ($o[$k] ?? $def))->all();
    }

    public static function brand(array $d): array
    {
        $b = (array) ($d['brand'] ?? []);

        return collect(self::BRAND_KEYS)->mapWithKeys(fn ($k) => [$k => StoreLook::color($b[$k] ?? null)])->all();
    }

    public static function code(array $d): array
    {
        $c = (array) ($d['code'] ?? []);

        return ['css' => is_string($c['css'] ?? null) ? $c['css'] : '', 'js' => is_string($c['js'] ?? null) ? $c['js'] : '', 'js_on' => (bool) ($c['js_on'] ?? false)];
    }

    /** أقسام صفحات المنتج والقسم والسلة: «محتوى الصفحة» مرة واحدة، والأقسام المضافة قبله أو بعده */
    public static function layouts(array $d): array
    {
        $out = [];
        foreach (array_keys(self::MAIN_LABELS) as $page) {
            $list = [];
            $main = false;
            $seen = [];
            foreach ((array) ($d['layouts'][$page] ?? []) as $e) {
                $e = (array) $e;
                if (($e['key'] ?? '') === 'main') {
                    if (! $main) {
                        $list[] = ['key' => 'main'];
                        $main = true;
                    }

                    continue;
                }
                if (($n = self::entry($e)) && isset($n['block']) && ! isset($seen[$n['key']]) && count($seen) < self::MAX_BLOCKS) {
                    $seen[$n['key']] = true;
                    $list[] = $n;
                }
            }
            if (! $main) {
                array_unshift($list, ['key' => 'main']);
            }
            $out[$page] = $list;
        }

        return $out;
    }

    /** قائمة أقسام الرئيسية كاملة: المحفوظة بترتيبها، ثم الأقسام الأساسية الناقصة (والبنرات الإعلانية بعد البنرات كما في designed) */
    public static function sectionList(array $raw): array
    {
        $out = [];
        $seen = [];
        foreach ($raw as $e) {
            if (($n = self::entry((array) $e)) && ! isset($seen[$n['key']]) && $n['key'] !== 'main') {
                $seen[$n['key']] = true;
                $out[] = $n;
            }
        }
        $hadSaved = (bool) $out;
        foreach (array_keys(OnlineStore::SECTIONS) as $k) {
            if (isset($seen[$k])) {
                continue;
            }
            $n = self::entry(['key' => $k]);
            $at = $k === 'promos' && $hadSaved ? array_search('banners', array_column($out, 'key'), true) : false;
            $at === false ? $out[] = $n : array_splice($out, $at + 1, 0, [$n]);
            $seen[$k] = true;
        }

        return $out;
    }

    /** عنصر في قائمة الأقسام: قسم أساسي {key, on, removed, title…} أو قسم مضاف {key: b:<id>, on, block} */
    public static function entry(array $e): ?array
    {
        $key = (string) ($e['key'] ?? '');
        $str = fn ($v, $max) => is_scalar($v) && trim((string) $v) !== '' ? mb_substr(trim((string) $v), 0, $max) : null;
        if (isset(OnlineStore::SECTIONS[$key])) {
            $removed = (bool) ($e['removed'] ?? false);

            return ['key' => $key, 'on' => ! $removed && (bool) ($e['on'] ?? ! in_array($key, OnlineStore::SECTIONS_OFF, true)), 'removed' => $removed,
                'title' => $str($e['title'] ?? null, 60), 'title_en' => $str($e['title_en'] ?? null, 60),
                'subtitle' => $str($e['subtitle'] ?? null, 120), 'subtitle_en' => $str($e['subtitle_en'] ?? null, 120)];
        }
        if ($key === 'main') {
            return ['key' => 'main'];
        }
        if (isset($e['block']) && ($block = self::block($e['block']))) {
            return ['key' => 'b:'.$block['id'], 'on' => (bool) ($e['on'] ?? true), 'block' => $block];
        }

        return null;
    }

    public static function block(mixed $b): ?array
    {
        if (! is_array($b) || ! in_array($b['type'] ?? null, self::BLOCK_TYPES, true)) {
            return null;
        }

        return StorePageBlocks::normalize([$b])[0] ?? null;
    }

    // ─── حالة المحرر ───────────────────────────────────────────

    /** ما يقرؤه المحرر من نسخة العمل */
    public static function editorState(OnlineStore $store, array $s): array
    {
        $sections = ['base' => self::sectionList((array) ($s['sections'] ?? []))];
        foreach (array_keys(OnlineStore::DESIGN_DEVICES) as $d) {
            $sections[$d] = isset($s['devices'][$d]['sections']) ? self::sectionList((array) $s['devices'][$d]['sections']) : null;
        }
        $st = clone $store;
        $st->design = $s;
        $groups = ((array) ($s['footer'] ?? []))['groups'] ?? [['title' => __('روابط مهمة', [], 'ar'), 'title_en' => __('روابط مهمة', [], 'en'), 'links' => [['kind' => 'policies'], ['kind' => 'privacy'], ['kind' => 'terms']]]];

        return [
            'sections' => $sections,
            'layouts' => self::layouts($s),
            'options' => self::options($s),
            'brand' => self::brand($s),
            'style' => Arr::only(StoreLook::style((array) ($s['style'] ?? [])), ['font', 'scale', 'heading', 'mode', 'bg', 'bg_dark', 'head_align', 'more_at',
                'reveal', 'cursor', 'counter', 'font_head', 'weight', 'radius', 'shadow', 'space', 'gradient', 'motion']),
            'header' => Arr::only(StoreLook::header((array) ($s['header'] ?? [])), ['bg', 'fg', 'bg_dark', 'fg_dark', ...array_keys(self::HEADER_SHAPE)]),
            'fit' => StoreLook::card((array) ($s['listing']['card'] ?? []))['fit'],
            // شكل البطاقة وشريط التنقل وصفحة المنتج (TAS-4277)
            'card' => Arr::only(OnlineStore::cardDesign((array) ($s['listing']['card'] ?? [])), array_keys(self::CARD_KEYS)),
            'nav' => ['style' => $st->designed(null)['bottomnav']['style'], 'labels' => $st->designed(null)['bottomnav']['labels']],
            'pdp' => Arr::only(OnlineStore::pdpDesign((array) ($s['pdp'] ?? [])), ['open', 'zoom', 'lightbox']),
            'footer_groups' => array_values((array) $groups),
            'code' => self::code($s),
            'own_font' => StoreLook::fontFile($s['style']['font_file'] ?? null) !== null,
        ];
    }

    /**
     * يطبّق حالة المحرر على نسخة العمل: المفاتيح التي يحررها المحرر فقط، والباقي (البنرات والصور والسلة…) يبقى كما هو.
     * footer_groups تصل مطبّعة من الكونترولر، والكود يُقبل فقط ممن له صلاحية store-code.
     */
    public static function applyEditor(array $old, array $state, bool $canCode): array
    {
        $s = $old;
        $sec = (array) ($state['sections'] ?? []);
        if (isset($sec['base'])) {
            $s['sections'] = self::storeList((array) $sec['base']);
        }
        foreach (array_keys(OnlineStore::DESIGN_DEVICES) as $d) {
            if (! array_key_exists($d, $sec)) {
                continue;
            }
            if ($sec[$d] === null) {
                unset($s['devices'][$d]['sections']);
                if (empty($s['devices'][$d])) {
                    unset($s['devices'][$d]);
                }
            } else {
                $s['devices'][$d]['sections'] = self::storeList((array) $sec[$d]);
            }
        }
        if (array_key_exists('devices', $s) && empty($s['devices'])) {
            unset($s['devices']);
        }
        if (isset($state['layouts'])) {
            foreach ((array) $state['layouts'] as $page => $list) {
                if (count(array_filter((array) $list, fn ($e) => isset($e['block']))) > self::MAX_BLOCKS) {
                    throw ValidationException::withMessages(['layouts' => __('الأقسام المضافة في الصفحة الواحدة حتى :n.', ['n' => self::MAX_BLOCKS])]);
                }
            }
            $s['layouts'] = self::layouts(['layouts' => (array) $state['layouts']]);
        }
        if (isset($state['options'])) {
            $s['options'] = self::options(['options' => (array) $state['options']]);
        }
        if (isset($state['brand'])) {
            $s['brand'] = array_filter(self::brand(['brand' => (array) $state['brand']]));
        }
        if (isset($state['style'])) {
            $in = (array) $state['style'];
            $style = (array) ($old['style'] ?? []);
            $hasFile = StoreLook::fontFile($style['font_file'] ?? null) !== null;
            $style['font'] = isset(CustomTheme::FONTS[$in['font'] ?? '']) || (($in['font'] ?? null) === 'custom' && $hasFile) ? $in['font'] : null;
            $style['font_head'] = isset(CustomTheme::FONTS[$in['font_head'] ?? '']) || (($in['font_head'] ?? null) === 'custom' && $hasFile) ? $in['font_head'] : null;
            foreach (['scale' => StoreLook::TEXT_SCALES, 'heading' => StoreLook::HEADING_SIZES, 'mode' => StoreLook::THEME_MODES, 'head_align' => StoreLook::HEAD_ALIGN, 'more_at' => StoreLook::MORE_PLACES,
                'reveal' => StoreMotion::REVEALS, 'cursor' => StoreMotion::CURSORS, 'counter' => StoreMotion::COUNTERS,
                'weight' => StoreLook::HEAD_WEIGHTS, 'radius' => StoreLook::UI_RADIUS, 'shadow' => StoreLook::UI_SHADOWS, 'space' => StoreLook::SPACES, 'gradient' => StoreLook::GRADIENTS, 'motion' => StoreLook::MOTION_LEVELS] as $k => $list) {
                if (isset($list[$in[$k] ?? ''])) {
                    $style[$k] = $in[$k];
                }
            }
            foreach (['bg', 'bg_dark'] as $k) {
                $style[$k] = StoreLook::color($in[$k] ?? null);
            }
            $s['style'] = $style;
        }
        if (isset($state['header'])) {
            $colors = collect(['bg', 'fg', 'bg_dark', 'fg_dark'])->mapWithKeys(fn ($k) => [$k => StoreLook::color($state['header'][$k] ?? null)])->all();
            // شكل الرأس (TAS-4277): الشعار وموضعه وحجم الاسم وزر الحساب، من قوائمها فقط
            foreach (self::HEADER_SHAPE as $k => $list) {
                if (isset($list[$state['header'][$k] ?? ''])) {
                    $colors[$k] = $state['header'][$k];
                }
            }
            $s['header'] = $colors + (array) ($old['header'] ?? []);
            foreach (array_keys((array) ($s['devices'] ?? [])) as $d) {
                if (isset($s['devices'][$d]['header'])) {
                    $s['devices'][$d]['header'] = $colors + (array) $s['devices'][$d]['header'];
                }
            }
        }
        if (isset($state['card'])) {
            $card = [];
            foreach (self::CARD_KEYS as $k => $list) {
                if (isset($list[$state['card'][$k] ?? ''])) {
                    $card[$k] = $state['card'][$k];
                }
            }
            // fit القديم يبقى هو المعتمد لمن يرسله (المحرر يرسل الاثنين بالقيمة نفسها)
            if (isset(StoreLook::CARD_FITS[$state['fit'] ?? ''])) {
                unset($card['fit']);
            }
            $s = self::applyEverywhere($s, ['listing', 'card'], $card);
        }
        if (isset($state['nav'])) {
            $nav = isset(OnlineStore::NAV_STYLES[$state['nav']['style'] ?? '']) ? ['style' => $state['nav']['style']] : [];
            if (array_key_exists('labels', (array) $state['nav'])) {
                $nav['labels'] = (bool) $state['nav']['labels'];
            }
            $s = self::applyEverywhere($s, ['bottomnav'], $nav);
        }
        if (isset($state['pdp'])) {
            $pdp = isset(OnlineStore::PDP_OPEN[$state['pdp']['open'] ?? '']) ? ['open' => $state['pdp']['open']] : [];
            foreach (['zoom', 'lightbox'] as $k) {
                if (array_key_exists($k, (array) $state['pdp'])) {
                    $pdp[$k] = (bool) $state['pdp'][$k];
                }
            }
            $s = self::applyEverywhere($s, ['pdp'], $pdp);
        }
        if (isset(StoreLook::CARD_FITS[$state['fit'] ?? ''])) {
            $s['listing']['card']['fit'] = $state['fit'];
            foreach (array_keys((array) ($s['devices'] ?? [])) as $d) {
                if (isset($s['devices'][$d]['listing'])) {
                    $s['devices'][$d]['listing']['card']['fit'] = $state['fit'];
                }
            }
        }
        if (array_key_exists('footer_groups', $state) && is_array($state['footer_groups'])) {
            $s['footer'] = ['groups' => array_values($state['footer_groups'])] + (array) ($old['footer'] ?? []);
        }
        if ($canCode && isset($state['code'])) {
            $c = (array) $state['code'];
            [$css] = self::sanitizeCss((string) ($c['css'] ?? ''));
            $s['code'] = ['css' => $css, 'js' => trim((string) ($c['js'] ?? '')), 'js_on' => (bool) ($c['js_on'] ?? false)];
        }

        return $s;
    }

    /** يكتب القيم في التصميم الأساسي وفي نسخ الأجهزة التي لها المفتاح نفسه، فتظهر على كل جهاز كما اختارها التاجر */
    private static function applyEverywhere(array $s, array $path, array $values): array
    {
        if (! $values) {
            return $s;
        }
        $set = function (array $d) use ($path, $values) {
            $cur = (array) Arr::get($d, implode('.', $path), []);
            Arr::set($d, implode('.', $path), $values + $cur);

            return $d;
        };
        $s = $set($s);
        foreach (array_keys((array) ($s['devices'] ?? [])) as $d) {
            if (Arr::has($s['devices'][$d], $path[0]) && is_array($s['devices'][$d][$path[0]])) {
                $s['devices'][$d] = $set($s['devices'][$d]);
            }
        }

        return $s;
    }

    /** قائمة الأقسام بصيغة الحفظ (الأساسية بعناوينها، والمضافة بمحتواها) */
    private static function storeList(array $list): array
    {
        $entries = array_values(array_filter(array_map(fn ($e) => self::entry((array) $e), $list)));
        if (count(array_filter($entries, fn ($e) => isset($e['block']))) > self::MAX_BLOCKS) {
            throw ValidationException::withMessages(['sections' => __('الأقسام المضافة في الصفحة الواحدة حتى :n.', ['n' => self::MAX_BLOCKS])]);
        }

        return array_map(fn ($e) => isset($e['block']) ? $e : array_filter($e, fn ($v, $k) => $v !== null && ($k !== 'removed' || $v), ARRAY_FILTER_USE_BOTH), self::sectionList($entries));
    }

    // ─── أنماط المتجر ──────────────────────────────────────────

    /** ألوان الهوية الخاصة بالمتجر فوق «الألوان والخط»: سلّم الألوان كله يُحسب من جديد كما في تخصيص المظهر */
    public static function brandCss(array $design, ?Establishment $est): string
    {
        $b = $design['brand'] ?? [];
        if (! array_filter($b)) {
            return '';
        }
        $t = CustomTheme::settingsFor($est, 'store');
        foreach (['primary', 'secondary'] as $k) {
            if ($b[$k]) {
                $t['light'][$k] = $b[$k];
            }
            if ($b[$k.'_dark']) {
                $t['dark'][$k] = $b[$k.'_dark'];
            }
        }
        $t['font'] = 'cairo'; // الخط من «هوية المتجر» في style

        return implode("\n", CustomTheme::tokensCss($t));
    }

    public static function optionsCss(array $design): string
    {
        $o = $design['options'];
        $out = [];
        if (! $o['breadcrumbs']) {
            $out[] = '[data-crumbs]{display:none!important}';
        }
        if ($o['equal_heights']) {
            $out[] = '.store-card{height:100%}.store-card-body>div:has(>[data-card-price-row]){margin-top:auto}';
        }
        if ($o['protect']) {
            $out[] = 'body[data-store-body]{-webkit-user-select:none;user-select:none;-webkit-touch-callout:none}body[data-store-body] :is(input,textarea,select,[contenteditable]){-webkit-user-select:text;user-select:text}body[data-store-body] img{-webkit-user-drag:none}';
        }

        return implode("\n", $out);
    }

    /** هل يُحقن كود JavaScript الخاص في هذا الطلب */
    public static function jsAllowed(array $design, ?Request $request = null): bool
    {
        $request ??= request();
        $c = $design['code'];

        return $c['js_on'] && trim($c['js']) !== '' && config('app.store_custom_js', true) && ! CustomTheme::off($request)
            && $request->route()?->named(...self::JS_ROUTES) && ! OnlineStore::embedded();
    }

    /** نص السكربت داخل وسم script: لا يُغلق الوسم من داخله */
    public static function jsOut(string $js): string
    {
        return str_ireplace(['</script', '<!--'], ['<\/script', '<\!--'], $js);
    }

    /**
     * تنقية CSS الخاص: يُحذف ما قد يشغّل كودًا أو يُغلق وسم النمط، والباقي يبقى كما كتبه التاجر.
     *
     * @return array{0: string, 1: list<string>} النص بعد التنقية، ورموز ما حُذف (CSS_REMOVED)
     */
    public static function sanitizeCss(string $css): array
    {
        $css = str_replace("\0", '', $css);
        // التعليقات تُحذف كي لا تُقسم بها كلمة ممنوعة (expr/**/ession)
        $css = (string) preg_replace('#/\*.*?(\*/|$)#s', '', $css);
        // ترميز الحروف اللاتينية بالشرطة المائلة (\65 = e) يُفك قبل الفحص، وتبقى رموز الخطوط (\f101) كما هي
        // (الأرقام المرمّزة تبقى: .\31 0 محدد صحيح)
        $css = (string) preg_replace_callback('/\\\\([0-9a-fA-F]{1,6})\s?/', fn ($m) => ($c = hexdec($m[1])) < 0x7F && (ctype_alpha(chr($c)) || in_array(chr($c), [':', '(', '<', '@', '-'], true)) ? chr($c) : $m[0], $css);
        $css = (string) preg_replace('/\\\\([g-zG-Z():])/', '$1', $css);
        $removed = [];
        foreach ([
            '#<\s*/?\s*style[^>]*>?#i' => 'tag',
            '#<#' => 'tag',
            '#@import\s+(?!(url\(\s*)?[\'"]?https://)[^;]*;?#i' => 'import',
            '#[^;{}]*expression\s*\([^;{}]*;?#i' => 'expression',
            '#[^;{}]*(?<![\w-])behavior\s*:[^;{}]*;?#i' => 'behavior',
            '#[^;{}]*-moz-binding\s*:[^;{}]*;?#i' => 'binding',
            '#[^;{}]*url\(\s*[\'"]?\s*(javascript|vbscript|data\s*:\s*text)[^;{}]*;?#i' => 'url',
            '#[^;{}]*(javascript|vbscript)\s*:[^;{}]*;?#i' => 'javascript',
        ] as $re => $code) {
            $css = (string) preg_replace($re, '', $css, -1, $n);
            if ($n) {
                $removed[] = $code;
            }
        }

        return [trim($css), array_values(array_unique($removed))];
    }
}
