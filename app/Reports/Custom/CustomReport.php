<?php

namespace App\Reports\Custom;

use App\Models\ReportDefinition;
use App\Reports\Report;
use App\Reports\ReportContext;
use Illuminate\Support\Collection;

/**
 * تقرير مخصص (TAS-3128) يُبنى من ReportDefinition. الأعمدة رموز من قائمة المصدر:
 * «d.<بُعد>» أو «m.<مقياس>.<sum|avg|min|max>» أو «m.<مقياس عدّ>». مع التجميع تُجمَّع الصفوف على الأبعاد المختارة،
 * وبدونه تُعرض الأسطر نفسها (حتى 5000 سطر).
 */
class CustomReport extends Report
{
    public const MAX_ROWS = 5000;

    public function __construct(public readonly ReportDefinition $definition) {}

    public static function key(): string { return 'custom'; }

    public static function title(): string { return __('تقرير مخصص'); }

    public static function group(): string { return 'custom'; }

    public function name(): string { return $this->definition->name; }

    public function about(): string { return (string) $this->definition->description; }

    public function groupLabel(): string { return __('تقاريري'); }

    public function exportUrl(string $format, array $query = []): string
    {
        return route('reports.custom.export', [$this->definition, $format] + $query);
    }

    public function filters(): array
    {
        return ($this->source()['range'] ?? true) ? ['range', 'branch'] : ['branch'];
    }

    public function source(): array
    {
        return Sources::get($this->definition->source) ?? abort(404);
    }

    /** @return list<array{token:string,label:string,type:string,sql:string,dim:bool,agg:?string,labels:?array}> */
    public function fields(): array
    {
        $src = $this->source();
        $out = [];
        foreach ((array) ($this->definition->config['columns'] ?? []) as $token) {
            if ($f = self::parse($src, (string) $token)) {
                $out[] = $f;
            }
        }

        return $out;
    }

    /** رمز عمود ← تعريفه، أو null إن لم يكن من قائمة المصدر */
    public static function parse(array $src, string $token): ?array
    {
        $p = explode('.', $token);
        if ($p[0] === 'd' && count($p) === 2 && isset($src['dims'][$p[1]])) {
            $d = $src['dims'][$p[1]];

            return ['token' => $token, 'label' => Sources::label($d[0]), 'type' => $d[2], 'sql' => $d[1], 'dim' => true, 'agg' => null, 'labels' => $d[3] ?? null];
        }
        if ($p[0] === 'm' && isset($src['measures'][$p[1] ?? ''])) {
            $m = $src['measures'][$p[1]];
            $count = (bool) ($m[3] ?? false);
            $agg = $count ? null : ($p[2] ?? '');
            if ((! $count && ! isset(Sources::AGGS[$agg])) || ($count && count($p) !== 2) || (! $count && count($p) !== 3)) {
                return null;
            }
            $label = __($m[0]).($agg && $agg !== 'sum' ? ' ('.__(Sources::AGGS[$agg]).')' : '');

            return ['token' => $token, 'label' => $label, 'type' => $m[2], 'sql' => $m[1], 'dim' => false, 'agg' => $count ? 'count' : $agg, 'labels' => null];
        }

        return null;
    }

    public function grouped(): bool
    {
        return (bool) ($this->definition->config['grouped'] ?? true);
    }

    public function columns(ReportContext $ctx): array
    {
        return collect($this->fields())->mapWithKeys(fn ($f, $i) => ["c$i" => [$f['label'], $f['type']]])->all();
    }

    public function rows(ReportContext $ctx): Collection
    {
        $fields = $this->fields();
        if (! $fields) {
            return collect();
        }
        $cfg = $this->definition->config;
        $q = Sources::query($this->definition->source, $ctx, (array) ($cfg['filters'] ?? []));
        $grouped = $this->grouped();
        $select = [];
        foreach ($fields as $i => $f) {
            $select[] = match (true) {
                $f['dim'] => $f['sql'],
                $f['agg'] === 'count' => $grouped ? $f['sql'] : '1',
                $grouped => strtoupper($f['agg']).'('.$f['sql'].')',
                default => $f['sql'],
            }." AS c$i";
        }
        $q->selectRaw(implode(', ', $select));
        if ($grouped) {
            foreach ($fields as $f) {
                if ($f['dim']) {
                    $q->groupByRaw($f['sql']);
                }
            }
        }
        $sort = $cfg['sort'] ?? null;
        $idx = is_array($sort) ? array_search($sort['column'] ?? '', array_column($fields, 'token'), true) : false;
        if ($idx !== false) {
            $q->orderBy("c$idx", ($sort['dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc');
        } elseif ($fields[0]['dim']) {
            $q->orderBy('c0');
        }
        $q->limit(min(self::MAX_ROWS, max(1, (int) ($cfg['limit'] ?? 0) ?: self::MAX_ROWS)));

        return $q->get()->map(function ($r) use ($fields) {
            $row = [];
            foreach ($fields as $i => $f) {
                $v = $r->{"c$i"};
                $row["c$i"] = match (true) {
                    $f['labels'] !== null => $v === null ? null : __($f['labels'][$v] ?? $v),
                    $f['dim'] => $v ?? __('غير محدد'),
                    default => $v === null ? null : round((float) $v, 4),
                };
            }

            return $row;
        });
    }

    /** الإجمالي للمجاميع والأعداد فقط (لا معنى لجمع المتوسطات والقيم الدنيا والعليا) */
    public function totals(ReportContext $ctx, Collection $rows): ?array
    {
        $sum = collect($this->fields())->filter(fn ($f) => in_array($f['agg'], ['sum', 'count'], true) && ($this->grouped() || $f['agg'] === 'sum'))->keys();
        if ($sum->isEmpty() || $rows->isEmpty()) {
            return null;
        }

        return $sum->mapWithKeys(fn ($i) => ["c$i" => $rows->sum("c$i")])->all();
    }

    /** بيانات الرسم: أول بُعد تسميةً، ومقياس الترتيب (أو أول مقياس) قيمةً، لأعلى 12 صفًا */
    public function chart(Collection $rows): ?array
    {
        $type = $this->definition->config['chart'] ?? null;
        $fields = $this->fields();
        $label = collect($fields)->search(fn ($f) => $f['dim']);
        $sorted = collect($fields)->search(fn ($f) => ! $f['dim'] && $f['token'] === ($this->definition->config['sort']['column'] ?? null));
        $value = $sorted !== false ? $sorted : collect($fields)->search(fn ($f) => ! $f['dim']);
        if (! $type || $label === false || $value === false || $rows->isEmpty()) {
            return null;
        }
        $data = $rows->take(12)->map(fn ($r) => [(string) ($r["c$label"] ?? '—'), (float) ($r["c$value"] ?? 0)])->values();

        return ['type' => $type, 'title' => $fields[$value]['label'], 'money' => $fields[$value]['type'] === 'money', 'data' => $data->all()];
    }
}
