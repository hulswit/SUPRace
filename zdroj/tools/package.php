<?php
/** Zabalí nasaditelný zip: php tools/package.php [cílová složka]. Předtím npm run build (sestavené public/assets). */
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

$root = ROOT_DIR;
$outDir = $argv[1] ?? '/home/claude/out';
if (!is_file("$root/public/assets/admin.js")) { fwrite(STDERR, "Chybí public/assets – spusťte npm run build\n"); exit(1); }
@mkdir($outDir, 0775, true);
$zipPath = "$outDir/sup-zavody-" . APP_VERSION . '.zip';
@unlink($zipPath);
$zip = new ZipArchive();
$zip->open($zipPath, ZipArchive::CREATE);
$base = 'sup-zavody-v2';
$add = function (string $rel) use ($zip, $root, $base, &$add) {
    $path = "$root/$rel";
    if (is_dir($path)) { foreach (scandir($path) as $f) if ($f !== '.' && $f !== '..') $add("$rel/$f"); return; }
    $zip->addFile($path, "$base/$rel");
};
foreach (['app', 'public', 'notebook', '.htaccess', 'NAVOD.md', 'README.md', 'ZADANI.md', 'PLAN.md', 'NAVRH.md'] as $p) if (file_exists("$root/$p")) $add($p);
$zip->close();
echo "$zipPath\n";
