<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mcp\Assistants;
use App\Models\DataRequest;
use App\Models\McpGrant;
use App\Models\OnlineStore;
use App\Models\PlatformAdmin;
use App\Models\PlatformRole;
use App\Models\PlatformSetting;
use App\Payments\IbanVerification;
use App\Platform\AdminNav;
use App\Services\Absher;
use App\Services\Nafath;
use App\Shipping\PlatformOto;
use App\Shipping\PlatformTorod;
use App\Support\GoogleMaps;
use App\Support\Sms;
use Illuminate\View\View;

/**
 * الصفحة الرئيسية لمساحة الإعدادات (TAS-3421): بطاقة لكل إعداد يفتحه المشرف وحالته الآن
 * (التكامل مفعّل أو لا، وأعضاء الفريق، ووقت حجز الكمية، وطلبات البيانات الجديدة).
 * تُفتح لمن يفتح صفحة واحدة على الأقل في المساحة، فالمساحة الفارغة لا تظهر ولا تُفتح.
 */
class SettingsController extends Controller
{
    /** التكاملات: المسار => دالة تُرجع [مفعّل؟، الوصف] */
    private function integrations(): array
    {
        return [
            'admin.shipping.edit' => fn () => [PlatformTorod::enabled() || PlatformOto::enabled(), __('شحن طلبات المتاجر بحساب المنصة لدى شركات الشحن')],
            'admin.sms.edit' => fn () => [Sms::driver() !== 'log', __('رموز التحقق والتنبيهات برسائل نصية')],
            'admin.mail.edit' => fn () => [\App\Support\MailSenders::on(), __('عناوين بريد الإرسال لكل غرض ودخول خادم البريد')],
            'admin.maps.edit' => fn () => [GoogleMaps::enabled(), __('خرائط Google ومواقع الفروع والعنوان الوطني')],
            'admin.nafath.edit' => fn () => [Nafath::enabled(), __('توثيق هوية التاجر عبر نفاذ')],
            'admin.absher.edit' => fn () => [Absher::enabled(), __('التحقق من جوال التاجر عبر أبشر')],
            'admin.iban-verification.edit' => fn () => [IbanVerification::enabled(), __('مطابقة الآيبان مع اسم صاحب حساب التسوية')],
            'admin.ai-assistants.edit' => fn () => [collect(array_keys(Assistants::ALL))->contains(fn ($k) => filled(PlatformSetting::get('ai_assistants')[$k] ?? null) || filled(config('services.ai_assistants.'.$k))),
                __('ربط المتاجر بالمساعدات الذكية مثل ChatGPT')],
            'admin.ai-models.edit' => fn () => [\App\Support\AiModels::enabled(), __('مساعد لفين في صندوق الدعم يحاور التجار بـ Claude أو ChatGPT أو Gemini')],
        ];
    }

    public function __invoke(): View
    {
        $admin = auth('platform')->user();
        $groups = AdminNav::visible($admin, 'settings');
        abort_unless($groups, 403, __('ليست لديك صلاحية لهذه الصفحة. اطلبها من مدير المنصة.'));

        $checks = $this->integrations();
        $integrations = collect($groups['التكاملات'] ?? [])->map(function ($item) use ($checks) {
            [$on, $desc] = ($checks[$item[0]] ?? fn () => [false, ''])();

            return ['route' => $item[0], 'label' => $item[1], 'icon' => $item[2], 'on' => (bool) $on, 'desc' => $desc];
        });

        $platform = collect($groups['المنصة'] ?? [])->map(fn ($item) => ['route' => $item[0], 'label' => $item[1], 'icon' => $item[2]] + match ($item[0]) {
            'admin.team.index' => ['desc' => __('المشرفون والأقسام والأدوار وصلاحياتها'), 'admins' => $admins = PlatformAdmin::where('is_active', true)->count(), 'roles' => $roles = PlatformRole::count(),
                'status' => __(':n مشرف نشط · :m دور', ['n' => $admins, 'm' => $roles]), 'count' => null],
            'admin.store-settings.edit' => ['desc' => __('الإعدادات العامة للمتاجر وفئات الأنشطة'),
                'status' => ($lock = OnlineStore::reserveLock()) ? __('حجز الكمية موحّد: :when', ['when' => __(OnlineStore::RESERVE_ON[$lock] ?? $lock)]) : __('يختار كل تاجر وقت حجز الكمية'), 'count' => null],
            'admin.data-requests.index' => ['desc' => __('طلبات الاطلاع على البيانات الشخصية أو حذفها'),
                'status' => ($n = DataRequest::where('status', 'new')->count()) ? __(':n طلب جديد', ['n' => $n]) : __('لا توجد طلبات جديدة'), 'count' => $n],
            default => ['desc' => '', 'status' => '', 'count' => null],
        });

        return view('admin.settings', [
            'integrations' => $integrations,
            'platform' => $platform,
            'onCount' => $integrations->where('on', true)->count(),
        ]);
    }
}
