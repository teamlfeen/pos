<?php

namespace App\Mailbox;

use Illuminate\Support\Carbon;

/**
 * تحليل رسالة واردة خام (RFC 5322 / MIME): الترويسات المفكوكة، والنص (أو HTML محوّلًا إلى نص)،
 * والمرفقات. لا يُعرض HTML الوارد كما هو أبدًا (أمان)، فالمحفوظ نص فقط.
 */
class MimeMessage
{
    /** @var array<string, string> */
    public array $headers = [];

    public string $text = '';

    public string $html = '';

    /** @var list<array{name: string, type: string, content: string}> */
    public array $attachments = [];

    public static function parse(string $raw): self
    {
        $m = new self;
        [$headers, $body] = self::split($raw);
        $m->headers = $headers;
        $m->walk($headers, $body);
        if ($m->text === '' && $m->html !== '') {
            $m->text = self::htmlToText($m->html);
        }
        $m->text = trim(preg_replace("/\n{3,}/", "\n\n", str_replace("\r\n", "\n", $m->text)));

        return $m;
    }

    public function header(string $name): ?string
    {
        $v = $this->headers[strtolower($name)] ?? null;

        return $v === null ? null : self::decodeHeader($v);
    }

    public function subject(): string
    {
        return mb_substr(trim((string) $this->header('subject')) ?: '(بلا عنوان)', 0, 255);
    }

    /** @return list<array{address: string, name: string}> */
    public function addresses(string $header): array
    {
        $raw = $this->header($header);
        if (! $raw) {
            return [];
        }
        $out = [];
        // فصل بالفواصل خارج علامات الاقتباس والأقواس
        foreach (preg_split('/,(?=(?:[^"]*"[^"]*")*[^"]*$)(?![^<]*>)/', $raw) as $part) {
            $part = trim($part);
            if (preg_match('/^(.*)<([^>]+)>$/s', $part, $mm)) {
                $address = trim($mm[2]);
                $name = trim(trim($mm[1]), '" ');
            } else {
                $address = trim($part, '<> ');
                $name = '';
            }
            if (filter_var($address, FILTER_VALIDATE_EMAIL)) {
                $out[] = ['address' => mb_strtolower($address), 'name' => mb_substr($name, 0, 190)];
            }
        }

        return $out;
    }

    public function messageId(): ?string
    {
        return self::firstId($this->headers['message-id'] ?? null);
    }

    public function inReplyTo(): ?string
    {
        return self::firstId($this->headers['in-reply-to'] ?? null);
    }

    /** @return list<string> */
    public function references(): array
    {
        preg_match_all('/<([^>]+)>/', (string) ($this->headers['references'] ?? ''), $m);

        return $m[1];
    }

    public function date(): ?Carbon
    {
        return rescue(fn () => isset($this->headers['date']) ? Carbon::parse(preg_replace('/\s*\(.*\)$/', '', $this->headers['date'])) : null, null, false);
    }

    /** رسالة آلية (رد غياب، إشعار تسليم…) لا تُعد ردًا من العميل */
    public function isAutomatic(): bool
    {
        $auto = strtolower((string) ($this->headers['auto-submitted'] ?? 'no'));

        return $auto !== 'no' || isset($this->headers['x-autoreply']) || str_contains(strtolower((string) ($this->headers['content-type'] ?? '')), 'report-type=delivery-status');
    }

    private function walk(array $headers, string $body): void
    {
        [$type, $params] = self::contentType($headers['content-type'] ?? 'text/plain');
        $disposition = strtolower((string) ($headers['content-disposition'] ?? ''));
        $filename = self::param($headers['content-disposition'] ?? '', 'filename') ?? ($params['name'] ?? null);

        if (str_starts_with($type, 'multipart/') && isset($params['boundary'])) {
            foreach (self::parts($body, $params['boundary']) as $part) {
                [$h, $b] = self::split($part);
                $this->walk($h, $b);
            }

            return;
        }
        if ($type === 'message/rfc822' && ! str_starts_with($disposition, 'attachment')) {
            [$h, $b] = self::split($body);
            $this->walk($h, $b);

            return;
        }

        $content = self::decodeBody($body, strtolower(trim((string) ($headers['content-transfer-encoding'] ?? ''))));
        if ($filename || str_starts_with($disposition, 'attachment') || ! str_starts_with($type, 'text/')) {
            if ($content !== '' && ! str_starts_with($type, 'multipart/')) {
                $name = self::decodeHeader((string) ($filename ?: 'attachment'));
                $this->attachments[] = ['name' => mb_substr(basename(str_replace('\\', '/', $name)), 0, 150) ?: 'attachment', 'type' => $type, 'content' => $content];
            }

            return;
        }
        $content = self::toUtf8($content, $params['charset'] ?? 'utf-8');
        if ($type === 'text/html') {
            $this->html = $this->html === '' ? $content : $this->html;
        } elseif ($this->text === '') {
            $this->text = $content;
        }
    }

    /** @return array{0: array<string, string>, 1: string} */
    private static function split(string $raw): array
    {
        $raw = str_replace("\r\n", "\n", $raw);
        $pos = strpos($raw, "\n\n");
        $head = $pos === false ? $raw : substr($raw, 0, $pos);
        $body = $pos === false ? '' : substr($raw, $pos + 2);
        $headers = [];
        $last = null;
        foreach (explode("\n", $head) as $line) {
            if ($line !== '' && ($line[0] === ' ' || $line[0] === "\t") && $last) {
                $headers[$last] .= ' '.trim($line);
            } elseif (str_contains($line, ':')) {
                [$k, $v] = explode(':', $line, 2);
                $last = strtolower(trim($k));
                $headers[$last] = isset($headers[$last]) && $last !== 'received' ? $headers[$last] : trim($v);
            }
        }

        return [$headers, $body];
    }

    /** @return list<string> */
    private static function parts(string $body, string $boundary): array
    {
        $body = str_replace("\r\n", "\n", $body);
        $chunks = preg_split('/^--'.preg_quote($boundary, '/').'(--)?[ \t]*$/m', $body);
        array_shift($chunks); // ما قبل الحد الأول
        $parts = [];
        foreach ($chunks as $c) {
            $c = preg_replace('/^\n/', '', $c);
            if (trim($c) !== '') {
                $parts[] = $c;
            }
        }

        return $parts;
    }

    /** @return array{0: string, 1: array<string, string>} */
    private static function contentType(string $value): array
    {
        $type = strtolower(trim(strtok($value, ';') ?: 'text/plain'));
        $params = [];
        foreach (['charset', 'boundary', 'name'] as $p) {
            if (($v = self::param($value, $p)) !== null) {
                $params[$p] = $v;
            }
        }

        return [$type, $params];
    }

    private static function param(string $value, string $name): ?string
    {
        // name*=utf-8''%D9%81… (RFC 2231)
        if (preg_match('/'.$name.'\*=([^\';]*)\'[^\']*\'([^;]+)/i', $value, $m)) {
            return self::toUtf8(rawurldecode(trim($m[2], '" ')), $m[1] ?: 'utf-8');
        }
        if (preg_match('/'.$name.'="([^"]*)"/i', $value, $m) || preg_match('/'.$name.'=([^;\s]+)/i', $value, $m)) {
            return $m[1];
        }

        return null;
    }

    private static function decodeBody(string $body, string $encoding): string
    {
        return match ($encoding) {
            'base64' => (string) base64_decode(preg_replace('/\s+/', '', $body)),
            'quoted-printable' => quoted_printable_decode($body),
            default => $body,
        };
    }

    public static function decodeHeader(string $value): string
    {
        if (! str_contains($value, '=?')) {
            return self::toUtf8($value, 'utf-8');
        }
        $decoded = @iconv_mime_decode($value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');

        return $decoded !== false ? $decoded : mb_decode_mimeheader($value);
    }

    private static function toUtf8(string $s, string $charset): string
    {
        $charset = strtolower(trim($charset, '" '));
        if (in_array($charset, ['utf-8', 'utf8', 'us-ascii', ''], true)) {
            return mb_check_encoding($s, 'UTF-8') ? $s : mb_convert_encoding($s, 'UTF-8', 'Windows-1252');
        }
        $out = @iconv($charset, 'UTF-8//IGNORE', $s);

        return $out !== false ? $out : mb_convert_encoding($s, 'UTF-8', 'Windows-1252');
    }

    private static function htmlToText(string $html): string
    {
        $html = preg_replace('#<(script|style|head)[^>]*>.*?</\1>#is', '', $html);
        $html = preg_replace('#<br\s*/?>|</(p|div|tr|li|h[1-6])>#i', "\n", $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return preg_replace("/[ \t]*\n[ \t\n]*/", "\n", $text); // لا أسطر فارغة من تداخل الوسوم
    }

    private static function firstId(?string $value): ?string
    {
        if (! $value) {
            return null;
        }

        return preg_match('/<([^>]+)>/', $value, $m) ? $m[1] : (trim($value) ?: null);
    }
}
