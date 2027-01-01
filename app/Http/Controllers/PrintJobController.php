<?php

namespace App\Http\Controllers;

use App\Models\CashRegister;
use App\Models\Printer;
use App\Models\PrintJob;
use App\Services\Printing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * الطباعة من الأجهزة (TAS-2886): إعداد صندوق الجهاز، وتسجيل نتيجة كل طباعة، وطابور تذاكر الأقسام الذي يطبعه
 * وسيط الطباعة في أي جهاز من الفرع، وتوقيع طلبات QZ Tray بشهادة المنصة.
 */
class PrintJobController extends Controller
{
    /** إعداد الطباعة لصندوق هذا الجهاز (يحفظه المتصفح من آخر نقطة بيع فُتحت عليه) */
    public function config(Request $request): JsonResponse
    {
        $u = $this->user($request);
        $register = CashRegister::forUser($u)->where('public_id', (string) $request->query('register'))->first();

        return response()->json($register ? Printing::client($register, $u) : null);
    }

    /** نتيجة طباعة من الجهاز (ما لم يمر بالطابور) */
    public function log(Request $request): JsonResponse
    {
        $u = $this->user($request);
        $data = $request->validate([
            'register' => ['nullable', 'string', 'max:24'],
            'printer_id' => ['nullable', 'integer'],
            'document' => ['required', Rule::in(array_keys(Printing::DOCS + ['test' => 1]))],
            'title' => ['nullable', 'string', 'max:120'],
            'url' => ['required', 'string', 'max:500'],
            'copies' => ['nullable', 'integer', 'between:1,5'],
            'status' => ['required', Rule::in(['printed', 'sent', 'preview', 'fallback', 'failed'])],
            'via' => ['nullable', Rule::in(['qz', 'network', 'serial', 'usb', 'browser', 'desktop', 'dialog'])],
            'error' => ['nullable', 'string', 'max:500'],
        ]);
        $register = ($data['register'] ?? null) ? CashRegister::forUser($u)->where('public_id', $data['register'])->first() : null;
        $printer = ($data['printer_id'] ?? null) ? Printer::forUser($u)->find($data['printer_id']) : null;
        $job = PrintJob::create([
            'establishment_id' => $u->establishment_id, 'branch_id' => $register?->branch_id ?? $printer?->branch_id, 'printer_id' => $printer?->id,
            'cash_register_id' => $register?->id, 'user_id' => $u->id, 'document' => $data['document'], 'title' => $data['title'] ?? null,
            'url' => $this->path($data['url']), 'copies' => $data['copies'] ?? 1, 'status' => 'printing', 'attempts' => 1,
        ]);
        Printing::report($job->setRelation('printer', $printer), $data['status'], $data['error'] ?? null, $data['via'] ?? null);

        return response()->json(['id' => $job->id, 'status' => $job->status]);
    }

    /** جهاز فيه وسيط الطباعة يأخذ من طابور فرعه (local = أسماء الطابعات على الجهاز) */
    public function claim(Request $request): JsonResponse
    {
        $u = $this->user($request);
        $data = $request->validate(['branch' => ['required', 'integer'], 'local' => ['nullable', 'array', 'max:50'], 'local.*' => ['string', 'max:120'],
            'device' => ['nullable', 'array', 'max:20'], 'device.*' => ['integer'], 'agent' => ['sometimes', 'boolean']]);
        abort_unless(Printing::branchOf((int) $data['branch'], $u), 404);
        $jobs = Printing::claim($u, (int) $data['branch'], $data['local'] ?? [], 5, $data['device'] ?? [], $request->boolean('agent', true));

        return response()->json(['jobs' => $jobs->map(fn (PrintJob $j) => [
            'id' => $j->id, 'document' => $j->document, 'title' => $j->title, 'url' => url($j->url), 'copies' => $j->copies,
            'printer' => $j->printer?->client(), 'result_url' => route('print-jobs.result', $j),
        ])->values()]);
    }

    public function result(Request $request, PrintJob $job): JsonResponse
    {
        $u = $this->user($request);
        abort_unless($job->establishment_id === $u->establishment_id && (! $job->branch_id || $u->canAccessBranch($job->branch_id)), 404);
        $data = $request->validate(['status' => ['required', Rule::in(['printed', 'sent', 'failed'])], 'error' => ['nullable', 'string', 'max:500'], 'via' => ['nullable', Rule::in(['qz', 'network', 'serial', 'usb'])]]);
        $job = Printing::report($job->load('printer'), $data['status'], $data['error'] ?? null, $data['via'] ?? null);

        return response()->json(['id' => $job->id, 'status' => $job->status]);
    }

    /** شهادة المنصة لوسيط الطباعة (فارغة = بلا توقيع) */
    public function certificate(Request $request): Response
    {
        $this->user($request);

        return response((string) $this->pem('certificate'), 200, ['Content-Type' => 'text/plain', 'Cache-Control' => 'private, max-age=3600']);
    }

    /** توقيع طلب الوسيط (SHA512 وRSA) بمفتاح المنصة */
    public function sign(Request $request): Response
    {
        $this->user($request);
        $data = $request->validate(['request' => ['required', 'string', 'max:20000']]);
        $key = $this->pem('private_key');
        $sig = '';
        abort_unless($key && ($pk = openssl_pkey_get_private($key)) && openssl_sign($data['request'], $sig, $pk, OPENSSL_ALGO_SHA512), 404);

        return response(base64_encode($sig), 200, ['Content-Type' => 'text/plain']);
    }

    private function pem(string $key): ?string
    {
        $v = (string) config('services.qz.'.$key);
        if ($v === '') {
            return null;
        }

        return str_contains($v, '-----BEGIN') ? str_replace('\n', "\n", $v) : (is_readable($v) ? file_get_contents($v) : null);
    }

    /** الرابط داخل الموقع فقط (المسار والاستعلام) */
    private function path(string $url): string
    {
        $p = parse_url($url);

        return ($p['path'] ?? '/').(isset($p['query']) ? '?'.$p['query'] : '');
    }

    private function user(Request $request)
    {
        $u = $request->user();
        abort_unless($u->can('sell') || $u->can('kitchen') || $u->can('settings'), 403);

        return $u;
    }
}
