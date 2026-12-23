@echo off
rem SUP zavody v2 - stazeni PHP pro Windows do slozky notebook\php (jednou, s internetem).
chcp 65001 >nul
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0pripravit-php.ps1"
pause
