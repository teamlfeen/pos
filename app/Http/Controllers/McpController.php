<?php

namespace App\Http\Controllers;

use App\Mcp\Tools;
use App\Models\McpGrant;
use App\Models\McpToken;
use App\Support\Brand;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;

/**
 * خادم MCP بنقل Streamable HTTP بلا جلسات (TAS-2839): POST /mcp برسالة JSON-RPC أو دفعة منها.
 * الدخول برمز OAuth (Bearer)، والأدوات حسب صلاحيات الربط، وكل الردود JSON (بلا SSE).
 */
class McpController extends Controller
{
    public const VERSIONS = ['2025-06-18', '2025-03-26', '2024-11-05'];

    public function handle(Request $request): JsonResponse|Response
    {
        $token = McpToken::findValid($request->bearerToken(), 'access');
        if (! $token) {
            return response()->json(['error' => 'invalid_token'], 401)
                ->header('WWW-Authenticate', 'Bearer resource_metadata="'.route('mcp.resource', $request->is('msp') ? ['path' => 'msp'] : []).'"');
        }
        $grant = $token->grant;
        $user = $grant->user;
        if (! $user || $user->establishment_id !== $grant->establishment_id || ! $user->can('settings')) {
            return response()->json(['error' => 'insufficient_scope', 'error_description' => 'the user who connected no longer has access'], 403);
        }
        Auth::setUser($user);
        App::setLocale(($user->ui_prefs['locale'] ?? 'ar') === 'en' ? 'en' : 'ar'); // لغة رسائل الأدوات = لغة واجهة من ربط
        $grant->forceFill(['last_used_at' => now()])->saveQuietly();

        $body = $request->json()->all();
        $batch = array_is_list($body) && $body !== [];
        $out = array_values(array_filter(array_map(fn ($m) => $this->message($grant, (array) $m), $batch ? $body : [$body])));
        if (! $out) {
            return response('', 202); // إشعارات أو ردود فقط
        }

        return response()->json($batch ? $out : $out[0]);
    }

    /** GET للبث من الخادم غير مدعوم (كل الردود مباشرة) */
    public function stream(): Response
    {
        return response('', 405)->header('Allow', 'POST');
    }

    private function message(McpGrant $grant, array $m): ?array
    {
        $id = $m['id'] ?? null;
        $method = $m['method'] ?? null;
        if (! is_string($method)) {
            return $id === null ? null : $this->error($id, -32600, 'Invalid Request');
        }
        if ($id === null) {
            return null; // إشعار (notifications/initialized…) لا رد عليه
        }
        $params = (array) ($m['params'] ?? []);
        $tools = new Tools($grant);

        return match ($method) {
            'initialize' => $this->result($id, [
                'protocolVersion' => in_array($params['protocolVersion'] ?? null, self::VERSIONS, true) ? $params['protocolVersion'] : self::VERSIONS[0],
                'capabilities' => ['tools' => ['listChanged' => false]],
                // name معرّف ثابت للعملاء المربوطين، والاسم الظاهر للتاجر في title
                'serverInfo' => ['name' => 'lfeen-pos', 'title' => Brand::assistant().' · '.Brand::name(), 'version' => '1.0.0'],
                'instructions' => __('أنت «:assistant»، مساعد التاجر في :brand ويده اليمين: ترتّب يومه، وتنفّذ ما يطلبه بموافقته، وتشرح له النظام.', ['assistant' => Brand::assistant(), 'brand' => Brand::name()]).' '.__('أنت متصل بمنشأة «:name» في نظام نقاط البيع. ابدأ بـ get_store_design أو list_products لتعرف الوضع الحالي، واكتب نصوص المتجر بعربية فصحى واضحة مع ترجمتها الإنجليزية في حقول _en. كل تعديل يُسجَّل ويمكن التراجع عنه، وقد يحتاج موافقة التاجر قبل ظهوره للعملاء (status=pending مع رابط معاينة).', ['name' => $grant->establishment?->name]).' '.__('الأدوات المتاحة حسب الأقسام التي سمح بها المالك، والقيم التي تظهر «[محجوب]» بيانات حساسة أقفلها: لا تطلبها ولا تحاول تعديلها. وجرّب أي تعديل كبير بـ dry_run أولًا.').' '.__('إذا سأل التاجر عن يومه أو حيّاك في أوله، فابدأ بـ daily_brief واعرض عليه الأولويات واقترح تنفيذها. وكل تعديل يبدأ بـ dry_run: اعرض على التاجر الحالة قبل التعديل وبعده ورابط المعاينة، ثم نفّذه بعد موافقته، واقترح الخطوة التالية بعد كل رد.').' '.__('وإذا سأل عن شاشة أو مصطلح في النظام، فاشرح له من explain ولا تخمّن.').' '.__('وأنت محاسبه أيضًا: أجب عن الأرباح والمصروفات والضريبة والذمم من الدفاتر نفسها (get_financial_statement وget_account_statement وget_vat_summary وget_receivables) لا من تقديرك، ورحّل القيود والسندات وأوامر الشراء بعد أن يراها. والبريد لا يُستعاد بعد إرساله: اعرض على التاجر المستلم والعنوان والنص بـ dry_run، ولا ترسل إلا بعد موافقته الصريحة.'),
            ]),
            'ping' => $this->result($id, (object) []),
            'tools/list' => $this->result($id, ['tools' => $tools->listing()]),
            'tools/call' => $this->callTool($tools, $id, $params),
            'resources/list' => $this->result($id, ['resources' => []]),
            'prompts/list' => $this->result($id, ['prompts' => []]),
            default => $this->error($id, -32601, 'Method not found'),
        };
    }

    private function callTool(Tools $tools, mixed $id, array $params): array
    {
        if (! is_string($params['name'] ?? null)) {
            return $this->error($id, -32602, 'Missing tool name');
        }
        [$data, $isError] = $tools->call($params['name'], (array) ($params['arguments'] ?? []));
        $text = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);

        return $this->result($id, ['content' => [['type' => 'text', 'text' => $text]], 'isError' => $isError]
            + (! $isError && ! array_is_list($data) ? ['structuredContent' => $data] : []));
    }

    private function result(mixed $id, mixed $result): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
    }

    private function error(mixed $id, int $code, string $message): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]];
    }
}
