<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * لقطة مخطط SQLite للاختبارات (TAS-3404): الاختبارات تعمل على SQLite في الذاكرة، فيُعيد RefreshDatabase
 * تشغيل كل الترحيلات (أكثر من 300) قبل كل اختبار، وهذا وحده يتجاوز مهلة CI. Laravel يحمّل
 * database/schema/sqlite-schema.sql قبل الترحيلات إن وُجد، ثم يشغّل ما بعده فقط.
 * ملف schema:dump الرسمي يحفظ المخطط وجدول migrations دون البيانات التي تُدخلها الترحيلات (الباقة والأدوار
 * والخدمات)، ويحتاج أداة sqlite3، فهذا الأمر يرحّل قاعدة مؤقتة ويكتب مخططها وكل صفوفها بـ PHP.
 * أعد توليده عندما تكثر الترحيلات الجديدة بعده (الجديدة تعمل فوقه في كل الأحوال).
 */
class DumpTestingSchema extends Command
{
    protected $signature = 'schema:dump-testing';

    protected $description = 'توليد database/schema/sqlite-schema.sql (المخطط والبيانات الأولية) لتسريع الاختبارات';

    public function handle(): int
    {
        $path = tempnam(sys_get_temp_dir(), 'schema').'.sqlite';
        touch($path);
        config([
            'database.connections.schema_dump' => array_merge(config('database.connections.sqlite'), ['database' => $path, 'url' => null]),
            'database.default' => 'schema_dump',
        ]);
        DB::purge('schema_dump');

        try {
            $this->call('migrate', ['--database' => 'schema_dump', '--force' => true]);
            $pdo = DB::connection('schema_dump')->getPdo();
            $out = ['-- مولَّد بـ php artisan schema:dump-testing — لا تعدّله يدويًا'];

            $objects = $pdo->query("SELECT type, name, sql FROM sqlite_master WHERE sql IS NOT NULL AND name NOT LIKE 'sqlite_%' ORDER BY CASE type WHEN 'table' THEN 0 WHEN 'index' THEN 1 WHEN 'view' THEN 2 ELSE 3 END, rowid")->fetchAll(\PDO::FETCH_ASSOC);
            foreach ($objects as $o) {
                $out[] = $o['sql'].';';
            }

            $tables = array_column(array_filter($objects, fn ($o) => $o['type'] === 'table'), 'name');
            if ($pdo->query("SELECT 1 FROM sqlite_master WHERE name = 'sqlite_sequence'")->fetchColumn()) {
                $tables[] = 'sqlite_sequence';
            }
            $rows = 0;
            foreach ($tables as $table) {
                foreach ($pdo->query('SELECT * FROM "'.$table.'"', \PDO::FETCH_ASSOC) as $row) {
                    $values = array_map(fn ($v) => match (true) {
                        $v === null => 'NULL',
                        is_int($v), is_float($v) => (string) $v,
                        default => $pdo->quote((string) $v),
                    }, $row);
                    $out[] = 'INSERT INTO "'.$table.'" ("'.implode('", "', array_keys($row)).'") VALUES ('.implode(', ', $values).');';
                    $rows++;
                }
            }

            @mkdir(database_path('schema'), 0755, true);
            file_put_contents(database_path('schema/sqlite-schema.sql'), implode("\n", $out)."\n");
            $this->info(count($objects).' objects, '.$rows.' rows → database/schema/sqlite-schema.sql');
        } finally {
            DB::purge('schema_dump');
            @unlink($path);
        }

        return self::SUCCESS;
    }
}
