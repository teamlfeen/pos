<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mcp\Assistants;
use App\Models\McpGrant;
use App\Models\PlatformSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** المساعدات الذكية في «التكاملات» (TAS-3061): رابط إضافة المنصة المباشر في ChatGPT وClaude لأزرار الربط في لوحة التاجر */
class AiAssistantsSettingsController extends Controller
{
    public function edit(): View
    {
        $grants = McpGrant::with('client:id,name,redirect_uris')->whereNull('revoked_at')->get(['id', 'mcp_client_id', 'establishment_id']);

        return view('admin.ai-assistants', [
            'saved' => PlatformSetting::get('ai_assistants'),
            'stats' => collect(array_keys(Assistants::ALL))->mapWithKeys(fn ($k) => [$k => $grants->filter(fn ($g) => Assistants::of($g->client) === $k)->unique('establishment_id')->count()])->all(),
            'mcp' => \App\Support\Brand::mcpUrl(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $rules = [];
        foreach (array_keys(Assistants::ALL) as $key) {
            $rules[$key] = ['nullable', 'string', 'max:500', function ($attr, $value, $fail) use ($key) {
                if (! Assistants::validLink($key, $value)) {
                    $fail(__('رابط :name يبدأ بـ https وعلى نطاقه فقط (:hosts).', ['name' => Assistants::name($key), 'hosts' => implode(__('، '), Assistants::ALL[$key][1])]));
                }
            }];
        }
        $data = $request->validate($rules, [], collect(Assistants::ALL)->map(fn ($a) => __('رابط إضافة :name', ['name' => $a[0]]))->all());
        PlatformSetting::put('ai_assistants', array_filter(array_map(fn ($v) => $v ? trim($v) : null, $data)) ?: null);

        return back()->with('status', __('حُفظت روابط الإضافات، وصارت أزرار الربط في لوحة التاجر تفتحها مباشرة.'));
    }
}
