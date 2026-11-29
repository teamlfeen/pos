<?php

namespace App\Http\Controllers\Wallet;

use App\Http\Controllers\Controller;
use App\Models\WalletDevice;
use App\Models\WalletPass;
use App\Wallet\ApplePass;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * خدمة تحديث Apple Wallet (webServiceURL/v1): تسجيل الجهاز وإلغاؤه، والبطاقات المتغيرة منذ آخر مرة، وأحدث نسخة.
 * الطلبات على بطاقة بعينها تحمل «Authorization: ApplePass <authenticationToken>».
 */
class AppleWalletController extends Controller
{
    public function register(Request $request, string $device, string $type, string $serial): Response
    {
        $pass = $this->pass($request, $type, $serial);
        $token = (string) $request->input('pushToken');
        abort_if($token === '' || strlen($token) > 128, 400);
        $row = WalletDevice::firstOrNew(['wallet_pass_id' => $pass->id, 'device_id' => $device]);
        $created = ! $row->exists;
        $row->fill(['push_token' => $token])->save();

        return response('', $created ? 201 : 200);
    }

    public function unregister(Request $request, string $device, string $type, string $serial): Response
    {
        $pass = $this->pass($request, $type, $serial);
        WalletDevice::where(['wallet_pass_id' => $pass->id, 'device_id' => $device])->delete();

        return response('', 200);
    }

    /** أرقام البطاقات المسجلة على الجهاز التي تغيّرت بعد passesUpdatedSince (وهو lastUpdated الذي أعدناه سابقًا) */
    public function serials(Request $request, string $device, string $type): JsonResponse|Response
    {
        abort_unless($type === config('wallet.apple.pass_type_id'), 404);
        $since = $request->query('passesUpdatedSince');
        $passes = WalletPass::whereIn('id', WalletDevice::where('device_id', $device)->pluck('wallet_pass_id'))
            ->when(is_numeric($since), fn ($q) => $q->where('updated_at', '>', Carbon::createFromTimestamp((int) $since, config('app.timezone'))))->get(['serial', 'updated_at']);
        if ($passes->isEmpty()) {
            return response('', 204);
        }

        return response()->json(['serialNumbers' => $passes->pluck('serial')->values(), 'lastUpdated' => (string) $passes->max('updated_at')->timestamp]);
    }

    public function show(Request $request, string $type, string $serial): Response
    {
        $pass = $this->pass($request, $type, $serial);
        $modified = $pass->updated_at->copy()->startOfSecond();
        $since = $request->header('If-Modified-Since');
        if ($since && ($t = strtotime($since)) && $t >= $modified->timestamp) {
            return response('', 304);
        }

        return response(ApplePass::build($pass), 200, [
            'Content-Type' => 'application/vnd.apple.pkpass',
            'Last-Modified' => $modified->toRfc7231String(),
        ]);
    }

    public function log(Request $request): Response
    {
        foreach (array_slice((array) $request->input('logs', []), 0, 20) as $line) {
            Log::info('Apple Wallet: '.mb_substr((string) $line, 0, 500));
        }

        return response('', 200);
    }

    private function pass(Request $request, string $type, string $serial): WalletPass
    {
        abort_unless(ApplePass::enabled() && $type === config('wallet.apple.pass_type_id'), 404);
        $pass = WalletPass::where('serial', $serial)->first();
        $token = preg_replace('/^ApplePass\s+/', '', (string) $request->header('Authorization'));
        abort_unless($pass && hash_equals($pass->auth_token, $token), 401);

        return $pass;
    }
}
