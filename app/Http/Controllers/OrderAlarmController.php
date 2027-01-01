<?php

namespace App\Http\Controllers;

use App\Services\OrderAlarm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** ما ينتظر الموظف الآن لمنبّه الطلب الجديد (TAS-3945): يسأل عنه المتصفح كل OrderAlarm::POLL ثانية */
class OrderAlarmController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $u = $request->user();
        abort_unless(OrderAlarm::on($u), 404);

        return response()->json(OrderAlarm::state($u))->header('Cache-Control', 'private, no-store');
    }
}
