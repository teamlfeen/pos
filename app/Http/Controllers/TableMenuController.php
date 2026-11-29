<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SetLocale;
use App\Models\DiningTable;
use App\Models\TableRequest;
use App\Services\RestaurantOrders;
use App\Services\TableRequests;
use App\Support\InvoiceTerms;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** صفحة الطاولة العامة (من رمز QR، بلا دخول): قائمة الطعام، والطلب، واستدعاء النادل، وطلب الحساب */
class TableMenuController extends Controller
{
    public function __construct(private readonly TableRequests $requests) {}

    public function show(Request $request, string $token): View|\Illuminate\Http\RedirectResponse
    {
        $table = $this->table($token);
        // زر اللغة يحفظ الاختيار في الجلسة ثم يعود إلى الرابط النظيف (فلا يتغير رابط QR)
        if (in_array($request->query('lang'), SetLocale::LOCALES, true)) {
            $request->session()->put('menu_lang', $request->query('lang'));

            return redirect()->route('table.menu', $token);
        }
        $est = $table->branch->establishment;
        $menu = $this->requests->menu($table->branch);
        $byId = collect($menu)->pluck('items')->flatten(1)->keyBy('id');

        return view('restaurant.menu', [
            'popular' => collect(TableRequests::popular($table->branch))->map(fn ($id) => $byId[$id] ?? null)->filter(fn ($p) => $p && ! $p['out'])->take(6)->values()->all(),
            'table' => $table, 'branch' => $table->branch, 'est' => $est, 'logo' => InvoiceTerms::for($est)['logo'],
            'menu' => $menu, 'ordering' => TableRequests::ordering($table->branch), 'direct' => TableRequests::mode($table->branch) === 'auto',
        ]);
    }

    public function order(Request $request, string $token): JsonResponse
    {
        $table = $this->table($token);
        abort_unless(TableRequests::ordering($table->branch), 403, __('الطلب من الطاولة غير متاح. اطلب النادل.'));
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:40'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:50'],
            'items.*.modifiers' => ['nullable', 'array', 'max:20'],
            'items.*.modifiers.*' => ['integer'],
            'items.*.note' => ['nullable', 'string', 'max:120'],
            'guests' => ['nullable', 'integer', 'min:1', 'max:50'],
            'notes' => ['nullable', 'string', 'max:300'],
        ], [], ['items' => __('الأصناف'), 'guests' => __('عدد الأشخاص'), 'notes' => __('الملاحظة')]);

        return response()->json(['id' => $this->requests->order($table, $data)->id], 201);
    }

    public function call(Request $request, string $token): JsonResponse
    {
        $table = $this->table($token);
        $kind = $request->validate(['kind' => ['required', Rule::in(['waiter', 'bill'])]])['kind'];

        return response()->json(['id' => $this->requests->call($table, $kind)->id], 201);
    }

    /** حالة طلبات هذا الجهاز (أرقامها محفوظة فيه)، وأصناف طلب الطاولة المفتوح وإجماليه */
    public function status(Request $request, string $token): JsonResponse
    {
        $table = $this->table($token);
        $ids = array_slice(array_filter(array_map('intval', explode(',', (string) $request->query('ids')))), 0, 30);
        $order = $table->openOrder;

        return response()->json([
            'requests' => $ids ? TableRequest::query()->where('dining_table_id', $table->id)->whereIn('id', $ids)->get(['id', 'kind', 'status'])->map->only('id', 'kind', 'status')->values() : [],
            'order' => $order ? [
                'number' => $order->number, 'total' => (float) $order->total, 'held' => (bool) $order->held,
                'items' => array_map(fn ($i) => ['name' => $i['name'], 'quantity' => (float) $i['quantity'], 'mods' => \App\Services\Modifiers::text($i['modifiers'] ?? null) ?: null], $order->items ?? []),
            ] : null,
        ]);
    }

    /** لغة القائمة: اختيار الزبون المحفوظ، وإلا لغة متصفحه (الإنجليزية لمن لا يفضّل العربية) */
    public static function locale(Request $request): string
    {
        $lang = $request->hasSession() ? $request->session()->get('menu_lang') : null;
        $lang = in_array($lang, SetLocale::LOCALES, true) ? $lang : ($request->getPreferredLanguage(SetLocale::LOCALES) ?: 'ar');
        app()->setLocale($lang);

        return $lang;
    }

    private function table(string $token): DiningTable
    {
        self::locale(request());
        $table = DiningTable::with('branch.establishment', 'branch.activity')->where(['qr_token' => $token, 'is_active' => true])->firstOrFail();
        abort_unless(RestaurantOrders::branchOn($table->branch), 404);

        return $table;
    }
}
