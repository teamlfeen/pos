<?php

namespace App\Notifications;

use App\Models\PlatformCarrier;
use App\Models\ShippingCarrier;
use App\Support\Brand;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * رسالة تفعيل شركة شحن (طلب حسن #36، TAS-3774): ما فُعّل، والسعر للعميل وتكلفة الشحنة، وطريقة الاستلام، وكيف تُصدر البوليصة.
 * باسم الشركة الفعلية فقط، فالمزود الوسيط للمنصة لا يظهر. بالبريد وفي الجرس.
 */
class CarrierEnabled extends Notification
{
    use Concerns\LocalizedTexts;

    public function __construct(public PlatformCarrier $carrier, public ShippingCarrier $row) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function title(): string
    {
        return __('فُعّلت :name لشحن طلبات متجرك', ['name' => $this->carrier->name()]);
    }

    /** @return list<string> أسطر الرسالة بالترتيب */
    public function lines(): array
    {
        $c = $this->carrier;
        $money = fn ($v) => number_format((float) $v, 2);
        $cities = $this->row->settings['cities'] ?? [];
        $lines = [
            __('الخدمة: :service.', ['service' => PlatformCarrier::serviceName($c->serviceKey())]),
            __('السعر للعميل: :price ر.س للشحنة حتى :kg كجم', ['price' => $money($this->row->base_fee), 'kg' => rtrim(rtrim(number_format((float) $this->row->base_weight, 2), '0'), '.')])
                .((float) $this->row->per_kg > 0 ? __('، ولكل كجم زائد :per ر.س', ['per' => $money($this->row->per_kg)]) : '')
                .($this->row->free_over !== null ? __('، ومجاني للطلبات من :min ر.س', ['min' => $money($this->row->free_over)]) : '').'.',
            $cities ? trans_choice('{1} تخدم مدينة واحدة اخترتها.|{2} تخدم مدينتين اخترتهما.|[3,10] تخدم :count مدن اخترتها.|[11,*] تخدم :count مدينة اخترتها.', count($cities), ['count' => count($cities)])
                : __('تخدم كل المدن التي تصل إليها الشركة.'),
        ];

        return [...$lines, ...match ($this->row->connection()) {
            'platform' => [
                __('التكلفة عليك: :cost ر.س للشحنة', ['cost' => $money($c->cost)]).((float) $c->cost_per_kg > 0 ? __('، ولكل كجم زائد :per ر.س', ['per' => $money($c->cost_per_kg)]) : '')
                    .__('، تُخصم من محفظة مدفوعاتك عند إصدار البوليصة، وتُرد إذا أُلغيت الشحنة قبل استلامها.'),
                __('الاستلام: يأتي مندوب :name إلى عنوان الفرع المسجّل في المتجر.', ['name' => $c->name()]),
                __('البوليصة: اقبل الطلب، ثم اضغط «إنشاء البوليصة لدى :name» في صفحته واطبعها وألصقها على الشحنة. التتبع يصلك ويصل عميلك تلقائيًا.', ['name' => $c->name()]),
            ],
            'contract' => [
                __('التكلفة عليك: حسب عقدك مع :name، ولا خصم من محفظتك.', ['name' => $c->name()]),
                __('الاستلام: حسب ما اتفقت عليه مع :name في عقدك.', ['name' => $c->name()]),
                __('البوليصة: اقبل الطلب، ثم اضغط «إنشاء البوليصة لدى :name» في صفحته فتُنشأ على حسابك لديها. اضغط «فحص الربط» في صفحة الشحن للتأكد من المفاتيح.', ['name' => $c->name()]),
            ],
            default => [
                __('التكلفة عليك: حسب اتفاقك مع :name.', ['name' => $c->name()]),
                __('الاستلام: تتفق مع :name على استلام الشحنات أو تسليمها في فروعها.', ['name' => $c->name()]),
                __('البوليصة: أنشئها في موقع :name، ثم اكتب رقمها في صفحة الطلب ليتابعه عميلك.', ['name' => $c->name()]),
            ],
        }];
    }

    public function body(): string
    {
        return implode("\n", $this->lines());
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject($this->title().' — '.Brand::name())
            ->greeting(__('مرحبًا :name', ['name' => $notifiable->name]))
            ->line($this->title().'.');
        foreach ($this->lines() as $line) {
            $mail->line($line);
        }

        return $mail->action(__('الشحن والتوصيل'), route('shipping.index'))
            ->salutation(__('فريق :app', ['app' => Brand::name()]));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'carrier_enabled', 'title' => $this->title(), 'body' => $this->body(), 'i18n' => $this->texts(),
            'ref_type' => 'shipping', 'ref_id' => $this->row->id, 'tone' => 'good',
        ];
    }
}
