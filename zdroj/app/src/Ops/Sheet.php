<?php
declare(strict_types=1);

namespace Sup\Ops;

use Sup\Api\ApiError;

/**
 * Čtení tabulek z nahraného souboru nebo vloženého textu: .xlsx (první list, bez knihoven – ZipArchive + XML), .csv (oddělovač ; , nebo tabulátor),
 * text zkopírovaný z Excelu (tabulátory). Vrací řádky buněk jako texty.
 */
final class Sheet
{
    public const MAX_BYTES = 5 * 1024 * 1024;

    /** @return list<list<string>> */
    public static function read(string $bytes, string $name = ''): array
    {
        if (strlen($bytes) > self::MAX_BYTES) throw new ApiError('VALIDATION', 'Soubor je větší než 5 MB.');
        if (str_starts_with($bytes, "PK\x03\x04")) return self::xlsx($bytes);
        if (str_starts_with($bytes, "\xD0\xCF\x11\xE0")) throw new ApiError('VALIDATION', 'Starý formát Excelu (.xls) neumím přečíst – uložte soubor jako .xlsx nebo .csv.');
        return self::text($bytes);
    }

    /** CSV nebo text z Excelu. */
    public static function text(string $s): array
    {
        if (str_starts_with($s, "\xEF\xBB\xBF")) $s = substr($s, 3);
        if (!mb_check_encoding($s, 'UTF-8')) $s = (string)mb_convert_encoding($s, 'UTF-8', 'Windows-1250');
        $s = str_replace(["\r\n", "\r"], "\n", $s);
        $first = strtok($s, "\n") ?: '';
        $cnt = ['\t' => substr_count($first, "\t"), ';' => substr_count($first, ';'), ',' => substr_count($first, ',')];
        arsort($cnt);
        $d = array_key_first($cnt);
        $d = $d === '\t' ? "\t" : $d;
        if (max($cnt) === 0) $d = "\t";
        $rows = [];
        $f = fopen('php://temp', 'w+');
        fwrite($f, $s); rewind($f);
        while (($r = fgetcsv($f, 0, $d, '"', '')) !== false) {
            if ($r === [null]) continue;
            $rows[] = array_map(fn($c) => trim((string)$c), $r);
        }
        fclose($f);
        return $rows;
    }

    /** První list sešitu .xlsx. */
    public static function xlsx(string $bytes): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'xls');
        file_put_contents($tmp, $bytes);
        $z = new \ZipArchive();
        try {
            if ($z->open($tmp) !== true) throw new ApiError('VALIDATION', 'Soubor .xlsx nejde otevřít.');
            $shared = [];
            if (($ss = $z->getFromName('xl/sharedStrings.xml')) !== false) {
                $x = self::xml($ss);
                foreach ($x->si as $si) $shared[] = self::txt($si);
            }
            // první list podle sešitu; list „Komplet“ (export výsledků, jako 0.21) má přednost
            $path = 'xl/worksheets/sheet1.xml';
            $wb = $z->getFromName('xl/workbook.xml'); $rels = $z->getFromName('xl/_rels/workbook.xml.rels');
            if ($wb !== false && $rels !== false) {
                $w = self::xml($wb); $rl = self::xml($rels);
                $first = $w->sheets->sheet[0] ?? null;
                foreach ($w->sheets->sheet as $sh) if (mb_strtolower(trim((string)$sh['name'])) === 'komplet') { $first = $sh; break; }
                if ($first) {
                    $rid = (string)$first->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
                    foreach ($rl->Relationship as $r) if ((string)$r['Id'] === $rid) { $t = ltrim((string)$r['Target'], '/'); $path = str_starts_with($t, 'xl/') ? $t : 'xl/' . $t; }
                }
            }
            $sheet = $z->getFromName($path);
            if ($sheet === false) throw new ApiError('VALIDATION', 'V souboru .xlsx není žádný list.');
            $x = self::xml($sheet);
            $rows = [];
            foreach ($x->sheetData->row as $row) {
                $out = [];
                foreach ($row->c as $c) {
                    $ref = (string)$c['r'];
                    $col = $ref !== '' ? self::col($ref) : count($out);
                    $t = (string)$c['t'];
                    $v = $t === 's' ? ($shared[(int)$c->v] ?? '') : ($t === 'inlineStr' ? self::txt($c->is) : (string)$c->v);
                    if ($t === '' && is_numeric($v) && str_contains($v, '.')) $v = rtrim(rtrim(number_format((float)$v, 10, '.', ''), '0'), '.');
                    while (count($out) < $col) $out[] = '';
                    $out[$col] = trim($v);
                }
                $r = (int)$row['r'];
                if ($r > 0) { while (count($rows) < $r - 1) $rows[] = []; $rows[$r - 1] = $out; } else $rows[] = $out;
            }
            return $rows;
        } finally { @$z->close(); @unlink($tmp); }
    }

    private static function xml(string $s): \SimpleXMLElement
    {
        $x = simplexml_load_string($s, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_COMPACT);
        if ($x === false) throw new ApiError('VALIDATION', 'Soubor .xlsx je poškozený.');
        return $x;
    }

    private static function txt(\SimpleXMLElement $n): string
    {
        if (isset($n->t)) return (string)$n->t;
        $s = '';
        foreach ($n->r as $r) $s .= (string)$r->t;
        return $s;
    }

    private static function col(string $ref): int
    {
        preg_match('/^([A-Z]+)/', $ref, $m);
        $n = 0;
        foreach (str_split($m[1] ?? 'A') as $ch) $n = $n * 26 + (ord($ch) - 64);
        return $n - 1;
    }
}
