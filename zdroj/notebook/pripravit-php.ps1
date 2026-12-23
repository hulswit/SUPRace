# SUP závody v2 - příprava PHP pro závod bez internetu: stáhne PHP pro Windows (x64, NTS) do složky notebook\php
# a zapne potřebná rozšíření (SQLite, mbstring, OpenSSL, sockets). Spouští ho Pripravit-PHP.bat; potřebuje internet.
$ErrorActionPreference = 'Stop'
$dir = Join-Path $PSScriptRoot 'php'
$urls = @(
  'https://windows.php.net/downloads/releases/latest/php-8.5-nts-Win32-vs17-x64-latest.zip',
  'https://windows.php.net/downloads/releases/latest/php-8.4-nts-Win32-vs17-x64-latest.zip',
  'https://windows.php.net/downloads/releases/latest/php-8.3-nts-Win32-vs16-x64-latest.zip'
)
[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12
$zip = Join-Path $env:TEMP 'sup-zavody-php.zip'
$ok = $false
foreach ($u in $urls) {
  try {
    Write-Host "Stahuji PHP: $u"
    Invoke-WebRequest -Uri $u -OutFile $zip -UseBasicParsing
    $ok = $true; break
  } catch { Write-Host "  nepodařilo se ($($_.Exception.Message))" }
}
if (-not $ok) {
  Write-Host ''
  Write-Host 'PHP se nepodařilo stáhnout. Stáhněte ručně z https://windows.php.net/download/ (x64 Non Thread Safe, Zip)'
  Write-Host "a rozbalte do složky: $dir   - pak spusťte tento soubor znovu (doplní nastavení)."
  if (-not (Test-Path (Join-Path $dir 'php.exe'))) { exit 1 }
} else {
  if (Test-Path $dir) { Remove-Item $dir -Recurse -Force }
  Expand-Archive -Path $zip -DestinationPath $dir
  Remove-Item $zip -Force
}
$ini = Join-Path $dir 'php.ini'
$base = Join-Path $dir 'php.ini-production'
if (Test-Path $base) { Copy-Item $base $ini -Force } elseif (-not (Test-Path $ini)) { New-Item $ini -ItemType File | Out-Null }
$ext = Join-Path $dir 'ext'
Add-Content -Path $ini -Encoding ASCII -Value @"

; --- SUP zavody v2 (notebook) ---
extension_dir = "$ext"
extension=pdo_sqlite
extension=sqlite3
extension=mbstring
extension=openssl
extension=sockets
extension=zip
date.timezone = Europe/Prague
upload_max_filesize = 200M
post_max_size = 210M
memory_limit = 1024M
max_execution_time = 0
"@
$php = Join-Path $dir 'php.exe'
$mods = & $php -m 2>&1
if ($LASTEXITCODE -ne 0 -or -not ($mods -match 'pdo_sqlite')) {
  Write-Host ''
  Write-Host 'PHP se nespustilo nebo chybí SQLite. Nejčastěji chybí Microsoft Visual C++ Redistributable (x64):'
  Write-Host 'https://aka.ms/vs/17/release/vc_redist.x64.exe - nainstalujte ho a spusťte tento soubor znovu.'
  exit 1
}
Write-Host ''
Write-Host ('Hotovo: ' + (& $php -r 'echo "PHP ", PHP_VERSION;'))
Write-Host 'Teď spusťte Spustit-zavod.bat.'
