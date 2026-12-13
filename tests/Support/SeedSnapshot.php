<?php

namespace Tests\Support;

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * لقطة بيانات DatabaseSeeder داخل عملية الاختبارات (تسريع CI): البذر يكلّف نحو ثلث مدة المجموعة على SQLite،
 * و440 ملف اختبار تبدأ به. أول بذر حقيقي تُحفظ بعده كل صفوف القاعدة والملفات التي كتبها في الذاكرة، ثم
 * يُعاد إدراجها في الاختبارات التالية بدل تشغيل البذر، بشروط تجعل النتيجة مطابقة للبذر الحقيقي:
 * SQLite في الذاكرة، والقاعدة قبل البذر مطابقة تمامًا لحالتها عند الالتقاط (عدد صفوف كل جدول وsqlite_sequence)،
 * ولا وقت مثبت (travelTo)، وعمر اللقطة أقل من دقيقة في اليوم نفسه حتى لا تتقادم التواريخ النسبية.
 * أي خطأ في الإعادة يتراجع عنها ويشغّل البذر الحقيقي. ‏SEED_SNAPSHOT=0 يوقفها.
 */
final class SeedSnapshot
{
    private const MAX_AGE = 60;

    private static ?array $snap = null;

    public static function seed(callable $real): void
    {
        if (! self::eligible()) {
            $real();

            return;
        }
        $before = self::fingerprint();
        if (self::replay($before)) {
            return;
        }

        $orig = Storage::disk('local');
        $rec = new class($orig->getDriver(), $orig->getAdapter(), $orig->getConfig()) extends FilesystemAdapter
        {
            public array $puts = [];

            public bool $opaque = false;

            public function put($path, $contents, $options = [])
            {
                is_string($contents) ? $this->puts[$path] = $contents : $this->opaque = true;

                return parent::put($path, $contents, $options);
            }
        };
        Storage::set('local', $rec);
        try {
            $real();
        } finally {
            Storage::set('local', $orig);
        }

        self::$snap = $rec->opaque || Carbon::hasTestNow() ? null : [
            'before' => $before, 'at' => time(), 'date' => self::today(), 'files' => $rec->puts, 'tables' => self::dump(),
        ];
    }

    private static function eligible(): bool
    {
        $c = DB::connection();

        // البذر الكامل (DatabaseSeeder::$full) لا يُلتقط ولا يُستعاد (BUG-3998): كان يُلتقط إن انتهت مدة اللقطة في أثنائه، فتأخذ الاختبارات
        // التالية بياناته (75 فاتورة) بدل المختصرة، ويأخذ هو المختصرة إن لم تنتهِ
        return env('SEED_SNAPSHOT', '1') !== '0' && $c->getDriverName() === 'sqlite' && $c->getConfig('database') === ':memory:'
            && ! Carbon::hasTestNow() && ! CarbonImmutable::hasTestNow() && ! \Database\Seeders\DatabaseSeeder::$full;
    }

    private static function replay(string $before): bool
    {
        $s = self::$snap;
        if (! $s || $s['before'] !== $before || time() - $s['at'] >= self::MAX_AGE || $s['date'] !== self::today()) {
            return false;
        }
        $c = DB::connection();
        $pdo = $c->getPdo();
        try {
            $c->transaction(function () use ($pdo, $s) {
                $pdo->exec('PRAGMA defer_foreign_keys = ON');
                foreach (self::tables($pdo) as $t) {
                    $pdo->exec('DELETE FROM "'.$t.'"');
                }
                foreach ($s['tables'] as $t => [$cols, $rows]) {
                    $per = max(1, intdiv(30000, count($cols)));
                    foreach (array_chunk($rows, $per) as $chunk) {
                        $ph = '('.implode(',', array_fill(0, count($cols), '?')).')';
                        $pdo->prepare('INSERT INTO "'.$t.'" ("'.implode('","', $cols).'") VALUES '.implode(',', array_fill(0, count($chunk), $ph)))
                            ->execute(array_merge(...$chunk));
                    }
                }
            });
        } catch (\Throwable) {
            return false;
        } finally {
            $pdo->exec('PRAGMA defer_foreign_keys = OFF');
        }
        foreach ($s['files'] as $path => $contents) {
            Storage::disk('local')->put($path, $contents);
        }

        return true;
    }

    /** كل الجداول ومعها sqlite_sequence حتى تستمر الأرقام التلقائية كما بعد البذر الحقيقي */
    private static function tables(\PDO $pdo): array
    {
        return $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND (name NOT LIKE 'sqlite_%' OR name = 'sqlite_sequence') ORDER BY name")->fetchAll(\PDO::FETCH_COLUMN);
    }

    private static function dump(): array
    {
        $pdo = DB::connection()->getPdo();
        $out = [];
        foreach (self::tables($pdo) as $t) {
            $rows = $pdo->query('SELECT * FROM "'.$t.'"')->fetchAll(\PDO::FETCH_ASSOC);
            if ($rows) {
                $out[$t] = [array_keys($rows[0]), array_map('array_values', $rows)];
            }
        }

        return $out;
    }

    private static function fingerprint(): string
    {
        $pdo = DB::connection()->getPdo();

        $counts = implode(',', array_map(fn ($t) => '(SELECT count(*) FROM "'.$t.'")', self::tables($pdo)));

        return implode(',', $pdo->query('SELECT '.$counts)->fetch(\PDO::FETCH_NUM)).'|'.json_encode($pdo->query('SELECT name, seq FROM sqlite_sequence ORDER BY name')->fetchAll(\PDO::FETCH_NUM));
    }

    private static function today(): string
    {
        return now(config('app.display_timezone'))->toDateString();
    }
}
