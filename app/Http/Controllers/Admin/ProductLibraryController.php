<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductLibrary;
use App\Models\ProductLibraryItem;
use App\Services\LibraryImport\OpenFoodFacts;
use App\Support\ActivityCatalog;
use App\Support\ProductImage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * مكتبات المنتجات الجاهزة في لوحة المنصة (TAS-2978): مكتبة لكل نشاط، وأصنافها بأسعارها المقترحة،
 * والاستيراد من ملف CSV (يحدّث الصنف الموجود بالباركود أو بالاسم)، وصورة لكل صنف.
 */
class ProductLibraryController extends Controller
{
    /** أعمدة ملف الاستيراد بالترتيب (الصف الأول عناوين بهذه الأسماء أو بالعربية) */
    public const COLUMNS = [
        'name' => ['name', 'الاسم'], 'name_en' => ['name_en', 'الاسم بالإنجليزية'], 'barcode' => ['barcode', 'الباركود'],
        'category' => ['category', 'التصنيف'], 'category_en' => ['category_en', 'التصنيف بالإنجليزية'], 'size' => ['size', 'الحجم'],
        'unit' => ['unit', 'الوحدة'], 'price' => ['price', 'السعر'], 'image' => ['image', 'الصورة'],
    ];

    public function index(): View
    {
        return view('admin.libraries', [
            'libraries' => ProductLibrary::query()->withCount('items')->withSum('items', 'adopted')->withMax('items', 'updated_at')->orderBy('id')->get(),
            'hasOff' => ProductLibrary::query()->where('key', OpenFoodFacts::KEY)->exists(),
            'kinds' => ActivityCatalog::kinds(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $library = ProductLibrary::create($this->validated($request) + ['key' => Str::lower(Str::random(8))]);

        return redirect()->route('admin.libraries.show', $library)->with('status', __('أُنشئت مكتبة «:name». أضف أصنافها أو استوردها من ملف.', ['name' => $library->name]));
    }

    public function update(Request $request, ProductLibrary $library): RedirectResponse
    {
        $library->update($this->validated($request));

        return back()->with('status', __('حُفظت مكتبة «:name».', ['name' => $library->name]));
    }

    public function show(Request $request, ProductLibrary $library): View
    {
        $q = trim((string) $request->query('q'));
        $items = $library->items()
            ->when($q !== '', fn ($x) => preg_match('/^\d{6,}$/', $q) ? $x->where('barcode', $q)
                : $x->where('search', 'like', '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], ProductLibraryItem::fold($q)).'%'))
            ->orderBy('category')->orderBy('name')->paginate(50)->withQueryString();

        return view('admin.library', ['library' => $library, 'items' => $items, 'q' => $q, 'kinds' => ActivityCatalog::kinds(), 'columns' => self::COLUMNS]);
    }

    /**
     * دفعة من استيراد Open Food Facts الآن (TAS-2983): تُنشئ المكتبة أول مرة، وتكمل من حيث توقف الاستيراد المجدول
     * (أمر library:import-off كل ساعة من 01:00 إلى 06:00). الدفعة صغيرة لتنتهي داخل الطلب.
     */
    public function sync(OpenFoodFacts $off): RedirectResponse
    {
        try {
            $r = $off->run(5);
        } catch (\Throwable $e) {
            $off->fail($e->getMessage());

            return redirect()->route('admin.libraries.show', $off->library())->with('error', __('تعذّر الاتصال بـ Open Food Facts. تُعاد المحاولة في الاستيراد المجدول.'));
        }

        return redirect()->route('admin.libraries.show', $r['library'])->with('status', $r['done']
            ? __('اكتمل التحديث: أُضيف :a، وحُدِّث :u. في المكتبة :n صنفًا.', ['a' => $r['added'], 'u' => $r['updated'], 'n' => number_format($r['items'])])
            : __('استُورِدت دفعة: في المكتبة :n صنفًا حتى الآن، ويكمل الاستيراد المجدول الباقي ليلًا.', ['n' => number_format($r['items'])]));
    }

    public function storeItem(Request $request, ProductLibrary $library): RedirectResponse
    {
        $item = $library->items()->create($this->itemData($request));
        $this->image($request, $item);

        return back()->with('status', __('أُضيف «:name» إلى المكتبة.', ['name' => $item->name]));
    }

    public function updateItem(Request $request, ProductLibrary $library, ProductLibraryItem $item): RedirectResponse
    {
        abort_unless($item->product_library_id === $library->id, 404);
        $item->update($this->itemData($request, $item));
        $this->image($request, $item);

        return back()->with('status', __('حُفظ «:name».', ['name' => $item->name]));
    }

    public function destroyItem(ProductLibrary $library, ProductLibraryItem $item): RedirectResponse
    {
        abort_unless($item->product_library_id === $library->id, 404);
        if ($item->image_path) {
            Storage::disk('local')->delete($item->image_path);
        }
        $item->delete();

        return back()->with('status', __('حُذف «:name» من المكتبة. الأصناف التي أضافتها المتاجر منه تبقى عندها.', ['name' => $item->name]));
    }

    /**
     * الاستيراد من CSV (UTF-8، والفاصلة أو الفاصلة المنقوطة): صف عناوين ثم صنف في كل صف.
     * الصنف الموجود (بالباركود، وإلا بالاسم) يُحدَّث، والصورة من رابط https تُنزَّل وتُحفظ WebP.
     */
    public function import(Request $request, ProductLibrary $library): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:5120', 'mimes:csv,txt']], [], ['file' => __('الملف')]);
        $text = (string) file_get_contents($request->file('file')->getRealPath());
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
        $lines = preg_split('/\r\n|\r|\n/', trim($text));
        $sep = substr_count($lines[0] ?? '', ';') > substr_count($lines[0] ?? '', ',') ? ';' : ',';
        $head = array_map(fn ($h) => mb_strtolower(trim($h)), str_getcsv(array_shift($lines) ?? '', $sep));
        $map = [];
        foreach (self::COLUMNS as $key => $names) {
            $i = collect($names)->map(fn ($n) => array_search(mb_strtolower($n), $head, true))->first(fn ($x) => $x !== false);
            if ($i !== null) {
                $map[$key] = $i;
            }
        }
        if (! isset($map['name'], $map['price'])) {
            return back()->withErrors(['file' => __('الصف الأول يجب أن يكون عناوين الأعمدة، وفيها الاسم والسعر على الأقل.')]);
        }

        [$added, $updated, $skipped, $images] = [0, 0, 0, 0];
        foreach (array_slice($lines, 0, 5000) as $line) {
            if (trim($line) === '') {
                continue;
            }
            $cells = str_getcsv($line, $sep);
            $get = fn ($k) => isset($map[$k]) ? trim((string) ($cells[$map[$k]] ?? '')) : '';
            $name = mb_substr($get('name'), 0, 255);
            $price = (float) str_replace([',', '٫'], ['.', '.'], strtr($get('price'), ['٠' => 0, '١' => 1, '٢' => 2, '٣' => 3, '٤' => 4, '٥' => 5, '٦' => 6, '٧' => 7, '٨' => 8, '٩' => 9]));
            if ($name === '' || $price < 0) {
                $skipped++;

                continue;
            }
            $barcode = preg_replace('/\D/', '', $get('barcode')) ?: null;
            [$amount, $netUnit] = self::size($get('size'));
            $row = [
                'name' => $name, 'name_en' => $get('name_en') ?: null, 'barcode' => $barcode, 'category' => mb_substr($get('category'), 0, 100) ?: null,
                'category_en' => mb_substr($get('category_en'), 0, 100) ?: null, 'net_amount' => $amount, 'net_unit' => $netUnit,
                'unit' => self::unit($get('unit')), 'price' => round($price, 2),
            ];
            $item = ($barcode ? $library->items()->where('barcode', $barcode)->first() : null) ?? $library->items()->where('name', $name)->first();
            if ($item) {
                $item->update($row);
                $updated++;
            } else {
                $item = $library->items()->create($row);
                $added++;
            }
            $url = $get('image');
            if ($url !== '' && $images < 300 && str_starts_with($url, 'https://') && $this->download($item, $url)) {
                $images++;
            }
        }

        return back()->with('status', __('الاستيراد: أُضيف :a، وحُدِّث :u، وتُخطّي :s، وصور :i.', ['a' => $added, 'u' => $updated, 's' => $skipped, 'i' => $images]));
    }

    /** «1 لتر»، «500g»، «330 مل» → [500, 'g'] */
    public static function size(string $text): array
    {
        $t = mb_strtolower(trim(strtr($text, ['٠' => 0, '١' => 1, '٢' => 2, '٣' => 3, '٤' => 4, '٥' => 5, '٦' => 6, '٧' => 7, '٨' => 8, '٩' => 9, '٫' => '.'])));
        if (! preg_match('/^(\d+(?:[.,]\d+)?)\s*(.*)$/u', $t, $m)) {
            return [null, null];
        }
        $unit = match (trim($m[2])) {
            'g', 'gm', 'gram', 'grams', 'غ', 'غم', 'جم', 'جرام', 'غرام' => 'g',
            'kg', 'كغ', 'كجم', 'كيلو', 'كيلوجرام' => 'kg',
            'ml', 'مل', 'ملل', 'مللتر' => 'ml',
            'l', 'lt', 'ltr', 'liter', 'litre', 'لتر', 'ل' => 'l',
            'pc', 'pcs', 'حبة', 'حبه', 'قطعة' => 'pc',
            default => null,
        };

        return $unit ? [(float) str_replace(',', '.', $m[1]), $unit] : [null, null];
    }

    private static function unit(string $text): string
    {
        $t = trim($text);
        if (isset(Product::UNIT_CODES[$t])) {
            return $t;
        }

        return array_search($t, Product::UNIT_CODES, true) ?: 'pcs';
    }

    private function download(ProductLibraryItem $item, string $url): bool
    {
        try {
            $res = Http::timeout(8)->withOptions(['allow_redirects' => ['max' => 2, 'protocols' => ['https']]])->get($url);
            $bytes = $res->successful() && strlen($res->body()) <= 6 * 1024 * 1024 ? ProductImage::encodeBytes($res->body()) : null;
        } catch (\Throwable) {
            return false;
        }
        if (! $bytes) {
            return false;
        }
        $this->putImage($item, $bytes);

        return true;
    }

    private function image(Request $request, ProductLibraryItem $item): void
    {
        if ($request->boolean('remove_image') && $item->image_path) {
            Storage::disk('local')->delete($item->image_path);
            $item->update(['image_path' => null]);
        }
        if ($file = $request->file('image')) {
            $this->putImage($item, ProductImage::encode($file, ProductImage::MAX));
        }
    }

    private function putImage(ProductLibraryItem $item, string $bytes): void
    {
        $path = 'library-images/'.$item->id.'-'.Str::lower(Str::random(10)).'.webp';
        Storage::disk('local')->put($path, $bytes);
        if ($item->image_path) {
            Storage::disk('local')->delete($item->image_path);
        }
        $item->update(['image_path' => $path]);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'name_en' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:255'],
            'kinds' => ['nullable', 'array'],
            'kinds.*' => [Rule::in(array_keys(ActivityCatalog::kinds()))],
        ], [], ['name' => __('الاسم'), 'kinds' => __('الأنشطة')]);

        return $data + ['kinds' => [], 'is_active' => $request->boolean('is_active')];
    }

    private function itemData(Request $request, ?ProductLibraryItem $item = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
            'barcode' => ['nullable', 'string', 'max:64', 'regex:/^\d{6,}$/'],
            'category' => ['nullable', 'string', 'max:100'],
            'category_en' => ['nullable', 'string', 'max:100'],
            'net_amount' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'net_unit' => ['nullable', Rule::in(array_keys(Product::NET_UNITS))],
            'unit' => ['required', Rule::in(array_keys(Product::UNIT_CODES))],
            'price' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'image' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
        ], ['barcode.regex' => __('الباركود أرقام فقط (6 على الأقل).')], ['name' => __('الاسم'), 'price' => __('السعر المقترح'), 'barcode' => __('الباركود')]);
        unset($data['image']);
        $data['net_unit'] = $data['net_amount'] ?? null ? ($data['net_unit'] ?? null) : null;

        return $data;
    }
}
