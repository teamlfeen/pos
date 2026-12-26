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
        // طابعة الفواتير وطابعة البوليصات (TAS-3840) بالشكل نفسه
        $printer = fn (string $f) => [
            $f => ['nullable', 'array'],
            "$f.kind" => ["required_with:$f", 'string', 'in:'.implode(',', self::KINDS)],
            "$f.id" => ['nullable', 'integer'],
            "$f.name" => ['nullable', 'string', 'max:120'],
            "$f.host" => ['nullable', 'string', 'max:255'],
            "$f.port" => ['nullable', 'integer', 'between:1,65535'],
            "$f.paper" => ['nullable', 'string', 'in:thermal80,thermal58,a4,label,label100'],
            "$f.address" => ['nullable', 'string', 'max:64'],
            "$f.mode" => ['nullable', 'string', 'max:20'],
        ];
        $data = $request->validate([
            'model' => ['required', 'string', 'max:160'],
            ...$printer('printer'),
            ...$printer('label_printer'),
            'printer_on' => ['nullable', 'boolean'],
            'auto_print' => ['nullable', 'boolean'],
            'sell_mode' => ['nullable', 'boolean'],
            'tables' => ['nullable', 'boolean'],
        ]);
        $user = $request->user();
        $prefs = $user->ui_prefs ?? [];
        $devices = $prefs['devices'] ?? [];
        $key = self::key($data['model']);
        $fields = array_intersect_key($data, array_flip(['printer', 'label_printer', 'printer_on', 'auto_print', 'sell_mode', 'tables']));
        foreach (['printer', 'label_printer'] as $f) {
            if (isset($fields[$f])) {
                $fields[$f] = array_intersect_key($fields[$f], array_flip(['kind', 'id', 'name', 'host', 'port', 'paper', 'address', 'mode']));
            }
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
