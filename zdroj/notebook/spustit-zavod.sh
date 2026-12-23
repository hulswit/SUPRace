#!/bin/sh
# SUP závody v2 – závod bez internetu na Macu / Linuxu: spustí aplikaci (i pro telefony na Wi-Fi). Terminál nechte otevřený.
cd "$(dirname "$0")/.." || exit 1
PORT=8090
command -v php >/dev/null 2>&1 || { echo "Chybí PHP 8.2+ (Mac: brew install php)."; exit 1; }
echo "SUP závody v2 – na tomto počítači: http://127.0.0.1:$PORT/administrace  (telefony: adresa v aplikaci, závod → Zařízení)"
( sleep 1; (open "http://127.0.0.1:$PORT/administrace" 2>/dev/null || xdg-open "http://127.0.0.1:$PORT/administrace" 2>/dev/null) ) &
PHP_CLI_SERVER_WORKERS=4 exec php -d upload_max_filesize=200M -d post_max_size=210M -d memory_limit=1024M -d max_execution_time=0 -S 0.0.0.0:$PORT -t public public/router.php
