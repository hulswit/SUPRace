@echo off
rem SUP zavody v2 - zavod bez internetu: spusti aplikaci na tomto pocitaci (i pro telefony na Wi-Fi) a otevre prohlizec.
rem Okno nechte otevrene po celou dobu zavodu - zavrenim se aplikace zastavi (data zustanou).
chcp 65001 >nul
setlocal
set "NB=%~dp0"
set "PHP=%NB%php\php.exe"
if not exist "%PHP%" (
  where php >nul 2>nul
  if errorlevel 1 (
    echo.
    echo  PHP neni pripravene. Spustte nejdriv "Pripravit-PHP.bat" ^(jednou, s internetem^).
    echo.
    pause
    exit /b 1
  )
  set "PHP=php"
)
set PORT=8090
cd /d "%NB%.."
echo.
echo  SUP zavody v2 - zavod bez internetu
echo  Na tomto pocitaci: http://127.0.0.1:%PORT%/administrace
echo  Telefony na stejne Wi-Fi: adresu a QR kod najdete v aplikaci (zavod - Zarizeni).
echo  Toto okno NEZAVIREJTE - zavrenim se aplikace zastavi. Data zustanou.
echo.
start "" "http://127.0.0.1:%PORT%/administrace"
"%PHP%" -d upload_max_filesize=200M -d post_max_size=210M -d memory_limit=1024M -d max_execution_time=0 -S 0.0.0.0:%PORT% -t public public\router.php
echo.
echo  Aplikace se zastavila. Pokud to nebylo zavrenim okna, zkontrolujte hlaseni vyse (napr. port %PORT% uz pouziva jina aplikace).
pause
