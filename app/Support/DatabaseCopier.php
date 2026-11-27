<?php

namespace App\Support;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * نقل كل البيانات من قاعدة إلى أخرى بالمخطط نفسه (مثل SQLite إلى MySQL).
 * الجداول تُنقل بترتيب المفاتيح الأجنبية (الأب قبل الابن)، والأعمدة المشتركة فقط، ثم يُقارن عدد الصفوف.
 */
class DatabaseCopier
{
    private const SKIP = ['migrations', 'cache', 'cache_locks', 'sessions', 'jobs', 'job_batches', 'failed_jobs'];

    public function __construct(private readonly Connection $from, private readonly Connection $to) {}

    /** الترحيلات غير المتطابقة بين القاعدتين ([الناقصة في الهدف، الناقصة في المصدر]) */
    public function migrationGap(): array
    {
        $src = $this->from->table('migrations')->pluck('migration')->all();
        $dst = $this->to->table('migrations')->pluck('migration')->all();

        return [array_values(array_diff($src, $dst)), array_values(array_diff($dst, $src))];
    }

    /** @return list<string> الجداول بترتيب الإدخال */
    public function tables(): array
    {
        $schema = $this->from->getSchemaBuilder();
        $tables = array_values(array_diff(array_column($schema->getTables(), 'name'), self::SKIP));
        $deps = [];
        foreach ($tables as $t) {
            $deps[$t] = array_values(array_intersect(array_diff(array_column($schema->getForeignKeys($t), 'foreign_table'), [$t]), $tables));
        }

        $ordered = [];
        $visit = function (string $t, array $path) use (&$visit, &$ordered, $deps) {
            if (isset($ordered[$t]) || isset($path[$t])) {
                return; // دورة: يكفي تعطيل فحص المفاتيح أثناء الإدخال
            }
            foreach ($deps[$t] as $d) {
                $visit($d, $path + [$t => true]);
            }
            $ordered[$t] = true;
        };
        sort($tables);
        foreach ($tables as $t) {
            $visit($t, []);
        }

        return array_keys($ordered);
    }

    /**
     * يمسح جداول الهدف ثم ينقل الصفوف. يرجّع [الجدول => [المصدر، الهدف]].
     *
     * @param  callable(string, int): void|null  $progress
     */
    public function copy(int $chunk = 500, ?callable $progress = null): array
    {
        [$missing] = $this->migrationGap();
        if ($missing) {
            throw new RuntimeException('ترحيلات المصدر غير موجودة في الهدف: '.implode('، ', array_slice($missing, 0, 5)));
        }
        $tables = $this->tables();
        $targetSchema = $this->to->getSchemaBuilder();

        $targetSchema->disableForeignKeyConstraints();
        try {
            foreach (array_reverse($tables) as $t) {
                if ($targetSchema->hasTable($t)) {
                    $this->to->table($t)->delete();
                }
            }
            $counts = [];
            foreach ($tables as $t) {
                if (! $targetSchema->hasTable($t)) {
                    throw new RuntimeException("الجدول {$t} غير موجود في الهدف.");
                }
                $columns = array_values(array_intersect($this->from->getSchemaBuilder()->getColumnListing($t), $targetSchema->getColumnListing($t)));
                $order = in_array('id', $columns, true) ? 'id' : $columns[0];
                $this->from->table($t)->select($columns)->orderBy($order)->chunk($chunk, function ($rows) use ($t) {
                    $this->to->table($t)->insert($rows->map(fn ($r) => (array) $r)->all());
                });
                $counts[$t] = [$this->from->table($t)->count(), $this->to->table($t)->count()];
                $progress && $progress($t, $counts[$t][1]);
            }
        } finally {
            $targetSchema->enableForeignKeyConstraints();
        }

        return $counts;
    }

    public static function sqlite(string $path): Connection
    {
        if (! is_file($path)) {
            throw new RuntimeException("الملف غير موجود: {$path}");
        }
        config(['database.connections.copy_source' => ['driver' => 'sqlite', 'database' => $path, 'prefix' => '', 'foreign_key_constraints' => false]]);
        DB::purge('copy_source');

        return DB::connection('copy_source');
    }
}
