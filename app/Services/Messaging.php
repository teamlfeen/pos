<?php

namespace App\Services;

use App\Jobs\NotifyConversationCustomer;
use App\Mail\AccountNotice;
use App\Models\Conversation;
use App\Models\ConversationMessage;
use App\Models\Establishment;
use App\Models\OnlineStore;
use App\Models\PlatformAdmin;
use App\Models\User;
use App\Notifications\StaffUpdate;
use App\Support\Addons;
use App\Support\Sms;
use App\Support\StoreDomain;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * المراسلة (TAS-2916): كتابة الرسائل بمرفقاتها، وعدادات غير المقروء، وإعادة فتح المحادثة المغلقة عند رد جديد،
 * والإشعارات: جرس الموظفين لرسالة العميل أو رد المنصة، ورسالة نصية أو بريد للعميل برابط المحادثة.
 */
class Messaging
{
    public const MAX_FILES = 5;

    public const MAX_KB = 5120;

    public const MIMES = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];

    /** طرق إبلاغ العميل بالرد: auto = البريد إن كان للعميل بريد، وإلا رسالة نصية إن توفر مزوّد */
    /** دقائق الانتظار قبل إبلاغ العميل بالرد: إن قرأه فيها فلا إبلاغ */
    public const NOTIFY_DELAY = 2;

    public const NOTIFY = ['auto' => 'تلقائي (البريد إن وُجد، وإلا رسالة نصية)', 'sms' => 'رسالة نصية', 'email' => 'البريد الإلكتروني', 'none' => 'لا أرسل إشعارًا'];

    /** قواعد الرسالة المشتركة (النص أو مرفق واحد على الأقل) */
    public static function rules(): array
    {
        return [
            'body' => ['nullable', 'string', 'max:5000', 'required_without:files'],
            'files' => ['nullable', 'array', 'max:'.self::MAX_FILES],
            'files.*' => ['file', 'max:'.self::MAX_KB, 'mimes:'.implode(',', self::MIMES)],
        ];
    }

    public static function attributes(): array
    {
        return ['body' => __('نص الرسالة'), 'files' => __('المرفقات'), 'files.*' => __('المرفق')];
    }

    /** إعدادات المراسلة للمنشأة (establishments.settings.messaging) */
    public static function settings(Establishment $est): array
    {
        $s = $est->settings['messaging'] ?? [];

        return [
            'notify' => isset(self::NOTIFY[$s['notify'] ?? '']) ? $s['notify'] : 'auto',
            'store_button' => (bool) ($s['store_button'] ?? true),
            'auto_reply' => trim((string) ($s['auto_reply'] ?? '')) ?: null,
        ];
    }

    /** هل يتواصل عملاء هذه المنشأة معها من المتجر؟ */
    public static function customersOn(Establishment $est): bool
    {
        return Addons::on($est, 'messages') && self::settings($est)['store_button'];
    }

    /** يبدأ محادثة برسالتها الأولى */
    public static function start(array $attrs, string $sender, ?string $body, array $files = [], ?User $user = null, ?PlatformAdmin $admin = null): Conversation
    {
        return DB::transaction(function () use ($attrs, $sender, $body, $files, $user, $admin) {
            $c = Conversation::create($attrs + ['created_by_user_id' => $user?->id]);
            self::post($c, $sender, $body, $files, $user, $admin);
            // الرد الآلي على أول رسالة من العميل
            if ($sender === 'customer' && ($auto = self::settings($c->establishment)['auto_reply'])) {
                self::post($c, 'system', $auto);
            }

            return $c->fresh();
        });
    }

    /** يضيف رسالة ويحدّث المحادثة ثم يرسل الإشعارات */
    public static function post(Conversation $c, string $sender, ?string $body, array $files = [], ?User $user = null, ?PlatformAdmin $admin = null): ConversationMessage
    {
        $stored = self::store($c, $files);
        $m = DB::transaction(function () use ($c, $sender, $body, $stored, $user, $admin) {
            $m = $c->messages()->create([
                'sender' => $sender, 'user_id' => $user?->id, 'platform_admin_id' => $admin?->id,
                'body' => ($body = trim((string) $body)) === '' ? null : $body, 'attachments' => $stored ?: null,
            ]);
            // الرد الآلي لا يغيّر من ينتظر الرد ولا عدادات غير المقروء
            $c->forceFill($sender === 'system' ? ['last_message_at' => now()] : [
                'last_sender' => $sender, 'last_message_at' => now(),
                'merchant_unread' => $sender === 'merchant' ? 0 : $c->merchant_unread + 1,
                'other_unread' => $sender === 'merchant' ? $c->other_unread + 1 : 0,
                // رد جديد من أي طرف يعيد فتح المحادثة المغلقة
                ...($c->status === 'closed' && $sender !== 'system' ? ['status' => 'open', 'closed_at' => null] : []),
            ])->save();

            return $m;
        });
        self::notify($c, $m);

        return $m;
    }

    /** يقرأ الطرف المحادثة: merchant أو other (العميل أو المنصة) */
    public static function markRead(Conversation $c, string $side): void
    {
        $col = $side === 'merchant' ? 'merchant_unread' : 'other_unread';
        if ($c->{$col} > 0) {
            $c->forceFill([$col => 0])->saveQuietly();
        }
    }

    public static function close(Conversation $c): void
    {
        $c->forceFill(['status' => 'closed', 'closed_at' => now()])->save();
    }

    public static function reopen(Conversation $c): void
    {
        $c->forceFill(['status' => 'open', 'closed_at' => null])->save();
    }

    /** يُبدل {name} و{order} و{store} في الرد الجاهز */
    public static function fill(string $text, Conversation $c): string
    {
        return strtr($text, [
            '{name}' => $c->party?->name ?? '',
            '{order}' => $c->order ? '#'.$c->order->number : '',
            '{store}' => $c->store?->title() ?? $c->establishment->name,
        ]);
    }

    /** الموظفون الذين يرون صندوق الرسائل */
    public static function staff(Establishment $est): Collection
    {
        return User::where('establishment_id', $est->id)->where('is_active', true)->orderBy('name')->get()
            ->filter(fn (User $u) => $u->canRoute('inbox.index'))->values();
    }

    /** رابط العميل للمحادثة (على نطاق المتجر الخاص إن وُجد) */
    public static function customerUrl(Conversation $c): string
    {
        return StoreDomain::route('store.conversation', $c->access_token, true, $c->establishment);
    }

    /** يحفظ المرفقات على القرص الخاص */
    private static function store(Conversation $c, array $files): array
    {
        return collect($files)->filter(fn ($f) => $f instanceof UploadedFile && $f->isValid())->take(self::MAX_FILES)->map(function (UploadedFile $f) use ($c) {
            $ext = strtolower($f->getClientOriginalExtension() ?: $f->extension());

            return [
                'path' => $f->storeAs('conversations/'.$c->establishment_id, Str::random(32).'.'.$ext, 'local'),
                'name' => Str::limit($f->getClientOriginalName(), 120, ''),
                'mime' => $f->getMimeType(),
                'size' => $f->getSize(),
            ];
        })->values()->all();
    }

    private static function notify(Conversation $c, ConversationMessage $m): void
    {
        $preview = Str::limit(preg_replace('/\s+/u', ' ', (string) $m->body) ?: __('مرفق'), 90);
        match ($m->sender) {
            'customer' => self::bell($c, self::recipients($c), __('رسالة من :name', ['name' => $c->counterpart()]), $preview, 'conversation'),
            'platform' => self::bell($c, self::supportRecipients($c), __('رد دعم المنصة: :subject', ['subject' => $c->subject]), $preview, 'support'),
            'merchant' => $c->isSupport() ? null : self::notifyCustomer($c, $preview),
            default => null,
        };
    }

    /** إشعار واحد غير مقروء لكل محادثة: لا يتكرر الجرس مع كل رسالة جديدة قبل أن يفتحها الموظف */
    private static function bell(Conversation $c, Collection $users, string $title, string $body, string $ref): void
    {
        foreach ($users as $u) {
            $pending = $u->unreadNotifications()->where('type', StaffUpdate::class)->latest()->limit(50)->get()
                ->contains(fn ($n) => ($n->data['ref_type'] ?? null) === $ref && (int) ($n->data['ref_id'] ?? 0) === $c->id);
            if (! $pending) {
                StaffUpdate::send($u, null, new StaffUpdate('message', $title, $body, $ref, $c->id));
            }
        }
    }

    /** المسؤول عن المحادثة، وإلا كل من يرى صندوق الرسائل */
    private static function recipients(Conversation $c): Collection
    {
        return $c->assignee && $c->assignee->is_active !== false ? collect([$c->assignee]) : self::staff($c->establishment);
    }

    /** فاتح التذكرة ومالك المنشأة */
    private static function supportRecipients(Conversation $c): Collection
    {
        return User::where('establishment_id', $c->establishment_id)->where('is_active', true)
            ->where(fn ($q) => $q->where('id', $c->created_by_user_id)->orWhere('role', 'owner'))->get();
    }

    /**
     * يُبلَّغ العميل بأول رد لم يقرأه فقط، فلا تصله رسالة مع كل سطر. والإبلاغ بعد NOTIFY_DELAY دقائق:
     * إن قرأ العميل الرد قبلها (الصفحة مفتوحة عنده) فلا يُرسل شيء (طلب حسن 06/12).
     */
    private static function notifyCustomer(Conversation $c, string $preview): void
    {
        if ($c->other_unread !== 1) {
            return;
        }
        NotifyConversationCustomer::dispatch($c->id, $preview)->delay(now()->addMinutes(self::NOTIFY_DELAY));
    }

    /** إرسال إبلاغ العميل إن بقي الرد غير مقروء. التلقائي: البريد إن وُجد (بلا تكلفة)، وإلا رسالة نصية مع مزوّد فعلي */
    public static function deliverToCustomer(Conversation $c, string $preview): void
    {
        if ($c->other_unread < 1 || \App\Platform\Sandbox::on($c->establishment_id)) {
            return;
        }
        // العميل الضيف (طلب بلا حساب) يُبلَّغ على جوال الطلب
        $phone = $c->party?->phone ?? $c->order?->customer_phone;
        $email = filter_var($c->party?->email, FILTER_VALIDATE_EMAIL) ? $c->party->email : null;
        $how = self::settings($c->establishment)['notify'];
        $name = $c->store?->title() ?? $c->establishment->name;
        $url = self::customerUrl($c);
        $mail = fn () => rescue(fn () => Mail::to($email)->send((new AccountNotice(
            __('رد جديد من :store', ['store' => $name]), $c->counterpart(), [__('موضوع المحادثة: :subject', ['subject' => $c->subject]), $preview], url: $url, button: __('عرض المحادثة والرد'),
        ))->withSymfonyMessage(fn ($m) => \App\Support\MailSenders::tag($m, 'orders', $name, \App\Support\MailSenders::storeReplyTo($c->store)))), null, false);
        $vars = ['store' => $name, 'text' => Str::limit($preview, 60), 'url' => $url];
        $smsText = \App\Support\MessageTexts::apply($c->establishment, 'chat_reply', __('رد :store على رسالتك: :text', $vars)."\n".$url, $vars);
        $sms = fn () => rescue(fn () => Outbox::send($c->establishment_id, $phone, $smsText, 'chat_reply'), false, false);

        match (true) {
            $how === 'none' => null,
            $how === 'email' => $email && $mail(),
            $how === 'sms' => $phone && OwnSms::available($c->establishment) && $sms(),
            $email !== null => $mail(), // التلقائي: لا نصية ولا واتساب ما دام للعميل بريد
            default => $phone && (Sms::driver() !== 'log' || OwnSms::active($c->establishment)) && $sms(),
        };
    }

    /** المتجر الذي تظهر به المحادثة للعميل */
    public static function storeFor(Establishment $est): ?OnlineStore
    {
        return OnlineStore::where('establishment_id', $est->id)->orderBy('id')->first();
    }
}
