<?php

namespace App\Payments\LfeenPayments;

/**
 * رابط الإشعارات لدى لفين (TAS-3040، صلاحية webhooks.write): يُسجَّل بـ PUT webhook_endpoint {url}، ويصل السر في الرد
 * مرة واحدة فيُحفظ مشفّرًا فورًا. «تبديل السر» (rotate_secret) يعطي سرًا جديدًا ويبقى القديم صالحًا لدى لفين حتى
 * previous_secret_expires_at، و«إشعار تجريبي» يرسل الحدث webhook.ping إلى الرابط المسجّل.
 */
class Webhooks
{
    public function __construct(private Client $client) {}

    /** رابط النظام الذي يُسجَّل لدى لفين: LFEEN_PAY_WEBHOOK_URL، وإلا مسار الإشعارات على نطاق النظام */
    public static function url(): string
    {
        return (string) (config('lfeenpay.webhook_url') ?: route('payments.lfeen.webhook'));
    }

    /** حالة الرابط لدى لفين: url وenabled وsecret_hint وprevious_secret_expires_at */
    public function get(): array
    {
        return $this->client->get('webhook_endpoint');
    }

    /** @throws LfeenPaymentsException */
    public function register(string $url): array
    {
        return $this->keep($this->client->put('webhook_endpoint', ['url' => $url]));
    }

    /** @throws LfeenPaymentsException */
    public function rotate(): array
    {
        $old = Settings::value('webhook_secret');
        $r = $this->client->post('webhook_endpoint/rotate_secret');
        if (filled($old) && filled($r['secret'] ?? null)) {
            Settings::putPreviousSecret($old, $r['previous_secret_expires_at'] ?? now()->addDay()->toIso8601String());
        }

        return $this->keep($r);
    }

    /** @throws LfeenPaymentsException */
    public function test(): array
    {
        return $this->client->post('webhook_endpoint/test');
    }

    /** يحفظ السر إن وصل، ولا يعيده لأي عارض */
    private function keep(array $r): array
    {
        $secret = $r['secret'] ?? null;
        if (is_string($secret) && $secret !== '') {
            Settings::putSecret('webhook_secret', $secret);
        }
        unset($r['secret']);

        return $r + ['secret_saved' => is_string($secret) && $secret !== ''];
    }
}
