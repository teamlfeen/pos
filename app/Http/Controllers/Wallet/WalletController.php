<?php

namespace App\Http\Controllers\Wallet;

use App\Http\Controllers\Controller;
use App\Models\Party;
use App\Models\WalletPass;
use App\Wallet\ApplePass;
use App\Wallet\GoogleWallet;
use App\Wallet\Images;
use App\Wallet\Strip;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/** صفحة بطاقة العميل العامة، وتنزيل البطاقة لـ Apple Wallet، ورابط الحفظ في Google Wallet، وشعار البطاقة */
class WalletController extends Controller
{
    public function member(string $serial): View|RedirectResponse
    {
        $pass = $this->find($serial);
        if ($pass->kind === 'staff') { // بطاقة الموظف (TAS-3938): رابطها يفتح طلباته بعد الدخول، فلا صفحة عامة لها
            return redirect()->to($pass->publicUrl());
        }
        if ($pass->kind === 'order') { // بطاقة الطلب بدل البيجر (TAS-3936): رقم الطلب وحالته وأزرار المحفظة، بلغة جوال الزبون كالمنيو
            \App\Http\Controllers\TableMenuController::locale(request());

            return view('wallet.order', ['pass' => $pass, 'c' => $pass->content(), 'est' => $pass->establishment]);
        }
        abort_unless($pass->kind === 'member', 404);

        return view('wallet.member', ['pass' => $pass, 'c' => $pass->content(), 'est' => $pass->establishment]);
    }

    public function apple(string $serial): Response
    {
        abort_unless(ApplePass::enabled(), 404);
        $pass = $this->find($serial);

        return response(ApplePass::build($pass), 200, [
            'Content-Type' => 'application/vnd.apple.pkpass',
            'Content-Disposition' => 'attachment; filename="'.$pass->kind.'.pkpass"',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function google(string $serial): RedirectResponse
    {
        abort_unless(GoogleWallet::enabled(), 404);

        return redirect()->away(GoogleWallet::saveUrl($this->find($serial)));
    }

    public function logo(string $serial): Response
    {
        $pass = $this->find($serial);

        return response(Images::square($pass->establishment, 660, $pass->logoPath()), 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=86400']);
    }

    /** شعار البطاقة كما رُفع (شفاف) لصفحتها العامة: الخاص بها أو شعار المنشأة */
    public function mark(string $serial): Response
    {
        $pass = $this->find($serial);
        $path = $pass->logoPath() ?? ($pass->establishment->settings['invoice']['logo'] ?? null);
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return response(Storage::disk('local')->get($path), 200, ['Content-Type' => Storage::disk('local')->mimeType($path) ?: 'image/png', 'Cache-Control' => 'public, max-age=86400']);
    }

    /** صورة خلفية بطاقة العميل في صفحتها العامة (TAS-2966) */
    public function background(string $serial): Response
    {
        $pass = $this->find($serial);
        $path = $pass->design()['bg_image'] ?? null;
        abort_unless($path, 404);

        return response(Storage::disk('local')->get($path), 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=86400']);
    }

    /** شريط البطاقة (صورة Google Wallet العريضة وصفحة البطاقة) */
    public function strip(string $serial): Response
    {
        $pass = $this->find($serial);
        $d = $pass->design();
        $png = Strip::png($pass->content(), $d, $pass->colors(), \App\Wallet\Stamps::usesLogo(\App\Wallet\Stamps::shapeOf($d)) ? \App\Wallet\Images::onDark($pass->establishment, $pass->logoPath())[0] ?? null : null);
        abort_unless($png, 404);

        return response($png, 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=3600']);
    }

    /** من ملف العميل: يفتح بطاقته العامة، أو يرسل رابطها عبر واتساب */
    public function partyCard(Request $request, Party $party): RedirectResponse
    {
        abort_unless($party->establishment_id === $request->user()->establishment_id && $party->is_customer, 404);
        $pass = WalletPass::for($party);
        if ($request->query('via') === 'whatsapp') {
            $phone = preg_replace('/\D/', '', (string) $party->phone);
            $phone = str_starts_with($phone, '05') ? '966'.substr($phone, 1) : $phone;
            $text = __('مرحبًا :name، هذه بطاقتك لدى :store، أضفها إلى محفظة جوالك: :url', ['name' => $party->name, 'store' => $party->establishment->displayBrand(), 'url' => $pass->publicUrl()]);

            return redirect()->away('https://wa.me/'.$phone.'?text='.rawurlencode($text));
        }

        return redirect()->away($pass->publicUrl());
    }

    private function find(string $serial): WalletPass
    {
        $pass = WalletPass::with('establishment')->where('serial', $serial)->firstOrFail();
        abort_if($pass->kind === 'member' && ! $pass->party()->withTrashed()->exists(), 404);
        abort_if($pass->kind === 'discount' && ! $pass->discountCard, 404);
        abort_if($pass->kind === 'gym' && ! $pass->gymMembership, 404);

        return $pass;
    }
}
