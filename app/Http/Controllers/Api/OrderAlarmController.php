<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\OrderAlarm;
use App\Support\UserPrefs;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * منبّه الطلب الجديد في تطبيق الموظف (TAS-3945): ما ينتظر الموظف الآن وتفضيله (التشغيل والنغمة)، كما في المتصفح.
 * يسأل التطبيق كل `poll` ثانية ويرن ما دام في `last` رقم أعلى مما أسكته الموظف. ومن لا قناة له: `available` = false ولا رنين.
 */
class OrderAlarmController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $u = $request->user();
        $prefs = UserPrefs::get($u);
        $available = OrderAlarm::on($u);
        $state = $available ? OrderAlarm::state($u) : ['count' => 0, 'last' => [], 'lines' => [], 'url' => null];

        return response()->json(['data' => [
            'available' => $available,
            'on' => (bool) $prefs['order_alarm'],
            'tone' => $prefs['order_tone'],
            'tones' => collect(OrderAlarm::TONES)->map(fn ($name, $key) => ['key' => $key, 'name' => __($name)])->values(),
            'poll' => OrderAlarm::POLL,
            'count' => $state['count'],
            'last' => (object) $state['last'],
            'lines' => $state['lines'],
            'url' => $state['url'],
        ]])->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate(['on' => ['sometimes', 'boolean'], 'tone' => ['sometimes', Rule::in(array_keys(OrderAlarm::TONES))]]);
        UserPrefs::save($request->user(), array_filter(['order_alarm' => isset($data['on']) ? (bool) $data['on'] : null, 'order_tone' => $data['tone'] ?? null], fn ($v) => $v !== null));

        return $this->show($request);
    }
}
