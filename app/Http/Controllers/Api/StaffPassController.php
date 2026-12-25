<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\WalletPass;
use App\Wallet\ApplePass;
use App\Wallet\Device;
use App\Wallet\GoogleWallet;
use App\Wallet\OrderPass;
use App\Wallet\StaffPass;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * بطاقة الموظف في المحفظة من تطبيق الموظف (TAS-3938): الأنواع المتاحة والمختارة، ورابط الإضافة لمحفظة الجهاز.
 * الرابط عام برقم البطاقة السري، فيفتحه التطبيق في المتصفح (Apple يفتح ملف pkpass، وGoogle صفحة الحفظ).
 */
class StaffPassController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $u = $request->user();
        $available = OrderPass::configured() ? StaffPass::available($u) : [];
        $wallets = Device::wallets($request);
        $pass = $available ? WalletPass::for($u) : null;
        if ($pass && $pass->state === null) {
            $pass->forceFill(['state' => (string) array_sum(StaffPass::counts($u))])->saveQuietly();
        }

        return response()->json(['data' => [
            'available' => array_map(fn ($c) => ['key' => $c, 'name' => __(StaffPass::CHANNELS[$c])], $available),
            'channels' => $available ? StaffPass::chosen($u) : [],
            'waiting' => $available ? array_sum(StaffPass::counts($u)) : 0,
            'apple_url' => $pass && $wallets['apple'] && ApplePass::enabled() ? route('wallet.apple', $pass->serial) : null,
            'google_url' => $pass && $wallets['google'] && GoogleWallet::enabled() ? route('wallet.google', $pass->serial) : null,
        ]]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate(['channels' => ['present', 'array'], 'channels.*' => ['string', 'in:'.implode(',', array_keys(StaffPass::CHANNELS))]]);
        StaffPass::choose($request->user(), $data['channels']);

        return $this->show($request);
    }
}
