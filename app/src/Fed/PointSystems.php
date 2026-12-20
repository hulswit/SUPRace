<?php
declare(strict_types=1);

namespace Sup\Fed;

use Sup\Api\ApiError;
use Sup\Core\Db;
use Sup\Core\Ulid;
use Sup\Domain\Clubs;

/**
 * Bodovací systémy seriálů a rankingu (převzato z 0.21.x beze změny pravidel). Typy:
 *  - table: řádek bodů pro každou hodnotu závodu (body vítěze); jiná hodnota = poměr z referenčního řádku (vestavěná tabulka ČFSAS, zamčená);
 *  - ratio: poměrná řada – body = round(řada[místo] / řada[1] × body vítěze). Řada v bodech (1000, 860, …) i v procentech (100, 86, …).
 * Za koncem řady: tail = zero (0 bodů) nebo last (body posledního místa). Seriál má systém napevno (series.point_system_id), ranking bere systém
 * seriálu, ze kterého se bere hodnota závodu; závod bez seriálu výchozí systém.
 */
final class PointSystems
{
    public const MAX_PLACES = 500;
    /** Bodová tabulka ČFSAS (ranking 2026+): body vítěze => body za 1., 2., 3. … místo. */
    public const TABLE = [
        100 => '100,86,75,67,60,54,48,43,38,34,30,26,23,20,18,16,14,12,11,10,9,9,9,9,9,9,9,9,9,9,8,8,8,8,8,8,8,8,8,8,7,7,7,7,7,7,7,7,7,7,6,6,6,6,6,6,6,6,6,6,5,5,5,5,5,5,5,5,5,5,4,4,4,4,4,4,4,4,4,4,3,3,3,3,3,3,3,3,3,3,2,2,2,2,2,2,2,2,2,2,1,1,1,1,1,1,1,1,1,1',
        200 => '200,172,150,134,120,108,96,86,76,68,60,52,46,40,36,32,28,24,22,20,19,19,19,19,19,18,18,18,18,18,17,17,17,17,17,16,16,16,16,16,15,15,15,15,15,14,14,14,14,14,13,13,13,13,13,12,12,12,12,12,11,11,11,11,11,10,10,10,10,10,9,9,9,9,9,8,8,8,8,8,7,7,7,7,7,6,6,6,6,6,5,5,5,5,5,4,4,4,4,4,3,3,3,3,3,2,2,2,2,2,1,1,1,1,1',
        250 => '250,215,187,167,150,135,120,107,95,85,75,65,57,50,45,40,35,30,27,25,24,24,24,24,23,23,23,23,22,22,22,22,21,21,21,21,20,20,20,20,19,19,19,19,18,18,18,18,17,17,17,17,16,16,16,16,15,15,15,15,14,14,14,14,13,13,13,13,12,12,12,12,11,11,11,11,10,10,10,10,9,9,9,9,8,8,8,8,7,7,7,7,6,6,6,6,5,5,5,5,4,4,4,4,3,3,3,3,2,2,2,2,1,1,1,1',
        400 => '400,344,300,268,240,216,192,172,152,136,120,104,92,80,72,64,56,48,44,40,39,39,38,38,38,37,37,36,36,36,35,35,34,34,34,33,33,32,32,32,31,31,30,30,30,29,29,28,28,28,27,27,26,26,26,25,25,24,24,24,23,23,22,22,22,21,21,20,20,20,19,19,18,18,18,17,17,16,16,16,15,15,14,14,14,13,13,12,12,12,11,11,10,10,10,9,9,8,8,8,7,7,6,6,6,5,5,4,4,4,3,3,2,2,2,1,1',
        500 => '500,430,375,335,300,270,240,215,190,170,150,130,115,100,90,80,70,60,55,50,49,49,48,48,47,47,46,46,45,45,44,44,43,43,42,42,41,41,40,40,39,39,38,38,37,37,36,36,35,35,34,34,33,33,32,32,31,31,30,30,29,29,28,28,27,27,26,26,25,25,24,24,23,23,22,22,21,21,20,20,19,19,18,18,17,17,16,16,15,15,14,14,13,13,12,12,11,11,10,10,9,9,8,8,7,7,6,6,5,5,4,4,3,3,2,2,1,1',
        1000 => '1000,860,750,670,600,540,480,430,380,340,300,260,230,200,180,160,140,120,110,100,99,98,97,96,95,94,93,92,91,90,89,88,87,86,85,84,83,82,81,80,79,78,77,76,75,74,73,72,71,70,69,68,67,66,65,64,63,62,61,60,59,58,57,56,55,54,53,52,51,50,49,48,47,46,45,44,43,42,41,40,39,38,37,36,35,34,33,32,31,30,29,28,27,26,25,24,23,22,21,20,19,18,17,16,15,14,13,12,11,10,9,8,7,6,5,4,3,2,1',
        2000 => '2000,1720,1500,1340,1200,1080,960,860,760,680,600,520,460,400,360,320,280,240,220,200,198,196,194,192,190,188,186,184,182,180,178,176,174,172,170,168,166,164,162,160,158,156,154,152,150,148,146,144,142,140,138,136,134,132,130,128,126,124,122,120,118,116,114,112,110,108,106,104,102,100,98,96,94,92,90,88,86,84,82,80,78,76,74,72,70,68,66,64,62,60,58,56,54,52,50,48,46,44,42,40,38,36,34,32,30,28,26,24,22,20,18,16,14,12,10,8,6,4,2',
        3000 => '3000,2580,2250,2010,1800,1620,1440,1290,1140,1020,900,780,690,600,540,480,420,360,330,300,297,294,291,288,285,282,279,276,273,270,267,264,261,258,255,252,249,246,243,240,237,234,231,228,225,222,219,216,213,210,207,204,201,198,195,192,189,186,183,180,177,174,171,168,165,162,159,156,153,150,147,144,141,138,135,132,129,126,123,120,117,114,111,108,105,102,99,96,93,90,87,84,81,78,75,72,69,66,63,60,57,54,51,48,45,42,39,36,33,30,27,24,21,18,15,12,9,6,3,1',
        4000 => '4000,3440,3000,2680,2400,2160,1920,1720,1520,1360,1200,1040,920,800,720,640,560,480,440,400,396,392,388,384,380,376,372,368,364,360,356,352,348,344,340,336,332,328,324,320,316,312,308,304,300,296,292,288,284,280,276,272,268,264,260,256,252,248,244,240,236,232,228,224,220,216,212,208,204,200,196,192,188,184,180,176,172,168,164,160,156,152,148,144,140,136,132,128,124,120,116,112,108,104,100,96,92,88,84,80,76,72,68,64,60,56,52,48,44,40,36,32,28,24,20,16,12,8,4,1,1',
        5000 => '5000,4300,3750,3350,3000,2700,2400,2150,1900,1700,1500,1300,1150,1000,900,800,700,600,550,500,495,490,485,480,475,470,465,460,455,450,445,440,435,430,425,420,415,410,405,400,395,390,385,380,375,370,365,360,355,350,345,340,335,330,325,320,315,310,305,300,295,290,285,280,275,270,265,260,255,250,245,240,235,230,225,220,215,210,205,200,195,190,185,180,175,170,165,160,155,150,145,140,135,130,125,120,115,110,105,100,95,90,85,80,75,70,65,60,55,50,45,40,35,30,25,20,15,10,5,2,1,1',
        6000 => '6000,5160,4500,4020,3600,3240,2880,2580,2280,2040,1800,1560,1380,1200,1080,960,840,720,660,600,594,588,582,576,570,564,558,552,546,540,534,528,522,516,510,504,498,492,486,480,474,468,462,456,450,444,438,432,426,420,414,408,402,396,390,384,378,372,366,360,354,348,342,336,330,324,318,312,306,300,294,288,282,276,270,264,258,252,246,240,234,228,222,216,210,204,198,192,186,180,174,168,162,156,150,144,138,132,126,120,114,108,102,96,90,84,78,72,66,60,54,48,42,36,30,24,18,12,6,2,1,1,1',
        8000 => '8000,6880,6000,5360,4800,4320,3840,3440,3040,2720,2400,2080,1840,1600,1440,1280,1120,960,880,800,792,784,776,768,760,752,744,736,728,720,712,704,696,688,680,672,664,656,648,640,632,624,616,608,600,592,584,576,568,560,552,544,536,528,520,512,504,496,488,480,472,464,456,448,440,432,424,416,408,400,392,384,376,368,360,352,344,336,328,320,312,304,296,288,280,272,264,256,248,240,232,224,216,208,200,192,184,176,168,160,152,144,136,128,120,112,104,96,88,80,72,64,56,48,40,32,24,16,8,3,2,1,1,1',
        10000 => '10000,8600,7500,6700,6000,5400,4800,4300,3800,3400,3000,2600,2300,2000,1800,1600,1400,1200,1100,1000,990,980,970,960,950,940,930,920,910,900,890,880,870,860,850,840,830,820,810,800,790,780,770,760,750,740,730,720,710,700,690,680,670,660,650,640,630,620,610,600,590,580,570,560,550,540,530,520,510,500,490,480,470,460,450,440,430,420,410,400,390,380,370,360,350,340,330,320,310,300,290,280,270,260,250,240,230,220,210,200,190,180,170,160,150,140,130,120,110,100,90,80,70,60,50,40,30,20,10,4,3,2,1,1,1',
    ];
    private static ?array $cache = null;

    public static function reset(): void { self::$cache = null; }

    /** Vestavěná tabulka ČFSAS, když v databázi žádný systém není (nová instalace). */
    public static function ensure(): void
    {
        if (Db::val('SELECT 1 FROM point_systems LIMIT 1')) return;
        $now = time();
        Db::insert('point_systems', ['id' => Ulid::new(), 'name' => 'ČFSAS – bodová tabulka', 'descr' => 'Bodová tabulka ČFSAS (řádek pro každou hodnotu závodu).', 'kind' => 'table',
            'data' => json_encode(['rows' => self::TABLE, 'ref' => 1000, 'tail' => 'zero']), 'is_default' => 1, 'created_by' => 'system', 'created_at' => $now, 'updated_at' => $now]);
        self::reset();
    }

    /** @return array<string, array> systémy podle id (data rozbalená), výchozí první */
    public static function all(): array
    {
        if (self::$cache !== null) return self::$cache;
        self::ensure();
        self::$cache = [];
        foreach (Db::all('SELECT * FROM point_systems ORDER BY is_default DESC, name, id') as $r) {
            $d = json_decode((string)$r['data'], true) ?: [];
            $s = ['id' => $r['id'], 'name' => $r['name'], 'descr' => (string)$r['descr'], 'kind' => $r['kind'], 'default' => (int)$r['is_default'] === 1,
                'tail' => ($d['tail'] ?? 'zero') === 'last' ? 'last' : 'zero', 'updated_at' => (int)$r['updated_at']];
            if ($r['kind'] === 'table') {
                $s['rows'] = [];
                foreach ((array)($d['rows'] ?? []) as $v => $row) $s['rows'][(int)$v] = is_array($row) ? array_map('intval', $row) : array_map('intval', explode(',', (string)$row));
                ksort($s['rows']);
                $s['ref'] = (int)($d['ref'] ?? 1000);
                if (!isset($s['rows'][$s['ref']])) $s['ref'] = (int)array_key_first($s['rows']);
            } else {
                $s['row'] = array_map(fn($v) => is_int($v) ? $v : (float)$v, (array)($d['row'] ?? []));
            }
            self::$cache[$s['id']] = $s;
        }
        return self::$cache;
    }

    public static function get(?string $id): ?array
    {
        $all = self::all();
        return $id && isset($all[$id]) ? $all[$id] : self::defaultSys();
    }

    public static function defaultSys(): ?array
    {
        foreach (self::all() as $s) if ($s['default']) return $s;
        $all = self::all();
        return $all ? reset($all) : null;
    }

    public static function defaultId(): string { return (string)(self::defaultSys()['id'] ?? ''); }

    /** Body za umístění v systému (null = výchozí). */
    public static function pts(?string $sysId, int $place, int $value): int
    {
        if ($place < 1 || $value <= 0) return 0;
        $s = self::get($sysId);
        if (!$s) return 0;
        if ($s['kind'] === 'table') {
            if (isset($s['rows'][$value])) $row = $s['rows'][$value];
            else { $ref = $s['rows'][$s['ref']] ?? []; $row = array_map(fn($x) => $x * $value / max(1, $s['ref']), $ref); }
            $v = $row[$place - 1] ?? ($s['tail'] === 'last' && $row ? end($row) : 0);
            return (int)round($v);
        }
        $row = $s['row'];
        if (!$row || $row[0] <= 0) return 0;
        $x = $row[$place - 1] ?? ($s['tail'] === 'last' ? end($row) : 0);
        return (int)round($x / $row[0] * $value);
    }

    /** Bodovací systém seriálu (napevno; seriál bez systému = výchozí). */
    public static function ofSeries(string $sid): ?string
    {
        $v = Db::val('SELECT point_system_id FROM series WHERE id = ?', [$sid]);
        return $v === null || $v === false ? null : (string)$v;
    }

    /** Otisk všech systémů (pro přepočet seriálů a rankingu po úpravě). */
    public static function sig(): string
    {
        return md5(json_encode(Db::all('SELECT id, updated_at, is_default FROM point_systems ORDER BY id')));
    }

    /** Seriály, které systém používají; locked = používá ho archivovaný seriál (úprava jen jako nový systém). */
    public static function usage(): array
    {
        $out = [];
        $def = self::defaultId();
        foreach (Db::all('SELECT id, name, year, status, point_system_id FROM series ORDER BY year DESC, name') as $s)
            $out[$s['point_system_id'] ?? $def][] = ['id' => $s['id'], 'name' => $s['name'], 'year' => (int)$s['year'], 'status' => $s['status']];
        return $out;
    }

    /** Pohled pro správu: řada (u tabulky referenční řádek), ukázka bodů, použití. */
    public static function view(array $s, array $usage): array
    {
        $used = $usage[$s['id']] ?? [];
        $row = $s['kind'] === 'table' ? ($s['rows'][$s['ref']] ?? []) : $s['row'];
        return ['id' => $s['id'], 'name' => $s['name'], 'descr' => $s['descr'], 'kind' => $s['kind'], 'default' => $s['default'], 'tail' => $s['tail'],
            'row' => array_values($row), 'ref' => $s['kind'] === 'table' ? $s['ref'] : null, 'values' => $s['kind'] === 'table' ? array_keys($s['rows']) : [], 'places' => count($row),
            'sample' => array_map(fn($v) => ['value' => $v, 'pts' => array_map(fn($p) => self::pts($s['id'], $p, $v), [1, 2, 3, 4, 5, 10, 20])], [2000, 500]),
            'series' => $used, 'locked' => $s['kind'] === 'table' || (bool)array_filter($used, fn($x) => $x['status'] === 'archive'),
            'builtin' => $s['kind'] === 'table'];
    }

    /**
     * Rozbor řady z tabulky (řádky buněk): sloupec Body / % / první číselný sloupec; řádky s místem nebo bez; i jedna buňka „1000, 860, 750…“.
     * @return array{row: list<int|float>, errors: list<string>, info: list<string>}
     */
    public static function parse(array $rows): array
    {
        $vals = []; $errors = []; $info = [];
        $num = function ($v) { $t = str_replace([' ', "\u{00a0}", ','], ['', '', '.'], trim((string)$v)); return is_numeric($t) ? (float)$t : null; };
        $rows = array_values(array_filter($rows, fn($r) => array_filter((array)$r, fn($c) => trim((string)$c) !== '')));
        $cells0 = $rows ? array_values(array_filter((array)$rows[0], fn($c) => trim((string)$c) !== '')) : [];
        if (count($rows) === 1 && count($cells0) > 1 && !array_filter($cells0, fn($c) => $num($c) === null)) {
            $vals = array_map($num, $cells0);
        } elseif (count($rows) === 1 && count($cells0) === 1) {
            foreach (preg_split('/[;,\s]+/', trim((string)$cells0[0])) as $x) if ($x !== '') $vals[] = $num($x);
        } else {
            $col = null; $placeCol = null; $start = 0;
            $head = array_map(fn($c) => Clubs::norm((string)$c), (array)($rows[0] ?? []));
            $raw = array_map(fn($c) => trim((string)$c), (array)($rows[0] ?? []));
            foreach ($head as $i => $h) {
                if ($h === '' && $raw[$i] !== '%') continue;
                if (preg_match('/^(misto|poradi|umisteni|place|pos|rank)/', $h)) $placeCol = $i;
                elseif (preg_match('/^(body|bod|points|pts|procent|pct|hodnota)/', $h) || str_contains($raw[$i], '%')) $col ??= $i;
            }
            if ($col !== null || $placeCol !== null) $start = 1;
            if ($col === null) {
                $first = (array)($rows[$start] ?? []);
                foreach ($first as $i => $c) if ($i !== $placeCol && $num($c) !== null) { $col = $i; break; }
                if ($placeCol === null && $col !== null && isset($first[$col + 1]) && $num($first[$col + 1]) !== null && (int)$num($first[$col]) === 1) { $placeCol = $col; $col++; }
            }
            if ($col === null) return ['row' => [], 'errors' => ['V tabulce není sloupec s body (záhlaví „Body“ nebo „%“, nebo čísla v prvním sloupci).'], 'info' => []];
            if ($placeCol !== null) $info[] = 'Sloupec s místy přeskočen, body ze sloupce ' . ($col + 1) . '.';
            $expect = 1;
            foreach (array_slice($rows, $start) as $i => $r) {
                $v = $num($r[$col] ?? '');
                if ($v === null) { if (trim((string)($r[$col] ?? '')) !== '') $errors[] = 'Řádek ' . ($i + $start + 1) . ': „' . $r[$col] . '“ není číslo.'; continue; }
                if ($placeCol !== null) {
                    $p = $num($r[$placeCol] ?? '');
                    if ($p !== null && (int)$p !== $expect) $errors[] = 'Řádek ' . ($i + $start + 1) . ': místo ' . (int)$p . ' – čekalo se ' . $expect . '.';
                }
                $vals[] = $v; $expect++;
            }
        }
        $vals = array_values(array_filter($vals, fn($v) => $v !== null));
        return self::check($vals, $errors, $info);
    }

    /** Kontrola řady: kladné první místo, nezáporná čísla, horší místo nemá víc bodů, nejvýš 500 míst. */
    public static function check(array $vals, array $errors = [], array $info = []): array
    {
        $vals = array_map(fn($v) => is_float($v) && floor($v) == $v && abs($v) < 1e9 ? (int)$v : $v, $vals);
        if (!$vals) $errors[] = 'Řada je prázdná.';
        elseif ($vals[0] <= 0) $errors[] = 'Body za 1. místo musí být kladné.';
        if (count($vals) > self::MAX_PLACES) $errors[] = 'Nejvýš ' . self::MAX_PLACES . ' míst.';
        foreach ($vals as $i => $v) {
            if ($v < 0) { $errors[] = ($i + 1) . '. místo: záporné body.'; break; }
            if ($i && $v > $vals[$i - 1]) { $errors[] = ($i + 1) . '. místo má víc bodů (' . self::fmt($v) . ') než ' . $i . '. místo (' . self::fmt($vals[$i - 1]) . ').'; break; }
        }
        if ($vals && !$errors) $info[] = count($vals) . ' míst, 1. místo = ' . self::fmt($vals[0]) . ($vals[0] == 100 ? ' (procenta)' : ' (body se přepočtou poměrem k bodům vítěze závodu)') . '.';
        return ['row' => $vals, 'errors' => $errors, 'info' => $info];
    }

    public static function fmt(float|int $v): string { return rtrim(rtrim(number_format((float)$v, 2, ',', ''), '0'), ','); }

    public static function find(string $id): array
    {
        return self::all()[$id] ?? throw new ApiError('NOT_FOUND');
    }
}
