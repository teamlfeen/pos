<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Establishment;
use App\Models\LfeenPayMerchant;
use App\Payments\LfeenPayments\Client;
use App\Payments\LfeenPayments\LfeenPaymentsException;
use App\Payments\LfeenPayments\Merchants;
use App\Payments\LfeenPayments\MockMerchants;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** المنشأة لدى بوابة دفع لفين من لوحة المنصة (TAS-2851 المرحلة 2): التسجيل والمزامنة والمستندات ونطاقات الرجوع */
class LfeenMerchantController extends Controller
{
    public function __construct(private Merchants $merchants) {}

    public function register(Establishment $store): RedirectResponse
    {
        return $this->run($store, fn () => $this->merchants->register($store), __('سُجّلت المنشأة لدى بوابة لفين.'));
    }

    public function sync(Establishment $store): RedirectResponse
    {
        return $this->run($store, fn () => $this->merchants->sync($store), __('حُدّثت بيانات المنشأة من بوابة لفين.'));
    }

    public function document(Request $request, Establishment $store): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(LfeenPayMerchant::DOCUMENTS))],
            'document' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ], ['document.max' => __('حجم الملف حتى 10 ميغابايت.'), 'document.mimes' => __('الملف PDF أو JPG أو PNG.')]);
        $file = $data['document'];

        return $this->run($store, fn () => $this->merchants->uploadDocument($store, $data['type'], (string) file_get_contents($file->getRealPath()), $file->getClientOriginalName()), __('رُفع المستند إلى بوابة لفين، وهو قيد مراجعتها.'));
    }

    public function addDomain(Request $request, Establishment $store): RedirectResponse
    {
        $data = $request->validate(['domain' => ['required', 'string', 'max:253']]);

        return $this->run($store, fn () => $this->merchants->addDomain($store, $data['domain']), __('أُضيف نطاق الرجوع.'));
    }

    public function deleteDomain(Establishment $store, string $domain): RedirectResponse
    {
        return $this->run($store, fn () => $this->merchants->deleteDomain($store, $domain), __('حُذف نطاق الرجوع.'));
    }

    /** في المحاكي فقط: قرار مراجعي لفين لتجربة الحالات */
    public function mockReview(Request $request, Establishment $store, Client $client): RedirectResponse
    {
        abort_unless($client->mode() === 'mock', 404);
        $data = $request->validate(['decision' => ['required', Rule::in(['approve', 'reject_documents', 'restrict', 'suspend'])]]);
        $link = $this->merchants->for($store);
        abort_unless($link?->registered(), 404);
        MockMerchants::review($link->merchant_id, match ($data['decision']) {
            'approve' => ['documents' => 'accept', 'status' => 'active'],
            'reject_documents' => ['documents' => 'reject', 'reason' => 'The document is not readable.'],
            'restrict' => ['status' => 'restricted'],
            'suspend' => ['status' => 'suspended'],
        });

        return $this->run($store, fn () => $this->merchants->sync($store), __('طُبّق قرار المحاكي.'));
    }

    /** نطاقات المنصة (تنتظر تفعيل لفين) من إعدادات بوابة لفين */
    public function addPlatformDomain(Request $request): RedirectResponse
    {
        $data = $request->validate(['domain' => ['required', 'string', 'max:253', 'regex:/^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/i']], ['domain.regex' => __('اكتب النطاق وحده مثل pos.roydigi.com.')]);

        return $this->platform(fn () => $this->merchants->addPlatformDomain(strtolower($data['domain'])), __('أُرسل النطاق إلى لفين، ويعمل بعد تفعيلهم له.'));
    }

    public function deletePlatformDomain(string $domain): RedirectResponse
    {
        return $this->platform(fn () => $this->merchants->deletePlatformDomain($domain), __('حُذف النطاق.'));
    }

    private function run(Establishment $store, callable $action, string $done): RedirectResponse
    {
        $back = redirect()->route('admin.stores.show', $store)->withFragment('lfeen-merchant');
        try {
            $action();
        } catch (LfeenPaymentsException $e) {
            return $back->with('warning', $this->explain($e));
        }

        return $back->with('status', $done);
    }

    private function platform(callable $action, string $done): RedirectResponse
    {
        $back = redirect()->route('admin.store-payments.index', ['tab' => 'settings'])->withFragment('lfeen-domains');
        try {
            $action();
        } catch (LfeenPaymentsException $e) {
            if ($e->errorCode === 'return_domain_already_exists') {
                return $back->with('warning', __('النطاق مسجّل من قبل.'));
            }

            return $back->with('warning', $this->explain($e));
        }

        return $back->with('status', $done);
    }

    private function explain(LfeenPaymentsException $e): string
    {
        $why = match ($e->errorCode) {
            'parameter_invalid' => __('رفض لفين الحقل :param.', ['param' => $e->param ?? '—']),
            'connection_failed' => __('تعذّر الاتصال ببوابة لفين.'),
            'rate_limited' => __('طلبات كثيرة، أعد المحاولة بعد :s ثانية.', ['s' => $e->retryAfter ?? 60]),
            'invalid_client', 'invalid_token', 'insufficient_scope' => __('بيانات العميل أو صلاحياته غير مقبولة لدى لفين.'),
            default => __('ردّ لفين بالخطأ :code.', ['code' => $e->errorCode]),
        };

        return $why.($e->requestId ? ' '.__('رقم الطلب: :id', ['id' => $e->requestId]) : '');
    }
}
