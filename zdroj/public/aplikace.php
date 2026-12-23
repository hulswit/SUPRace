<?php
/**
 * 2.9.25: stažení aplikace SUP Fotofiniš pro Android (krok 1 – test telefonu) a propojení se závodní aplikací.
 * Veřejná stránka bez dat závodů; aplikace jen měří telefon a hodiny proti cas.php.
 */
declare(strict_types=1);
// 2.9.26: složka stahnout/ (app/ je v kořenovém .htaccess zakázaná – kořen webu na celé složce aplikace → 403); stažení přes PHP se správným typem
$apk = __DIR__ . '/stahnout/sup-fotofinis.apk';
if (isset($_GET['apk'])) {
    if (!is_file($apk)) { http_response_code(404); exit; }
    header('Content-Type: application/vnd.android.package-archive');
    header('Content-Disposition: attachment; filename="sup-fotofinis.apk"');
    header('Content-Length: ' . filesize($apk));
    header('Cache-Control: no-cache');
    header('X-Content-Type-Options: nosniff');
    readfile($apk);
    exit;
}
$size = is_file($apk) ? number_format(filesize($apk) / 1024 / 1024, 1, ',', ' ') . ' MB' : '';
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-cache');
header("Content-Security-Policy: default-src 'self'; style-src 'unsafe-inline'; script-src 'unsafe-inline'; img-src 'self' data:");
?><!DOCTYPE html>
<html lang="cs"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>SUP Fotofiniš – aplikace pro Android</title>
<link rel="icon" type="image/png" sizes="32x32" href="assets/icons/admin-32.png"><link rel="icon" type="image/png" sizes="192x192" href="assets/icons/admin-192.png"><link rel="apple-touch-icon" href="assets/icons/admin-apple-180.png">
<style>
body{font:16px/1.5 system-ui,sans-serif;margin:0;background:#f1f5f9;color:#0f172a}
main{max-width:560px;margin:0 auto;padding:20px 16px 40px}
h1{font-size:22px;margin:.2em 0 .6em}
.card{background:#fff;border-radius:12px;padding:16px;margin:12px 0;box-shadow:0 1px 3px #0001}
a.btn{display:block;text-align:center;background:#0891b2;color:#fff;text-decoration:none;font-weight:600;padding:14px;border-radius:10px;margin:10px 0}
a.btn.sec{background:#0f172a}
ol{padding-left:1.2em}li{margin:.35em 0}.muted{color:#64748b;font-size:14px}
.warn{background:#fef3c7;border-radius:8px;padding:10px;font-size:14px}
</style></head><body><main>
<h1>📱 SUP Fotofiniš pro Android</h1>
<div class="card">
<p><b>Foto finiš přímo v telefonu.</b> Telefon na stativu natočí dojezd zpomaleně (až 480 snímků/s), sám složí pás foto finiše
a hned ho pošle k rozjížďce do administrace – bez nošení videa k počítači. Video zůstává v telefonu. Přihlašuje se PINem časomíry.</p>
<?php if ($size): ?>
<a class="btn" id="ap-dl" href="aplikace.php?apk=1">⬇ Stáhnout aplikaci (verze 0.17, <?= $size ?>)</a>
<?php else: ?>
<p class="warn">Aplikace na serveru chybí.</p>
<?php endif; ?>
<a class="btn sec" id="ap-link" href="#">🔗 Propojit aplikaci s tímto webem</a>
<p class="muted" id="ap-nonand" hidden>Tuto stránku otevřete v telefonu s Androidem (aplikace pro iPhone není).</p>
</div>
<div class="card">
<ol>
<li>Stáhněte aplikaci a otevřete stažený soubor. Telefon se zeptá, jestli smí prohlížeč instalovat aplikace – povolte
(aplikace není z Obchodu Play; Play Protect může upozornit na neznámou aplikaci → <i>Přesto nainstalovat</i>).</li>
<li>Vraťte se sem a klepněte na <b>Propojit aplikaci s tímto webem</b> – aplikace si uloží adresu a ověří hodiny.</li>
<li>V aplikaci <b>Přihlásit PINem</b> (PIN časomíry závodu) a <b>📷 Otevřít kameru</b> – obraz přes celou obrazovku, otáčí se s telefonem;
rozjížďku vyberete nahoře.</li>
<li>Body <b>A</b> a <b>B</b> čáry přetáhněte na cílové bóje. Před dojezdem <b>⏺ Natáčet</b>, po dojezdu <b>⏹ Zastavit</b> – za pár sekund je pás
v administraci u rozjížďky (📷 Foto finiš).</li>
<li><b>🔧 Test telefonu</b> v aplikaci ověří, co telefon umí (snímky/s, hodiny).</li>
</ol>
</div>
</main>
<script>
(function () {
  var base = location.href.replace(/[?#].*$/, '').replace(/aplikace\.php$/, '').replace(/\/$/, '');
  var a = document.getElementById('ap-link');
  a.href = 'supfotofinis://nastav?u=' + encodeURIComponent(base);
  if (!/Android/i.test(navigator.userAgent)) { a.hidden = true; document.getElementById('ap-nonand').hidden = false; }
})();
</script>
</body></html>
