<?php

namespace App\Services;

use App\Models\Complaint;
use App\Models\ComplaintMessage;
use App\Models\Conversation;
use App\Models\OnlineStore;
use App\Models\PlatformAdmin;
use App\Notifications\ComplaintAlert;
use App\Platform\AdminAccess;
use App\Support\Brand;
use App\Support\Sms;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Support\Traits\Localizable;
use Illuminate\Validation\ValidationException;

/**
 * بوابة الشكاوى (TAS-3766): تُرسل الشكوى ثم يتحقق مقدّمها من جواله أو بريده برمز، فتأخذ رقمًا مرجعيًا ومهلة رد حسب أولويتها،
 * ويتابعها بالرقم ووسيلة التواصل أو برابط المتابعة. المنصة ترد وتضيف ملاحظات داخلية وتسند وتغيّر الحالة، ويُشعَر مقدّمها بكل تغيير.
 * لا تظهر بيانات مقدّم الشكوى في أي صفحة عامة، ووسيلة التواصل مخفية جزئيًا.
 */
class Complaints
{
    use Localizable;

    public const CODE_MINUTES = 10;

    public const MAX_ATTEMPTS = 5;

    public const MAX_SENDS = 4;

    public const RESEND_SECONDS = 60;

    /** المرفقات: حتى 3 ملفات صور أو PDF، كل منها حتى 5 م.ب */
    public const FILE_RULES = ['nullable', 'array', 'max:3'];

    public const FILE_ITEM = ['file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'];

    /** الشكوى غير المؤكدة تُحذف بعد هذه المدة */
    public const UNVERIFIED_HOURS = 24;

    /** @param  array{role:string,type:string,store?:?string,subject:string,body:string,name:string,channel:string,contact:string}  $data  @param  list<UploadedFile>  $files */
    public function submit(array $data, array $files, ?string $ip): Complaint
    {
        $store = self::resolveStore($data['store'] ?? null);
        $c = Complaint::create([
            'token' => Str::random(48), 'role' => $data['role'], 'type' => $data['type'],
            'online_store_id' => $store?->id, 'establishment_id' => $store?->establishment_id, 'store_text' => $data['store'] ?? null,
            'subject' => $data['subject'], 'body' => $data['body'], 'name' => $data['name'], 'channel' => $data['channel'], 'contact' => $data['contact'],
            'priority' => Complaint::TYPES[$data['type']][2] ?? 'normal', 'locale' => app()->getLocale(), 'ip' => $ip,
        ]);
        if ($files) {
            $c->messages()->create(['author' => 'complainant', 'files' => $this->store($c, $files)]);
        }
        $this->sendCode($c);

        return $c;
    }

    /**
     * المتجر المعني من رابطه (نطاق المتجر الخاص أو /s/<slug>) أو اسمه كما يُعرض للجمهور، أو null.
     * لا تُذكر للزائر نتيجة المطابقة، فلا تكشف البوابة متاجر غير منشورة.
     */
    public static function resolveStore(?string $text): ?OnlineStore
    {
        $text = trim((string) $text);
        if ($text === '') {
            return null;
        }
        if (preg_match('~^(?:https?://)?([^/\s]+)(/[^\s]*)?$~i', $text, $m) && str_contains($m[1], '.')) {
            // رابط المتجر: /s/<slug> أو <slug> على نطاق المنصة، أو نطاق المتجر الخاص
            $host = preg_replace('/^www\./', '', strtolower($m[1]));
            $slug = preg_match('~^/(?:s/)?([a-z0-9-]{3,40})~i', $m[2] ?? '', $s) ? strtolower($s[1]) : null;
            $store = $slug ? OnlineStore::where('slug', $slug)->first() : null;
            $est = $store ? null : \App\Models\EstablishmentDomain::query()->where('domain', $host)->whereNotNull('verified_at')->value('establishment_id');

            return $store ?? ($est ? OnlineStore::where('establishment_id', $est)->where('is_active', true)->orderBy('id')->first() : null);
        }

        return OnlineStore::where('is_active', true)->where(fn ($q) => $q->where('name', $text)->orWhere('slug', Str::slug($text)))->first();
    }

    /** يرسل رمز التحقق إلى الجوال أو البريد، بمهلة بين الرسائل وحد في الساعة */
    public function sendCode(Complaint $c): void
    {
        if ($c->code_sent_at && $c->code_sent_at->diffInSeconds(now(), true) < self::RESEND_SECONDS) {
            throw ValidationException::withMessages(['code' => __('أُرسل رمز قبل قليل — انتظر دقيقة ثم أعد الإرسال.')]);
        }
        if ($c->code_sends >= self::MAX_SENDS && $c->code_sent_at?->gt(now()->subHour())) {
            throw ValidationException::withMessages(['code' => __('طلبت رموزًا كثيرة — حاول بعد ساعة.')]);
        }
        $code = (string) random_int(100000, 999999);
        $text = __('رمز التحقق لشكواك في :app: :code', ['app' => Brand::name(), 'code' => $code]);
        $sent = $c->channel === 'phone' ? Outbox::send(null, $c->contact, $text, 'complaint')
            : rescue(fn () => Mail::raw($text, fn ($m) => \App\Support\MailSenders::tag($m->to($c->contact)->subject(__('رمز التحقق — :app', ['app' => Brand::name()])), 'support')) || true, false);
        if (! $sent) {
            throw ValidationException::withMessages(['code' => __('تعذر إرسال الرمز — حاول بعد قليل.')]);
        }
        $c->forceFill(['code_hash' => self::hash($code), 'code_attempts' => 0, 'code_sent_at' => now(),
            'code_sends' => $c->code_sent_at?->gt(now()->subHour()) ? $c->code_sends + 1 : 1])->save();
        // بيئة التطوير وحدها: الرمز ظاهر في صفحة التحقق للتجربة
        if ($c->channel === 'phone' ? Sms::exposesCode() : ! app()->isProduction()) {
            session()->put('complaint_debug_code', $code);
        }
    }

    /** يتحقق من الرمز: تأخذ الشكوى رقمها ومهلتها، ويُرسل الرقم إلى مقدّمها ويُبلَّغ فريق المنصة */
    public function verify(Complaint $c, string $code): void
    {
        if (! $c->code_hash || ! $c->code_sent_at || $c->code_sent_at->lt(now()->subMinutes(self::CODE_MINUTES)) || $c->code_attempts >= self::MAX_ATTEMPTS) {
            throw ValidationException::withMessages(['code' => __('انتهت صلاحية الرمز — اطلب رمزًا جديدًا.')]);
        }
        $digits = preg_replace('/\D/', '', strtr($code, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']));
        if (! hash_equals($c->code_hash, self::hash($digits))) {
            $c->increment('code_attempts');
            $left = self::MAX_ATTEMPTS - $c->code_attempts;
            throw ValidationException::withMessages(['code' => $left > 0 ? trans_choice('{1} الرمز غير صحيح — بقيت محاولة واحدة.|{2} الرمز غير صحيح — بقيت محاولتان.|[3,*] الرمز غير صحيح — بقيت :count محاولات.', $left) : __('انتهت المحاولات — اطلب رمزًا جديدًا.')]);
        }
        $c->forceFill(['status' => 'new', 'code_hash' => null, 'verified_at' => now(), 'reference' => self::reference(),
            'due_at' => Conversation::dueFor($c->priority)])->save();
        session()->forget('complaint_debug_code');
        $this->tell($c, fn () => __('استلمنا شكواك برقم :ref، ونرد عليك خلال :hours ساعة. تابعها من الرابط: :url', ['ref' => $c->reference, 'hours' => Conversation::SLA_HOURS[$c->priority] ?? 24, 'url' => self::trackUrl($c)]));
        $admins = AdminAccess::recipients('complaints');
        $admins->isNotEmpty() && rescue(fn () => Notification::send($admins, new ComplaintAlert($c, 'شكوى جديدة '.$c->reference, [
            'النوع: '.(Complaint::TYPES[$c->type][0] ?? $c->type).'.', 'الموضوع: '.$c->subject.'.',
            'الأولوية: '.(Conversation::PRIORITIES[$c->priority] ?? $c->priority).'، والمهلة حتى '.$c->due_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i').'.',
        ])));
    }

    /** رقم مرجعي قصير يُقرأ ويُكتب بسهولة: C ثم السنة والشهر وأربعة أرقام */
    private static function reference(): string
    {
        do {
            $ref = 'C'.now()->format('ym').random_int(1000, 9999);
        } while (Complaint::where('reference', $ref)->exists());

        return $ref;
    }

    /** يجد الشكوى المؤكدة برقمها ووسيلة التواصل التي أُرسلت بها (الجوال أو البريد) */
    public static function find(string $reference, string $contact): ?Complaint
    {
        $c = Complaint::query()->where('reference', strtoupper(trim($reference)))->whereNotNull('verified_at')->first();

        return $c && hash_equals(self::normalizeContact($c->contact), self::normalizeContact($contact)) ? $c : null;
    }

    public static function normalizeContact(string $v): string
    {
        $v = strtolower(trim(strtr($v, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9'])));
        if (! str_contains($v, '@')) {
            $v = preg_replace('/\D/', '', $v);
            $v = preg_replace('/^(?:00966|966)/', '0', $v);
        }

        return $v;
    }

    public static function trackUrl(Complaint $c): string
    {
        return route($c->locale === 'en' ? 'complaints.en.show' : 'complaints.show', $c->token);
    }

    /** رد مقدّم الشكوى: يعيدها إلى المنصة إن كانت تنتظره أو حُلّت (ما لم تُغلق) */
    public function reply(Complaint $c, ?string $body, array $files): void
    {
        if ($c->status === 'closed') {
            throw ValidationException::withMessages(['body' => __('أُغلقت هذه الشكوى. قدّم شكوى جديدة إن احتجت.')]);
        }
        $c->messages()->create(['author' => 'complainant', 'body' => $body ?: null, 'files' => $files ? $this->store($c, $files) : null]);
        $back = in_array($c->status, ['waiting', 'resolved'], true);
        $c->forceFill(['status' => $back ? 'open' : $c->status] + ($back ? ['due_at' => Conversation::dueFor($c->priority), 'resolved_at' => null] : []))->save();
        $c->assignee && rescue(fn () => Notification::send($c->assignee, new ComplaintAlert($c, 'رد جديد على الشكوى '.$c->reference, [Str::limit((string) $body, 300)])));
    }

    /** تقييم الحل بعد الإغلاق (1–5) مرة واحدة */
    public function rate(Complaint $c, int $rating, ?string $note): void
    {
        if (! $c->canRate()) {
            throw ValidationException::withMessages(['rating' => __('قيّمت هذه الشكوى من قبل، أو لم تُغلق بعد.')]);
        }
        $c->forceFill(['rating' => max(1, min(5, $rating)), 'rating_note' => $note ?: null])->save();
    }

    /** رد المنصة العام (يُشعَر مقدّمها) أو ملاحظتها الداخلية (لا يراها) */
    public function answer(Complaint $c, PlatformAdmin $admin, ?string $body, array $files, bool $internal, bool $waitForReply): void
    {
        $c->messages()->create(['author' => 'platform', 'platform_admin_id' => $admin->id, 'internal' => $internal, 'body' => $body ?: null, 'files' => $files ? $this->store($c, $files) : null]);
        if ($internal) {
            return;
        }
        $c->forceFill(['first_response_at' => $c->first_response_at ?? now(), 'status' => $waitForReply ? 'waiting' : ($c->status === 'new' ? 'open' : $c->status),
            'assigned_admin_id' => $c->assigned_admin_id ?? $admin->id])->save();
        $this->tell($c, fn () => __('رد فريق :app على شكواك :ref. اطلع عليه من الرابط: :url', ['app' => Brand::name(), 'ref' => $c->reference, 'url' => self::trackUrl($c)]));
    }

    /** تغيير الحالة أو الأولوية أو المسؤول أو المهلة: سطر في السجل، ويُشعَر مقدّمها بتغيير الحالة */
    public function update(Complaint $c, PlatformAdmin $admin, array $data): void
    {
        $was = $c->status;
        $priorityChanged = ($data['priority'] ?? $c->priority) !== $c->priority;
        $c->fill(array_intersect_key($data, array_flip(['status', 'priority', 'assigned_admin_id'])));
        if (array_key_exists('due_at', $data) && $data['due_at']) {
            $c->due_at = $data['due_at'];
        } elseif ($priorityChanged) {
            $c->due_at = ($c->verified_at ?? now())->copy()->addHours(Conversation::SLA_HOURS[$c->priority] ?? 24);
        }
        if ($c->status !== $was) {
            $c->resolved_at = in_array($c->status, ['resolved', 'closed'], true) ? ($c->resolved_at ?? now()) : null;
        }
        $c->save();
        if ($c->status !== $was) {
            $c->messages()->create(['author' => 'system', 'platform_admin_id' => $admin->id, 'body' => 'status:'.$c->status]);
            $this->tell($c, fn () => __('تغيّرت حالة شكواك :ref إلى «:status». التفاصيل: :url', ['ref' => $c->reference, 'status' => __(Complaint::STATUSES[$c->status][1]), 'url' => self::trackUrl($c)]));
        }
    }

    /** يبلّغ مقدّم الشكوى بوسيلته وبلغته (النص يُبنى بلغة الشكوى لا بلغة لوحة المنصة) @param \Closure(): string $text */
    private function tell(Complaint $c, \Closure $text): void
    {
        rescue(fn () => $this->withLocale($c->locale, function () use ($c, $text) {
            $text = $text();
            if ($c->channel === 'phone') {
                Outbox::send(null, $c->contact, $text, 'complaint');
            } else {
                Notification::route('mail', $c->contact)->notify(new class($text, $c->reference) extends \Illuminate\Notifications\Notification
                {
                    public function __construct(public string $text, public ?string $ref) {}

                    public function via(object $n): array
                    {
                        return ['mail'];
                    }

                    public function toMail(object $n): MailMessage
                    {
                        return (new MailMessage)->subject(__('شكواك :ref — :app', ['ref' => $this->ref, 'app' => Brand::name()]))->line($this->text)
                            ->withSymfonyMessage(fn ($m) => \App\Support\MailSenders::tag($m, 'support'));
                    }
                });
            }
        }), null, false);
    }

    /** يحفظ المرفقات في القرص الخاص @param list<UploadedFile> $files @return list<array{path:string,name:string,size:int}> */
    private function store(Complaint $c, array $files): array
    {
        return array_values(array_map(fn (UploadedFile $f) => ['path' => $f->store('complaints/'.$c->id, 'local'), 'name' => Str::limit($f->getClientOriginalName(), 120, ''), 'size' => $f->getSize()], $files));
    }

    /** ملف من رسالة في الشكوى، أو null */
    public static function file(Complaint $c, int $messageId, int $n, bool $internalAllowed): ?array
    {
        $m = ComplaintMessage::query()->where('complaint_id', $c->id)->find($messageId);
        if (! $m || ($m->internal && ! $internalAllowed)) {
            return null;
        }
        $f = ($m->files ?? [])[$n] ?? null;

        return $f && Storage::disk('local')->exists($f['path']) ? $f : null;
    }

    private static function hash(string $v): string
    {
        return hash_hmac('sha256', $v, (string) config('app.key'));
    }
}
