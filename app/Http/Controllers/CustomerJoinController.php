<?php

namespace App\Http\Controllers;

use App\Models\CashRegister;
use App\Models\DisplaySignup;
use App\Models\Party;
use App\Services\Loyalty;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** صفحة عامة يفتحها العميل من رمز QR على شاشة العميل: يسجّل اسمه وجواله (والجنس وتاريخ الميلاد اختياريًا) فيصير عميلًا ويُربط بفاتورته الحالية */
class CustomerJoinController extends Controller
{
    /** الرابط الموقّع للصندوق (بلا انتهاء؛ التوقيع يمنع تخمين صناديق أخرى) */
    public static function url(CashRegister $register): string
    {
        return \App\Support\StoreDomain::signedRoute('join', ['register' => $register->public_id], $register->branch?->establishment);
    }

    /** رابط قصير للإيصال الحراري (/j/<public_id>): الرابط الموقّع يملأ الرمز فتصغر مربعاته ولا يُقرأ من الورق، فيُطبع هذا ويحوّل إليه */
    public static function shortUrl(CashRegister $register): string
    {
        return \App\Support\StoreDomain::route('join.short', ['register' => $register->public_id], true, $register->branch?->establishment);
    }

    public function short(string $register): RedirectResponse
    {
        $reg = CashRegister::with('branch.establishment')->where('is_active', true)->where('public_id', $register)->firstOrFail();

        return redirect()->to(self::url($reg));
    }

    private function register(string $id): CashRegister
    {
        return CashRegister::with('branch.establishment')->where('is_active', true)->where(ctype_digit($id) ? 'id' : 'public_id', $id)->firstOrFail(); // الرقم: روابط موقّعة قديمة
    }

    public function show(Request $request, string $register): View
    {
        $reg = $this->register($register);
        $est = $reg->branch->establishment;

        return view('join', ['register' => $reg, 'est' => $est, 'loyalty' => Loyalty::enabled($est) ? Loyalty::settings($est) : null, 'action' => $request->fullUrl()]);
    }

    public function store(Request $request, string $register): RedirectResponse|View
    {
        $reg = $this->register($register);
        $est = $reg->branch->establishment;
        // الجوال كما يكتبه العميل: مسافات وشرطات وأرقام عربية
        $request->merge(['phone' => strtr(preg_replace('/[\s\-()]/u', '', (string) $request->input('phone')), ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9'])]);
        // تاريخ الميلاد من ثلاث قوائم (يوم وشهر وسنة)؛ وما زال birth_date مقبولًا من الصيغة السابقة
        $parts = array_filter([$request->input('birth_year'), $request->input('birth_month'), $request->input('birth_day')], 'filled');
        if ($parts) {
            [$y, $m, $d] = array_map('intval', [$request->input('birth_year'), $request->input('birth_month'), $request->input('birth_day')]);
            if (count($parts) < 3 || ! checkdate($m, $d, $y)) {
                throw ValidationException::withMessages(['birth_date' => __('اختر يوم ميلادك وشهره وسنته، بتاريخ صحيح.')]);
            }
            $request->merge(['birth_date' => sprintf('%04d-%02d-%02d', $y, $m, $d)]);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'regex:/^(\+?966|0)?5\d{8}$/'],
            'birth_date' => ['nullable', 'date', 'before:today', 'after:1900-01-01'],
            'gender' => ['nullable', Rule::in(array_keys(Party::GENDERS))],
            'website' => ['prohibited'], // فخ للبوتات
            'consent' => ['accepted'],
        ], ['phone.regex' => __('اكتب رقم الجوال بصيغة 05xxxxxxxx.'), 'name.required' => __('اكتب اسمك.'), 'consent.accepted' => __('وافق على حفظ بياناتك لإكمال التسجيل.'), 'birth_date.before' => __('اختر يوم ميلادك وشهره وسنته، بتاريخ صحيح.')]);
        $phone = '0'.substr(preg_replace('/\D/', '', $data['phone']), -9);

        [$party, $isNew] = DB::transaction(function () use ($est, $phone, $data, $reg) {
            $party = Party::where('establishment_id', $est->id)->where('phone', $phone)->lockForUpdate()->first();
            $isNew = ! $party;
            if ($isNew) {
                $party = Party::create([
                    'establishment_id' => $est->id, 'kind' => 'individual', 'name' => trim($data['name']), 'phone' => $phone,
                    'birth_date' => $data['birth_date'] ?? null, 'gender' => $data['gender'] ?? null, 'is_customer' => true, 'is_supplier' => false,
                    'code' => Party::nextCode($est->id, 'C-'), 'notes' => 'سجّل بنفسه من شاشة العميل ('.$reg->name.')',
                ]);
            } else {
                // العميل الموجود: لا نغيّر اسمه المسجل، ونكمل تاريخ الميلاد والجنس إن كانا فارغين
                if (! $party->is_customer) {
                    $party->is_customer = true;
                }
                if (! $party->birth_date && ! empty($data['birth_date'])) {
                    $party->birth_date = $data['birth_date'];
                }
                if (! $party->gender && ! empty($data['gender'])) {
                    $party->gender = $data['gender'];
                }
                $party->save();
            }
            DisplaySignup::create(['establishment_id' => $est->id, 'cash_register_id' => $reg->id, 'party_id' => $party->id, 'is_new' => $isNew]);

            return [$party, $isNew];
        });

        return view('join', ['register' => $reg, 'est' => $est, 'done' => true, 'party' => $party, 'isNew' => $isNew,
            'loyalty' => Loyalty::enabled($est) ? Loyalty::settings($est) : null, 'action' => null]);
    }
}
