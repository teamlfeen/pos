<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\RentalRequest;
use App\Services\RentalIdentity;
use App\Services\RentalMenu;
use App\Services\Rentals;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** منيو التأجير الإلكتروني (TAS-3005): /rent/{menu_token} لكل فرع، والطلب يصل إلى نقطة التأجير */
class RentalMenuController extends Controller
{
    private function branch(string $token): Branch
    {
        TableMenuController::locale(request());
        $branch = Branch::with('establishment')->where(['menu_token' => $token, 'is_active' => true])->firstOrFail();
        abort_unless(RentalMenu::enabled($branch), 404);

        return $branch;
    }

    public function show(Request $request, string $token): View|RedirectResponse
    {
        if (in_array($request->query('lang'), \App\Support\Locales::BASE, true)) {
            $request->session()->put('menu_lang', $request->query('lang'));

            return redirect()->route('rental.menu', $token);
        }
        $branch = $this->branch($token);
        $est = $branch->establishment;
        $s = RentalMenu::settings($est);
        $logo = \App\Support\BranchBrand::logoPath($branch);
        $tz = Rentals::tz();
        $from = RentalMenu::earliest($est)->timezone($tz);
        if ($from->hour < 8) {
            $from->setTime(9, 0);
        }

        return view('rentals.menu', [
            'branch' => $branch, 'est' => $est, 'token' => $token, 's' => $s,
            'brand' => \App\Support\BranchBrand::name($branch, $est), 'branchCss' => \App\Support\BranchBrand::css($branch),
            'logo' => $logo && Storage::disk('local')->exists($logo) ? route('branch.menu.logo', ['token' => $token, 'v' => substr(md5((string) $logo), 0, 8), 'clear' => 1]) : null,
            'items' => RentalMenu::catalog($est),
            'services' => array_map(fn ($x) => ['key' => $x['key'], 'name' => Rentals::serviceName($x), 'price' => $x['price']], Rentals::services($est)),
            'identity' => $s['ask_identity'] ? RentalIdentity::visible($est) : [],
            'from' => $from->format('Y-m-d\TH:i'), 'to' => $from->copy()->addDay()->format('Y-m-d\TH:i'), 'min' => RentalMenu::earliest($est)->timezone($tz)->format('Y-m-d\TH:i'),
            'phone' => $branch->phone, 'address' => Branch::addressLine($branch->sellerAddress()), 'map' => $branch->directionsUrl(),
        ]);
    }

    public function quote(Request $request, string $token): JsonResponse
    {
        $branch = $this->branch($token);
        $data = $request->validate($this->cartRules());
        try {
            $q = RentalMenu::quote($branch, $data);
        } catch (ValidationException $e) {
            return response()->json(['error' => collect($e->errors())->flatten()->first()], 422);
        }

        return response()->json($q);
    }

    public function order(Request $request, string $token, RentalMenu $menu): JsonResponse
    {
        $branch = $this->branch($token);
        $data = $request->validate($this->cartRules() + [
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'regex:/^\+?[0-9 ]{8,16}$/'],
            'address' => ['nullable', 'string', 'max:500'],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
            'identity' => ['nullable', 'array', 'max:30'],
            'identity.*' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [], ['name' => __('الاسم'), 'phone' => __('الجوال'), 'address' => __('موقع التوصيل')]);
        $r = $menu->place($branch, $data);

        return response()->json(['id' => $r->public_id, 'number' => $r->public_id, 'total' => (float) $r->estimate], 201);
    }

    /** حالة طلبات هذا الجهاز (أرقامها محفوظة فيه) */
    public function status(Request $request, string $token): JsonResponse
    {
        $branch = $this->branch($token);
        $ids = array_slice(array_filter(explode(',', (string) $request->query('ids')), fn ($i) => preg_match('/^[A-Za-z0-9]{6,24}$/', $i)), 0, 10);

        return response()->json(['requests' => $ids ? RentalRequest::where('branch_id', $branch->id)->whereIn('public_id', $ids)->latest('id')->get()
            ->map(fn (RentalRequest $r) => ['id' => $r->public_id, 'status' => $r->status, 'label' => __(RentalRequest::STATUSES[$r->status]),
                'from' => $r->starts_at->timezone(Rentals::tz())->format('Y-m-d H:i'), 'items' => count((array) $r->items), 'total' => (float) $r->estimate])->values() : []]);
    }

    private function cartRules(): array
    {
        return [
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date'],
            'fulfilment' => ['nullable', 'in:pickup,delivery'],
            'items' => ['required', 'array', 'min:1', 'max:30'],
            'items.*.item_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'services' => ['nullable', 'array', 'max:20'],
            'services.*' => ['string', 'max:20'],
        ];
    }
}
