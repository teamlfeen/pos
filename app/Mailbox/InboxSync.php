<?php

namespace App\Mailbox;

use App\Models\MailAccount;
use App\Models\MailMessage;
use App\Models\Party;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * الاستقبال من IMAP: يجلب الجديد بعد آخر UID (وأول مرة: آخر 14 يومًا)، ويربط كل رسالة بالسلسلة التي ترد عليها
 * (In-Reply-To وReferences) أو بالعميل أو المورد صاحب العنوان. بنطاق «related» تُتجاهل الرسائل الأخرى.
 */
class InboxSync
{
    public const FIRST_SYNC_DAYS = 14;

    public const MAX_ATTACHMENT = 10 * 1024 * 1024;

    /** @return int عدد الرسائل المحفوظة */
    public function sync(MailAccount $a, int $limit = 50): int
    {
        $c = MailService::imap($a);
        $saved = 0;
        try {
            $c->connect($a->username, (string) $a->secret);
            $info = $c->selectInbox();
            $fresh = (int) $a->imap_uidvalidity !== (int) $info['uidvalidity'];
            $last = $fresh ? 0 : (int) $a->imap_last_uid;
            $uids = $fresh
                ? $c->search('SINCE '.now()->subDays(self::FIRST_SYNC_DAYS)->format('d-M-Y'))
                : array_values(array_filter($c->search('UID '.($last + 1).':*'), fn ($u) => $u > $last));
            foreach (array_slice($uids, 0, $limit) as $uid) {
                $raw = $c->fetch($uid);
                if ($raw !== null && $this->store($a, $raw)) {
                    $saved++;
                }
                $last = max($last, $uid);
            }
            $a->forceFill(['imap_uidvalidity' => $info['uidvalidity'], 'imap_last_uid' => $last, 'synced_at' => now()])->save();
        } finally {
            rescue(fn () => $c->logout(), null, false);
        }

        return $saved;
    }

    public function store(MailAccount $a, string $raw): ?MailMessage
    {
        $mime = MimeMessage::parse($raw);
        $from = $mime->addresses('from')[0] ?? null;
        $mid = $mime->messageId();
        if (! $from || $from['address'] === mb_strtolower($a->from_address)
            || ($mid && MailMessage::where('establishment_id', $a->establishment_id)->where('message_id', $mid)->exists())) {
            return null;
        }
        $refs = array_values(array_unique(array_filter([$mime->inReplyTo(), ...array_reverse($mime->references())])));
        $parent = $refs ? MailMessage::where('establishment_id', $a->establishment_id)->whereIn('message_id', $refs)->latest('id')->first() : null;
        $party = $parent?->party_id
            ? Party::find($parent->party_id)
            : Party::where('establishment_id', $a->establishment_id)->whereRaw('LOWER(email) = ?', [$from['address']])->orderBy('id')->first();
        if (($a->imap_scope !== 'all' && ! $parent && ! $party) || ($mime->isAutomatic() && ! $parent)) {
            return null;
        }

        $m = MailMessage::create([
            'establishment_id' => $a->establishment_id,
            'mail_account_id' => $a->id,
            'direction' => 'in',
            'status' => 'received',
            'kind' => $parent ? 'reply' : 'other',
            'party_id' => $party?->id,
            'document_type' => $parent?->document_type,
            'document_id' => $parent?->document_id,
            'thread_id' => $parent?->thread_id,
            'from_address' => $from['address'],
            'from_name' => $from['name'] ?: null,
            'recipients' => array_column($mime->addresses('to'), 'address'),
            'cc' => array_column($mime->addresses('cc'), 'address') ?: null,
            'subject' => $mime->subject(),
            'body' => mb_substr($mime->text, 0, 200_000),
            'message_id' => $mid ? mb_substr($mid, 0, 255) : null,
            'in_reply_to' => $mime->inReplyTo() ? mb_substr($mime->inReplyTo(), 0, 255) : null,
            'reference_ids' => $mime->references() ? implode(' ', array_map(fn ($r) => "<{$r}>", $mime->references())) : null,
            'automatic' => $mime->isAutomatic(),
            'sent_at' => $mime->date() ?? now(),
        ]);
        $files = [];
        foreach (array_slice($mime->attachments, 0, 10) as $n => $att) {
            if (strlen($att['content']) > self::MAX_ATTACHMENT) {
                continue;
            }
            $path = "mail/{$a->establishment_id}/{$m->public_id}/".($n + 1).'-'.preg_replace('/[^\p{L}\p{N}._-]+/u', '_', $att['name']);
            if (rescue(fn () => Storage::disk('local')->put($path, $att['content']), false, false)) {
                $files[] = ['name' => $att['name'], 'size' => strlen($att['content']), 'type' => $att['type'], 'path' => $path];
            }
        }
        $m->forceFill(['thread_id' => $m->thread_id ?? $m->id, 'attachments' => $files ?: null])->save();

        return $m;
    }

    /** المزامنة الدورية لكل حساب مفعّل الاستقبال؛ الخطأ يُحفظ على الحساب ولا يوقف البقية */
    public function syncAll(): array
    {
        $done = [];
        foreach (MailAccount::active()->where('imap_enabled', true)->get() as $a) {
            try {
                $done[$a->id] = $this->sync($a);
                if ($a->status === 'error' && str_starts_with((string) $a->last_error, __('الاستقبال:'))) {
                    $a->forceFill(['status' => 'ok', 'last_error' => null])->save();
                }
            } catch (Throwable $e) {
                $a->forceFill(['status' => 'error', 'last_error' => __('الاستقبال:').' '.MailService::explain($e)])->save();
                $done[$a->id] = null;
            }
        }

        return $done;
    }
}
