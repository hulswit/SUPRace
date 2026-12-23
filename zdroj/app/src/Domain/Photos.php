<?php
declare(strict_types=1);

namespace Sup\Domain;

use Sup\Api\ApiError;
use Sup\Core\I18n;

/**
 * Fotky závodníků (2.9.1): obrázek z účtu (data URL JPEG / PNG / WebP) se přepočítá přes GD (zahodí EXIF i polohu),
 * uloží jako JPEG v DATA_DIR/photos/<id>.jpg (nejvýš 800 px) a <id>_s.jpg (náhled 160 px). Zobrazuje public/foto.php –
 * jen se souhlasem se zveřejněním fotky (nebo majiteli účtu).
 */
final class Photos
{
    public const MAX_BYTES = 8_000_000;

    public static function dir(): string { return DATA_DIR . '/photos'; }

    public static function valid(?string $id): bool { return is_string($id) && preg_match('/^[a-f0-9]{24}$/', $id) === 1; }

    public static function path(string $id, bool $small = false): ?string
    {
        if (!self::valid($id)) return null;
        $p = self::dir() . '/' . $id . ($small ? '_s' : '') . '.jpg';
        return is_file($p) ? $p : null;
    }

    public static function store(string $dataUrl): string
    {
        $bad = fn() => new ApiError('VALIDATION', I18n::t('photo.bad'), ['photo' => I18n::t('photo.bad')]);
        if (!preg_match('#^data:image/(jpeg|png|webp);base64,#', $dataUrl, $m)) throw $bad();
        $raw = base64_decode(substr($dataUrl, strlen($m[0])), true);
        if ($raw === false || strlen($raw) < 100) throw $bad();
        if (strlen($raw) > self::MAX_BYTES) throw new ApiError('VALIDATION', I18n::t('photo.big'), ['photo' => I18n::t('photo.big')]);
        if (!function_exists('imagecreatefromstring')) throw new ApiError('VALIDATION', I18n::t('photo.no_gd'));
        $info = @getimagesizefromstring($raw);
        if (!$info || $info[0] < 16 || $info[1] < 16 || $info[0] * $info[1] > 40_000_000) throw $bad();
        $src = @imagecreatefromstring($raw);
        if (!$src) throw $bad();
        if (!is_dir(self::dir())) @mkdir(self::dir(), 0770, true);
        $id = bin2hex(random_bytes(12));
        try {
            self::write($src, 800, self::dir() . "/$id.jpg", false);
            self::write($src, 160, self::dir() . "/{$id}_s.jpg", true);
        } finally { imagedestroy($src); }
        return $id;
    }

    /** Zmenšení (náhled ořízne na čtverec) a uložení jako JPEG. */
    private static function write(\GdImage $src, int $max, string $file, bool $square): void
    {
        $w = imagesx($src); $h = imagesy($src);
        $sx = 0; $sy = 0; $sw = $w; $sh = $h;
        if ($square) { $s = min($w, $h); $sx = intdiv($w - $s, 2); $sy = intdiv($h - $s, 2); $sw = $sh = $s; }
        $k = min(1, $max / max($sw, $sh));
        $dw = max(1, (int)round($sw * $k)); $dh = max(1, (int)round($sh * $k));
        $dst = imagecreatetruecolor($dw, $dh);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));   // průhledné PNG na bílé
        imagecopyresampled($dst, $src, 0, 0, $sx, $sy, $dw, $dh, $sw, $sh);
        $ok = imagejpeg($dst, $file . '.tmp', 85);
        imagedestroy($dst);
        if (!$ok || !rename($file . '.tmp', $file)) throw new ApiError('SERVER');
        @chmod($file, 0660);
    }

    public static function delete(?string $id): void
    {
        if (!self::valid($id)) return;
        foreach (['', '_s'] as $s) @unlink(self::dir() . '/' . $id . $s . '.jpg');
    }
}
