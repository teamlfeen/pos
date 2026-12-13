<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\OnlineOrder;
use App\Models\Party;
use App\Models\TableRequest;
use App\Services\BranchMenu;
use App\Services\CustomerAccounts;
use App\Services\Loyalty;
use App\Services\MenuOrdering;
use App\Services\MenuSlug;
use App\Services\StoreCustomers;
use App\Support\MenuReceipt;
use App\Support\StoreDomain;
use App\Wallet\CustomerWallet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * حساب العميل في المنيو الإلكتروني (TAS-3157): الدخول بالجوال ورمز التحقق بالحساب الموحّد نفسه للمتاجر،
 * و«حسابي»: طلباته السابقة من هذا المنيو مع «أعد طلبك»، ونقاط الولاء إن كان البرنامج مفعّلًا.
 */
class MenuAccountController extends Controller
{
    public function sendCode(Request $request, string $token): JsonResponse
    {
        $branch = $this->branch($token);
        abort_unless(StoreCustomers::enabled(), 404);
        $data = $request->validate(['phone' => ['required', 'string', 'max:20']], [], ['phone' => __('الجوال')]);
        $sent = StoreCustomers::sendCode($branch, $data['phone'], $request->ip());

        return response()->json(StoreCustomers::sentPayload($sent, $branch));
    }

    public function verify(Request $request, string $token): JsonResponse
    {
        $branch = $this->branch($token);
        $data = $request->validate(...StoreCustomers::codeRules($branch));
        if (! StoreCustomers::verify($branch, $data['phone'], $data['code'])) {
            return response()->json(['need_name' => true]);
        }

        return response()->json($this->me($branch));
    }

    /** عميل جديد بعد التحقق من جواله: اسمه (والبريد اختياري في المنيو) */
    public function register(Request $request, string $token): JsonResponse
    {
        $branch = $this->branch($token);
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:60'],
            'email' => ['nullable', 'email', 'max:190'],
        ], [], ['name' => __('الاسم'), 'email' => __('البريد الإلكتروني')]);
        StoreCustomers::register($branch, $data['name'], $data['email'] ?? null);

        return response()->json($this->me($branch));
    }

    public function logout(string $token): JsonResponse
    {
        $branch = $this->branch($token);
        StoreCustomers::logout($branch->establishment_id);

        return response()->json($this->me($branch));
    }

    public function show(string $token): JsonResponse
    {
        return response()->json($this->me($this->branch($token)));
    }

    /** بيانات العميل للمنيو: الدخول وطريقته، والاسم والجوال، والنقاط، وآخر الطلبات */
    private function me(Branch $branch): array
    {
        $mode = MenuOrdering::customerMode($branch);
        $party = StoreCustomers::current($branch->establishment_id);
        // صاحب حساب موحّد لم يربطه بهذه المنشأة بعد: يُربط عند أول دخول إلى المنيو
        if (! $party && $mode !== 'guest' && ! StoreCustomers::sandbox($branch) && ($account = CustomerAccounts::current())) {
            $party = CustomerAccounts::link($account, $branch->establishment_id);
        }
        $out = ['mode' => $mode, 'login' => StoreCustomers::enabled(), 'customer' => null, 'points' => null, 'orders' => []];
        if (! $party) {
            return $out;
        }
        $est = $branch->establishment;
        $out['customer'] = ['name' => $party->name, 'phone' => $party->phone];
        if (Loyalty::enabled($est)) {
            $s = Loyalty::settings($est);
            $points = (int) $party->loyalty_points;
            $out['points'] = ['balance' => $points, 'worth' => round($points * $s['point_value'], 2), 'min_redeem' => $s['min_redeem'],
                'earn' => $s['earn_rate'] > 0 ? __('نقاطك عن كل ريال تنفقه: :n', ['n' => rtrim(rtrim(number_format($s['earn_rate'], 2), '0'), '.')]) : null];
        }
        $out['orders'] = $this->orders($branch, $party);
        // محفظة العميل في صفحة «المزيد» (TAS-3408): الأرصدة التي فعّلها المتجر فقط، وبطاقة Apple/Google Wallet مع برنامج الولاء
        $party->setRelation('establishment', $est);
        $card = CustomerWallet::card($party, MenuOrdering::store($branch));
        $out['wallet'] = array_filter(array_intersect_key($card, array_flip(['balance', 'prepaid', 'cashback', 'credit']))) + ['card_url' => Loyalty::enabled($est) ? $card['card_url'] : null];

        return $out;
    }

    /** آخر 20 طلبًا للعميل من منيو هذا الفرع: طلب المطعم بإيصاله وأصنافه لإعادته، وطلب التجزئة برابط متابعته */
    private function orders(Branch $branch, Party $party): array
    {
        $menu = TableRequest::query()->with('restaurantOrder')->where(['branch_id' => $branch->id, 'party_id' => $party->id, 'kind' => 'order'])
            ->latest('id')->limit(20)->get()->map(fn (TableRequest $r) => MenuReceipt::row($r, $branch->menuKey(), TableMenuController::ready($r)) + [
                'at' => $r->created_at->tz(config('app.display_timezone'))->format('Y-m-d H:i'),
                'items' => array_map(fn ($i) => ['product_id' => $i['product_id'], 'quantity' => $i['quantity'], 'modifiers' => $i['modifiers'] ?? [], 'note' => $i['note'] ?? null, 'name' => $i['name'] ?? ''], $r->items ?? []),
            ]);
        $store = MenuOrdering::store($branch);
        $retail = $store ? OnlineOrder::query()->where(['online_store_id' => $store->id, 'party_id' => $party->id])->latest('id')->limit(10)->get()
            ->map(fn (OnlineOrder $o) => [
                'id' => 'o'.$o->id, 'kind' => 'store', 'ref' => $o->number, 'number' => $o->number, 'at' => $o->created_at->tz(config('app.display_timezone'))->format('Y-m-d H:i'),
                'placed' => $o->created_at->toIso8601String(), 'total' => (float) $o->total, 'state' => $o->status, 'state_label' => $o->statusLabel(), 'way' => null,
                'group' => match ($o->status) { 'completed', 'cancelled', 'unpaid' => 'past', 'preorder' => 'upcoming', default => 'current' },
                'receipt' => StoreDomain::route('store.track', $o->public_token), 'pay_url' => null, 'items' => [],
            ]) : collect();

        return $menu->concat($retail)->sortByDesc('placed')->take(20)->values()->all();
    }

    private function branch(string $token): Branch
    {
        TableMenuController::locale(request());
        $branch = MenuSlug::find($token) ?? abort(404);
        abort_unless(BranchMenu::enabled($branch), 404);

        return $branch;
    }
}
