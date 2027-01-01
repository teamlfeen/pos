<?php

namespace App\Services;

use App\Models\OnlineStore;
use App\Models\StoreOpenAlert;
use App\Support\StoreDomain;
use Illuminate\Validation\ValidationException;

/** «أبلغني عند الافتتاح» في صفحة الصيانة (TAS-2920): يُحفظ الجوال، وتصله رسالة نصية حين يعود المتجر مفتوحًا */
class StoreOpenAlerts
{
    /** @return array{0: StoreOpenAlert, 1: bool} التنبيه، وهل كان مسجّلًا من قبل */
    public static function subscribe(OnlineStore $store, string $raw, ?int $partyId = null, ?string $ip = null): array
    {
        $phone = OnlineOrderService::phone($raw);
        if (! $phone) {
            throw ValidationException::withMessages(['phone' => __('رقم الجوال غير صحيح.')]);
        }
        $alert = StoreOpenAlert::firstOrNew(['online_store_id' => $store->id, 'phone' => $phone]);
        $already = $alert->exists && ! $alert->notified_at;
        $alert->fill(['party_id' => $partyId ?? $alert->party_id, 'locale' => app()->getLocale(), 'ip' => $ip, 'notified_at' => null])->save();

        return [$alert, $already];
    }

    /** يرسل لمن ينتظر افتتاح المتجر (حين يصير مفتوحًا فقط). يُرجع عدد من أُرسل إليهم */
    public static function notify(OnlineStore $store): int
    {
        if ($store->state() !== 'open' || ! OwnSms::available($store->establishment_id)) {
            return 0;
        }
        $sent = 0;
        $before = app()->getLocale();
        try {
            foreach ($store->openAlerts()->whereNull('notified_at')->orderBy('id')->limit(1000)->get() as $alert) {
                // نفد رصيد الرسائل: يبقى الباقون حتى يُشحن ويُفتح المتجر مرة أخرى
                if (! Outbox::canSend($store->establishment_id, 'store_open')) {
                    break;
                }
                app()->setLocale($alert->locale ?: 'ar');
                $vars = ['store' => $store->title(), 'url' => StoreDomain::route('store.show', $store->slug, true, $store->establishment)];
                $text = \App\Support\MessageTexts::apply($store->establishment, 'store_open', __('افتتح :store من جديد، ويسعدنا طلبك: :url', $vars), $vars);
                rescue(fn () => Outbox::send($store->establishment_id, $alert->phone, $text, 'store_open'));
                $alert->forceFill(['notified_at' => now()])->save();
                $sent++;
            }
        } finally {
            app()->setLocale($before);
        }

        return $sent;
    }
}
