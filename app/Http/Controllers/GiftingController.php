<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\OnlineOrder;
use App\Support\Gifting;
use App\Support\ProductImage;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * محلات الهدايا والورد (TAS-2934): جدول التوصيل باليوم والنافذة، والإعدادات (النوافذ والسعة والبطاقات والمناسبات)،
 * وطباعة بطاقة الإهداء، وصورة التسليم التي تظهر للمرسل.
 */
class GiftingController extends Controller
{
    /** جدول التوصيل: طلبات اليوم المختار حسب النافذة، وشريط الأيام القادمة بعدد الطلبات، والهدايا بلا موعد */
    public function index(Request $request): View
    {
        $u = $request->user();
        $est = $u->establishment;
        $date = CarbonImmutable::parse(preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('date')) ? $request->query('date') : 'today')->startOfDay();
        $base = fn () => OnlineOrder::where('establishment_id', $est->id)->whereIn('branch_id', $u->branchIds())
            ->whereNotIn('status', [...OnlineOrder::UNPAID, 'cancelled']);
        $orders = $base()->whereDate('deliver_on', $date->toDateString())->with('store:id,name,slug')->withCount('items')
            ->orderBy('deliver_window')->orderBy('id')->get();
        $from = CarbonImmutable::today();
        $counts = $base()->whereBetween('deliver_on', [$from->toDateString(), $from->addDays(13)->toDateString()])
            ->selectRaw('deliver_on, COUNT(*) AS n')->groupBy('deliver_on')->toBase()->pluck('n', 'deliver_on')
            ->mapWithKeys(fn ($n, $d) => [substr((string) $d, 0, 10) => (int) $n]);
        $unscheduled = $base()->whereNull('deliver_on')->whereNotNull('gift')->where('status', '!=', 'completed')
            ->latest('id')->limit(50)->get();

        return view('gifting.index', [
            'date' => $date,
            'days' => collect(range(0, 13))->map(fn ($i) => $from->addDays($i))->map(fn ($d) => ['date' => $d, 'n' => $counts[$d->toDateString()] ?? 0]),
            'groups' => $orders->groupBy(fn ($o) => $o->deliver_window ?: '—'),
            'unscheduled' => $unscheduled,
            'settings' => Gifting::settings($est),
        ]);
    }

    public function settings(Request $request): View
    {
        $est = $request->user()->establishment;

        return view('gifting.settings', [
            'settings' => Gifting::settings($est),
            'categories' => Category::where('establishment_id', $est->id)->orderBy('sort')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $est = $request->user()->establishment;
        $data = $request->validate([
            'windows' => ['nullable', 'array', 'max:'.Gifting::LIMITS['windows']],
            'windows.*.from' => ['nullable', 'date_format:H:i'],
            'windows.*.to' => ['nullable', 'date_format:H:i'],
            'lead_hours' => ['required', 'integer', 'min:0', 'max:72'],
            'days_ahead' => ['required', 'integer', 'min:1', 'max:90'],
            'closed_days' => ['nullable', 'array'],
            'closed_days.*' => ['integer', 'between:0,6'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:500'],
            'required' => ['nullable', 'boolean'],
            'cards' => ['nullable', 'array'],
            'cards.*' => [Rule::in(array_keys(Gifting::CARDS))],
            'anonymous' => ['nullable', 'boolean'],
            'photo' => ['nullable', 'boolean'],
            'occasions' => ['nullable', 'array', 'max:'.Gifting::LIMITS['occasions']],
            'occasions.*.key' => ['nullable', 'string', 'max:30'],
            'occasions.*.name' => ['nullable', 'string', 'max:60'],
            'occasions.*.name_en' => ['nullable', 'string', 'max:60'],
            'occasions.*.from' => ['nullable', 'regex:/^\d{2}-\d{2}$/'],
            'occasions.*.to' => ['nullable', 'regex:/^\d{2}-\d{2}$/'],
            'occasions.*.category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('establishment_id', $est->id)],
            'occasions.*.card' => ['nullable', Rule::in(array_keys(Gifting::CARDS))],
            'occasions.*.hidden' => ['nullable', 'boolean'],
        ], ['occasions.*.from.regex' => __('اكتب تاريخ المناسبة بصيغة الشهر-اليوم، مثل 03-21.'), 'occasions.*.to.regex' => __('اكتب تاريخ المناسبة بصيغة الشهر-اليوم، مثل 03-21.')],
            ['lead_hours' => __('مدة التجهيز'), 'days_ahead' => __('الحجز المسبق'), 'capacity' => __('سعة النافذة')]);
        if (empty($data['cards'])) {
            return back()->withInput()->with('error', __('اختر قالبًا واحدًا على الأقل لبطاقة الإهداء.'));
        }
        $windows = Gifting::cleanWindows($data['windows'] ?? []);
        if (! $windows) {
            return back()->withInput()->with('error', __('أضف نافذة تسليم واحدة على الأقل (البداية قبل النهاية).'));
        }
        $est->update(['settings' => array_merge($est->settings ?? [], ['gifting' => self::store($data, $windows)])]);

        return back()->with('status', __('حُفظت إعدادات الهدايا والتوصيل.'));
    }

    /** للحفظ: القيم المنظفة نفسها التي يعيدها Gifting::settings (يُستعمل أيضًا من أداة MCP) */
    public static function store(array $data, array $windows): array
    {
        return [
            'windows' => $windows,
            'lead_hours' => (int) $data['lead_hours'],
            'days_ahead' => (int) $data['days_ahead'],
            'closed_days' => array_values(array_unique(array_map('intval', $data['closed_days'] ?? []))),
            'capacity' => filled($data['capacity'] ?? null) ? (int) $data['capacity'] : null,
            'required' => (bool) ($data['required'] ?? false),
            'cards' => array_values(array_intersect(array_keys(Gifting::CARDS), $data['cards'])),
            'anonymous' => (bool) ($data['anonymous'] ?? false),
            'photo' => (bool) ($data['photo'] ?? false),
            'occasions' => Gifting::cleanOccasions($data['occasions'] ?? []),
        ];
    }

    /** بطاقة الإهداء للطباعة (A6 أو 10×15)، بقالبها ونص الإهداء واسم المرسل */
    public function card(Request $request, OnlineOrder $order): View
    {
        $this->authorizeOrder($request, $order);
        abort_unless($order->gift, 404);
        $order->loadMissing('store.establishment');
        $card = $request->query('card');
        // لغة البطاقة لغة رسالة الإهداء (أو اسم المستلم)، لا لغة لوحة التاجر
        $text = (string) ($order->gift['message'] ?? $order->gift['name'] ?? '');
        app()->setLocale(\App\Models\Establishment::isArabic($text) ? 'ar' : 'en');

        return view('gifting.card', [
            'order' => $order,
            'est' => $order->store?->establishment ?? $request->user()->establishment,
            'card' => isset(Gifting::CARDS[$card]) ? $card : ($order->gift['card'] ?? 'classic'),
            'size' => $request->query('size') === '10x15' ? '10x15' : 'a6',
        ]);
    }

    /** صورة التسليم: يرفعها التاجر أو المندوب، فتظهر للمرسل في صفحة تتبع طلبه */
    public function photo(Request $request, OnlineOrder $order): RedirectResponse
    {
        $this->authorizeOrder($request, $order);
        abort_unless($order->gift, 404);
        $request->validate(['photo' => ['required', 'image', 'max:12288']], [], ['photo' => __('صورة التسليم')]);
        $gift = $order->gift;
        if (! empty($gift['photo'])) {
            Storage::disk('local')->delete($gift['photo']);
        }
        $gift['photo'] = ProductImage::giftPhoto($order->establishment_id, $request->file('photo'));
        $gift['photo_at'] = now()->toIso8601String();
        $order->update(['gift' => $gift]);

        return back()->with('status', __('أُضيفت صورة التسليم، ويراها المرسل في صفحة طلبه.'));
    }

    public function removePhoto(Request $request, OnlineOrder $order): RedirectResponse
    {
        $this->authorizeOrder($request, $order);
        $gift = (array) $order->gift;
        if (! empty($gift['photo'])) {
            Storage::disk('local')->delete($gift['photo']);
            unset($gift['photo'], $gift['photo_at']);
            $order->update(['gift' => $gift]);
        }

        return back()->with('status', __('حُذفت صورة التسليم.'));
    }

    /** صورة التسليم للوحة (خاصة) */
    public function photoFile(Request $request, OnlineOrder $order)
    {
        $this->authorizeOrder($request, $order);
        $path = $order->gift['photo'] ?? null;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return response(Storage::disk('local')->get($path), 200, ['Content-Type' => 'image/webp', 'Cache-Control' => 'private, max-age=86400']);
    }

    private function authorizeOrder(Request $request, OnlineOrder $order): void
    {
        $u = $request->user();
        abort_unless($u->can('sell') && $order->establishment_id === $u->establishment_id && $u->canAccessBranch($order->branch_id), 403);
    }
}
