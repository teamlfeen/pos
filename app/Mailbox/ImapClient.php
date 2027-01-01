<?php

namespace App\Mailbox;

use RuntimeException;

/**
 * عميل IMAP صغير (RFC 3501) فوق stream_socket_client، يكفي للاستقبال: الدخول، واختيار صندوق الوارد،
 * والبحث بالـ UID، وجلب الرسالة كاملة. لا يحتاج امتداد imap (أُزيل من PHP 8.4).
 */
class ImapClient implements ImapConnection
{
    /** @var resource|null */
    private $stream = null;

    private int $tag = 0;

    public function __construct(private readonly string $host, private readonly int $port, private readonly string $encryption = 'ssl', private readonly int $timeout = 20) {}

    public function connect(string $username, string $password): void
    {
        $scheme = $this->encryption === 'ssl' ? 'ssl' : 'tcp';
        $context = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true, 'peer_name' => $this->host]]);
        $stream = @stream_socket_client("{$scheme}://{$this->host}:{$this->port}", $errno, $error, $this->timeout, STREAM_CLIENT_CONNECT, $context);
        if (! $stream) {
            throw new RuntimeException(__('تعذّر الاتصال بخادم IMAP :host:port (:error).', ['host' => $this->host, 'port' => $this->port, 'error' => $error ?: $errno]));
        }
        stream_set_timeout($stream, $this->timeout);
        $this->stream = $stream;
        $greeting = $this->line();
        if (! str_starts_with($greeting, '* OK') && ! str_starts_with($greeting, '* PREAUTH')) {
            throw new RuntimeException(__('رد غير متوقع من خادم IMAP.'));
        }
        if ($this->encryption === 'tls') {
            $this->command('STARTTLS');
            if (! @stream_socket_enable_crypto($this->stream, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                throw new RuntimeException(__('تعذّر تفعيل التشفير STARTTLS مع خادم IMAP.'));
            }
        }
        try {
            $this->command('LOGIN '.self::quote($username).' '.self::quote($password));
        } catch (RuntimeException) {
            throw new RuntimeException(__('رفض خادم IMAP اسم المستخدم أو كلمة المرور.'));
        }
    }

    /** @return array{uidvalidity: int, exists: int} */
    public function selectInbox(): array
    {
        [$lines] = $this->command('SELECT INBOX');
        $info = ['uidvalidity' => 0, 'exists' => 0];
        foreach ($lines as $l) {
            if (preg_match('/\[UIDVALIDITY (\d+)\]/i', $l, $m)) {
                $info['uidvalidity'] = (int) $m[1];
            }
            if (preg_match('/^\* (\d+) EXISTS/i', $l, $m)) {
                $info['exists'] = (int) $m[1];
            }
        }

        return $info;
    }

    /** @return list<int> */
    public function search(string $criteria): array
    {
        [$lines] = $this->command('UID SEARCH '.$criteria);
        $uids = [];
        foreach ($lines as $l) {
            if (preg_match('/^\* SEARCH(.*)$/i', $l, $m)) {
                array_push($uids, ...array_map('intval', preg_split('/\s+/', trim($m[1]), -1, PREG_SPLIT_NO_EMPTY)));
            }
        }
        sort($uids);

        return $uids;
    }

    /** الرسالة كاملة (حتى $max بايت) دون تعليمها مقروءة */
    public function fetch(int $uid, int $max = 15_000_000): ?string
    {
        [, $literals] = $this->command("UID FETCH {$uid} (BODY.PEEK[]<0.{$max}>)");

        return $literals[0] ?? null;
    }

    public function logout(): void
    {
        if ($this->stream) {
            rescue(fn () => $this->command('LOGOUT'), null, false);
            fclose($this->stream);
            $this->stream = null;
        }
    }

    /** @return array{0: list<string>, 1: list<string>} أسطر الرد والكتل الحرفية ({n}) بترتيبها */
    private function command(string $command): array
    {
        $tag = 'A'.str_pad((string) ++$this->tag, 4, '0', STR_PAD_LEFT);
        $this->write("{$tag} {$command}\r\n");
        $lines = [];
        $literals = [];
        while (true) {
            $line = $this->line();
            while (preg_match('/\{(\d+)\}$/', $line, $m)) {
                $literals[] = $this->read((int) $m[1]);
                $line = substr($line, 0, -strlen($m[0])).'{'.(count($literals) - 1).'}'.$this->line();
            }
            if (str_starts_with($line, $tag.' ')) {
                if (! preg_match('/^'.$tag.' OK/i', $line)) {
                    throw new RuntimeException(trim(substr($line, strlen($tag) + 1)));
                }

                return [$lines, $literals];
            }
            $lines[] = $line;
        }
    }

    private function write(string $data): void
    {
        if (! $this->stream || fwrite($this->stream, $data) === false) {
            throw new RuntimeException(__('انقطع الاتصال بخادم IMAP.'));
        }
    }

    private function line(): string
    {
        $line = $this->stream ? fgets($this->stream) : false;
        if ($line === false) {
            throw new RuntimeException(__('انقطع الاتصال بخادم IMAP أو انتهت المهلة.'));
        }

        return rtrim($line, "\r\n");
    }

    private function read(int $bytes): string
    {
        $data = '';
        while (strlen($data) < $bytes) {
            $chunk = fread($this->stream, min(65536, $bytes - strlen($data)));
            if ($chunk === false || ($chunk === '' && feof($this->stream))) {
                throw new RuntimeException(__('انقطع الاتصال بخادم IMAP أثناء جلب الرسالة.'));
            }
            $data .= $chunk;
        }

        return $data;
    }

    private static function quote(string $value): string
    {
        return '"'.addcslashes($value, '"\\').'"';
    }
}
