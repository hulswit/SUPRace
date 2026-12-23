<?php
declare(strict_types=1);

namespace Sup\Domain;

/**
 * Výchozí zásady zpracování osobních údajů (2.9.56, jako 0.21 Race\Privacy): šablona app/templates/zasady-gdpr.md,
 * kterou si pořadatel v Nastavení → Přihlášky a startovné upraví. Místa [***…***] se doplní z údajů správce a názvu závodu;
 * nepovinné údaje (IČO, telefon, zápis v rejstříku) se při nevyplnění z věty vypustí. Dokud text obsahuje [***…***],
 * online přihlášky nejde zapnout (na webu by se ukázaly nevyplněné údaje).
 */
final class PrivacyPolicy
{
    public const MARK = '/\[\*{3}(.+?)\*{3}\]/u';

    public static function template(): string
    {
        $f = APP_DIR . '/templates/zasady-gdpr.md';
        return is_file($f) ? (string)file_get_contents($f) : '';
    }

    /** Doplní místa šablony (prázdný text = výchozí šablona) z údajů správce (org, ico, addr, email, phone, reg, term) a názvu závodu. */
    public static function fill(string $txt, string $raceName, array $gdpr): string
    {
        if (trim($txt) === '') $txt = self::template();
        $val = fn(string $k) => trim((string)($gdpr[$k] ?? ''));
        $map = ['NÁZEV POŘADATELE' => $val('org'), 'IČO' => $val('ico'), 'ADRESA SÍDLA' => $val('addr'), 'e-mail@organizatora.cz' => $val('email'),
            '+420 123 456 789' => $val('phone'), 'NÁZEV ZÁVODU' => trim($raceName)];
        foreach (['IČO', '+420 123 456 789'] as $k)
            if ($map[$k] === '') $txt = (string)preg_replace('/,\s*[^,\[\n]*\[\*{3}' . preg_quote($k, '/') . '\*{3}\]/u', '', $txt);
        $txt = (string)preg_replace_callback('/,\s*zapsan\S*\s*\[\*{3}v obchodním[^\]]*?\*{3}\]/u', fn() => $val('reg') !== '' ? ', zapsaný ' . $val('reg') : '', $txt);
        $txt = (string)preg_replace_callback(self::MARK, fn($m) => ($map[$m[1]] ?? '') !== '' ? $map[$m[1]] : $m[0], $txt);
        if ($val('term') !== '') $txt = str_replace('[např. 1 rok / 3 roky]', $val('term'), $txt);
        return str_replace('[Název časomíry / systému, např. SportSoft, Ironteam apod.]', 'registrační a časomírný systém pořadatele', $txt);
    }

    /** Nevyplněná místa ([***IČO***] → „IČO“), bez opakování. */
    public static function placeholders(string $txt): array
    {
        preg_match_all(self::MARK, $txt, $m);
        return array_values(array_unique($m[1] ?? []));
    }
}
