<?php
declare(strict_types=1);

namespace Sup\Api;

use Sup\Core\I18n;
use Sup\Core\Ulid;

/**
 * Popis a kontrola vstupů API. Spec pole: ['type' => string|int|bool|email|ulid|enum|date|array|object|any, 'opt' => bool,
 * 'min' / 'max' (délka textu, hodnota čísla, počet položek), 'values' (enum), 'of' (položka pole), 'props' (objekt), 'null' => bool].
 * Zkratka: 'string' = ['type' => 'string'], 'string?' = nepovinné.
 */
final class Schema
{
    public static function norm(array|string $spec): array
    {
        if (is_string($spec)) {
            $opt = str_ends_with($spec, '?');
            return ['type' => rtrim($spec, '?'), 'opt' => $opt];
        }
        return $spec;
    }

    /**
     * Zkontroluje a převede vstup. Neznámá pole jsou chyba. @return array<string,mixed>
     * @throws ApiError VALIDATION s chybami u polí
     */
    public static function check(array $specs, mixed $args): array
    {
        if (!is_array($args) || (array_is_list($args) && $args !== [])) throw new ApiError('VALIDATION');
        $errs = []; $out = [];
        foreach ($args as $k => $_) if (!isset($specs[$k])) $errs[(string)$k] = I18n::t('val.unknown', ['f' => $k]);
        foreach ($specs as $k => $spec) {
            $spec = self::norm($spec);
            if (!array_key_exists($k, $args) || $args[$k] === '' && ($spec['type'] ?? '') !== 'string') {
                if (!empty($spec['opt'])) { if (array_key_exists('def', $spec)) $out[$k] = $spec['def']; continue; }
                $errs[$k] = I18n::t('val.required', ['f' => $k]); continue;
            }
            $e = self::value($spec, $args[$k], $k, $v);
            if ($e !== null) $errs[$k] = $e; else $out[$k] = $v;
        }
        if ($errs) throw new ApiError('VALIDATION', I18n::t('err.VALIDATION'), $errs);
        return $out;
    }

    private static function value(array $s, mixed $in, string $f, mixed &$out): ?string
    {
        $t = $s['type'];
        if ($in === null) { if (!empty($s['null']) || !empty($s['opt'])) { $out = null; return null; } return I18n::t('val.required', ['f' => $f]); }
        switch ($t) {
            case 'any': $out = $in; return null;
            case 'string':
            case 'email':
            case 'date':
                if (!is_string($in) && !is_int($in) && !is_float($in)) return I18n::t('val.type', ['f' => $f]);
                $v = trim((string)$in);
                if (!mb_check_encoding($v, 'UTF-8') || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $v)) return I18n::t('val.type', ['f' => $f]);
                $max = $s['max'] ?? ($t === 'string' ? 500 : 254);
                if (mb_strlen($v) > $max) return I18n::t('val.max', ['f' => $f, 'n' => $max]);
                if (isset($s['min']) && mb_strlen($v) < $s['min']) return I18n::t('val.min', ['f' => $f, 'n' => $s['min']]);
                if ($t === 'email' && $v !== '' && !filter_var($v, FILTER_VALIDATE_EMAIL)) return I18n::t('val.email');
                if ($t === 'email') $v = mb_strtolower($v);
                if ($t === 'date' && $v !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) || !checkdate((int)substr($v, 5, 2), (int)substr($v, 8, 2), (int)substr($v, 0, 4)))) return I18n::t('val.type', ['f' => $f]);
                $out = $v; return null;
            case 'int':
                if (is_string($in) && preg_match('/^-?\d+$/', trim($in))) $in = (int)trim($in);
                if (!is_int($in)) return I18n::t('val.type', ['f' => $f]);
                if (isset($s['min']) && $in < $s['min']) return I18n::t('val.min', ['f' => $f, 'n' => $s['min']]);
                if (isset($s['max']) && $in > $s['max']) return I18n::t('val.max', ['f' => $f, 'n' => $s['max']]);
                $out = $in; return null;
            case 'bool':
                if (!is_bool($in) && $in !== 0 && $in !== 1) return I18n::t('val.type', ['f' => $f]);
                $out = (bool)$in; return null;
            case 'ulid':
                if (!Ulid::valid($in)) return I18n::t('val.type', ['f' => $f]);
                $out = $in; return null;
            case 'enum':
                if (!in_array($in, $s['values'], true)) return I18n::t('val.enum', ['f' => $f]);
                $out = $in; return null;
            case 'array':
                if (!is_array($in) || !array_is_list($in)) return I18n::t('val.type', ['f' => $f]);
                if (count($in) > ($s['max'] ?? 1000)) return I18n::t('val.max', ['f' => $f, 'n' => $s['max'] ?? 1000]);
                $out = [];
                foreach ($in as $i => $item) {
                    $e = self::value(self::norm($s['of']), $item, "$f.$i", $v);
                    if ($e !== null) return $e;
                    $out[] = $v;
                }
                return null;
            case 'object':
                if (!is_array($in) || (array_is_list($in) && $in !== [])) return I18n::t('val.type', ['f' => $f]);
                try { $out = self::check($s['props'], $in); }
                catch (ApiError $e) { return $f . ': ' . implode(' ', $e->fields); }
                return null;
        }
        throw new \LogicException("Neznámý typ $t");
    }

    /** TypeScript typ ze spec (pro tools/gen-api.php). */
    public static function ts(array|string $spec): string
    {
        $s = self::norm($spec);
        $t = match ($s['type']) {
            'string', 'email', 'date', 'ulid' => 'string',
            'int' => 'number',
            'bool' => 'boolean',
            'any' => 'unknown',
            'enum' => implode(' | ', array_map(fn($v) => json_encode($v), $s['values'])),
            'array' => (str_contains($inner = self::ts($s['of']), '|') ? "($inner)" : $inner) . '[]',
            'object' => self::tsObject($s['props']),
        };
        return !empty($s['null']) ? "$t | null" : $t;
    }

    public static function tsObject(array $props): string
    {
        if (!$props) return '{}';
        $parts = [];
        foreach ($props as $k => $p) { $p = self::norm($p); $parts[] = $k . (!empty($p['opt']) ? '?' : '') . ': ' . self::ts($p); }
        return '{ ' . implode('; ', $parts) . ' }';
    }
}
