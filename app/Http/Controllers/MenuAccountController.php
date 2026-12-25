<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\OnlineOrder;
use App\Models\Party;
use App\Models\TableRequest;
use App\Services\BackInStock;
use App\Services\BranchMenu;
use App\Services\CustomerAccounts;
use App\Services\Loyalty;
use App\Services\MenuOrdering;
use App\Services\MenuSlug;
use App\Services\OnlineOrderService;
use App\Services\StoreAddresses;
use App\Services\StoreCustomers;
use App\Support\MenuReceipt;
use App\Models\WalletPass;
use App\Support\Countries;
use App\Support\StoreDomain;
use App\Wallet\CustomerWallet;
use App\Wallet\Device;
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

    /** «نبّهني عند الإتاحة» (TAS-3409): بجوال العميل المسجّل، أو بالرقم الذي يكتبه الزائر */
    public function notify(Request $request, string $token): JsonResponse
    {
        $branch = $this->branch($token);
        $party = StoreCustomers::current($branch->establishment_id);
        $data = $request->validate(['product_id' => ['required', 'integer'], 'phone' => [$party?->phone ? 'nullable' : 'required', 'string', 'max:20']], [], ['phone' => __('الجوال')]);
        $phone = filled($data['phone'] ?? null) ? OnlineOrderService::phone($data['phone']) : OnlineOrderService::phone((string) $party?->phone);
        if (! $phone) {
            throw \Illuminate\Validation\ValidationException::withMessages(['phone' => Countries::invalidMessage()]);
        }
        BackInStock::subscribe($branch, (int) $data['product_id'], $phone, $party);

        return response()->json(['ok' => true, 'message' => __('سنرسل لك تنبيهًا واحدًا على :phone حين يتوفر.', ['phone' => $phone])]);
    }

    /** أغلق العميل نافذة بطاقة الولاء أو أضافها: لا تُعرض ثانية */
    public function cardSeen(string $token): JsonResponse
    {
        $branch = $this->branch($token);
        StoreCustomers::current($branch->establishment_id)?->forceFill(['wallet_offer_seen_at' => now()])->save();

        return response()->json(['ok' => true]);
    }

    /**
     * العناوين المحفوظة في حساب العميل (BUG-4427): دفتر عناوين المتجر نفسه (StoreAddresses::book)، فتظهر من أي جهاز.
     * addresses = قائمة المنيو كما هي بعد التعديل (الأول الافتراضي)، وremoved = ما حذفه، وما لم يُذكر يبقى كما هو.
     */
    public function addresses(Request $request, string $token): JsonResponse
    {
        $branch = $this->branch($token);
        $party = StoreCustomers::current($branch->establishment_id) ?? abort(401);
        $data = $request->validate([
            'addresses' => ['present', 'array', 'max:'.StoreAddresses::MAX], 'addresses.*.id' => ['nullable', 'string', 'max:24'],
            'addresses.*.key' => ['required', 'in:'.implode(',', array_keys(self::ADDRESS_KINDS))], 'addresses.*.address' => ['required', 'string', 'max:150'],
            'addresses.*.landmark' => ['nullable', 'string', 'max:255'], 'addresses.*.lat' => ['nullable', 'numeric', 'between:-90,90'], 'addresses.*.lng' => ['nullable', 'numeric', 'between:-180,180'],
            'removed' => ['nullable', 'array', 'max:50'], 'removed.*' => ['string', 'max:24'],
        ]);
        foreach ($data['removed'] ?? [] as $id) {
            if ($row = StoreAddresses::book($party)->where('public_id', $id)->first()) {
                StoreAddresses::delete($row);
            }
        }
        foreach ($data['addresses'] as $i => $a) {
            $row = filled($a['id'] ?? null) ? StoreAddresses::book($party)->where('public_id', $a['id'])->first() : null;
            $fields = ['label' => self::ADDRESS_KINDS[$a['key']], 'details' => $a['landmark'] ?? null, 'lat' => $a['lat'] ?? null, 'lng' => $a['lng'] ?? null, 'is_default' => $i === 0];
            // نص العنوان تغيّر (أو عنوان جديد): يُكتب في الشارع، وتُفرغ حقول العنوان الوطني القديمة
            if (! $row || trim($a['address']) !== self::addressText($row)) {
                $fields += ['street' => trim($a['address'])] + array_fill_keys(['short_address', 'region', 'city', 'district', 'building', 'additional_number', 'postal_code'], null);
            }
            StoreAddresses::save($party, $fields, $row);
        }

        return response()->json(['addresses' => self::addressList($party)]);
    }

    /** البيت ومكان العمل والآخر كما في المنيو، والتسمية بالعربية في الدفتر كبقية عناوين المتجر */
    private const ADDRESS_KINDS = ['home' => 'البيت', 'work' => 'مكان العمل', 'other' => 'آخر'];

    private static function addressText($row): string
    {
        return $row->replicate()->fill(['details' => null])->line();
    }

    /** الدفتر بصيغة المنيو: {id, key, label, address, landmark, lat, lng}، والافتراضي أولًا */
    private static function addressList(Party $party): array
    {
        return StoreAddresses::list($party)->map(fn ($a) => [
            'id' => $a->public_id, 'key' => array_search($a->label, self::ADDRESS_KINDS, true) ?: 'other', 'label' => $a->label,
            'address' => self::addressText($a) ?: $a->label, 'landmark' => $a->details, 'lat' => $a->lat !== null ? (float) $a->lat : null, 'lng' => $a->lng !== null ? (float) $a->lng : null,
        ])->values()->all();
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
        $out['addresses'] = self::addressList($party);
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
        // بطاقة الولاء عند الدخول (TAS-3409): نافذة بنقاطه وزرّي المحفظة، حتى يضيفها إلى جهاز أو يغلقها
        $out['card_offer'] = null;
        // محفظة الجهاز وحدها (BUG-3855): لا نافذة على جوال لم تُضبط محفظته
        $can = Device::wallets();
        if (Loyalty::enabled($est) && ! $party->wallet_offer_seen_at && ($can['apple'] || $can['google'])) {
            $pass = WalletPass::for($party);
            if (! $pass->google_issued_at && ! $pass->devices()->exists()) {
                $out['card_offer'] = ['url' => $pass->publicUrl(), 'os' => Device::wallet(),
                    'apple' => $can['apple'] ? StoreDomain::route('wallet.apple', $pass->serial, true, $est) : null,
                    'google' => $can['google'] ? StoreDomain::route('wallet.google', $pass->serial, true, $est) : null];
            }
        }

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
        \App\Support\PrepStation::useBranch($branch); // حالات الطلبات باسمي القسم والمنشأة حسب النشاط
        \App\Support\PrepStation::useVenue($branch);

        return $branch;
    }
}
