<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * إعدادات جهاز التطبيق محفوظة على حساب الموظف (BUG-4671): الطابعة المختارة ووضع البيع وطاولات اللوحي.
 * حذف التطبيق وتثبيته يمسح ما في الجهاز ويغيّر معرّفه، فتُحفظ بطراز الجهاز (الشركة والطراز) وتعود بعد الدخول
 * بلا أن يضبطها الموظف من جديد. تُحفظ في users.ui_prefs['devices'] لآخر عشرة أجهزة.
 */
class DeviceSettingsController extends Controller
{
    public const MAX_DEVICES = 10;

    public const KINDS = ['device', 'os', 'network', 'bluetooth'];

    public function show(Request $request): JsonResponse
    {
        $data = $request->validate(['model' => ['required', 'string', 'max:160']]);
        $saved = ($request->user()->ui_prefs['devices'] ?? [])[self::key($data['model'])] ?? null;

        return response()->json(['data' => $saved ? collect($saved)->except('at')->all() : null]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'model' => ['required', 'string', 'max:160'],
            'printer' => ['nullable', 'array'],
            'printer.kind' => ['required_with:printer', 'string', 'in:'.implode(',', self::KINDS)],
            'printer.id' => ['nullable', 'integer'],
            'printer.name' => ['nullable', 'string', 'max:120'],
            'printer.host' => ['nullable', 'string', 'max:255'],
            'printer.port' => ['nullable', 'integer', 'between:1,65535'],
            'printer.paper' => ['nullable', 'string', 'in:thermal80,thermal58,a4,label'],
            'printer.address' => ['nullable', 'string', 'max:64'],
            'printer.mode' => ['nullable', 'string', 'max:20'],
            'printer_on' => ['nullable', 'boolean'],
            'auto_print' => ['nullable', 'boolean'],
            'sell_mode' => ['nullable', 'boolean'],
            'tables' => ['nullable', 'boolean'],
        ]);
        $user = $request->user();
        $prefs = $user->ui_prefs ?? [];
        $devices = $prefs['devices'] ?? [];
        $key = self::key($data['model']);
        $fields = array_intersect_key($data, array_flip(['printer', 'printer_on', 'auto_print', 'sell_mode', 'tables']));
        if (isset($fields['printer'])) {
            $fields['printer'] = array_intersect_key($fields['printer'], array_flip(['kind', 'id', 'name', 'host', 'port', 'paper', 'address', 'mode']));
        }
        $devices[$key] = array_merge($devices[$key] ?? [], ['model' => $data['model']], $fields, ['at' => now()->timestamp]);
        uasort($devices, fn ($a, $b) => ($b['at'] ?? 0) <=> ($a['at'] ?? 0));
        $prefs['devices'] = array_slice($devices, 0, self::MAX_DEVICES, true);
        $user->forceFill(['ui_prefs' => $prefs])->save();

        return response()->json(['data' => collect($devices[$key])->except('at')->all()]);
    }

    /** مفتاح الطراز: الشركة والطراز بلا فرق في الحروف والمسافات */
    public static function key(string $model): string
    {
        return substr(sha1(mb_strtolower(preg_replace('/\s+/', ' ', trim($model)))), 0, 16);
    }
}
