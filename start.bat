@echo off
setlocal EnableExtensions DisableDelayedExpansion
chcp 65001 >nul
title Admin Polls - 10
pushd "%~dp0" || exit /b 1
if not exist "vendor\autoload.php" (
    echo Распакуйте весь архив вместе с папкой vendor.
    goto fail
)
set "POLL_PHP="
for /f "delims=" %%P in ('where php.exe 2^>nul') do if not defined POLL_PHP call :check "%%P"
for /d %%D in ("C:\laragon\bin\php\php-*") do if not defined POLL_PHP call :check "%%~fD\php.exe"
if not defined POLL_PHP call :check "C:\xampp\php\php.exe"
if not defined POLL_PHP (
    echo Нужен PHP 8.2 или новее с pdo_mysql и mbstring.
    echo Если Laragon установлен в другую папку, запустите start.bat из терминала Laragon.
    goto fail
)
echo Используется %POLL_PHP%
"%POLL_PHP%" setup-local.php
if errorlevel 1 goto fail
echo Оставьте это окно открытым. Для остановки нажмите Ctrl+C.
echo Админ-панель   http://127.0.0.1:8000/admin
start "" /b powershell.exe -NoProfile -Command "$url='http://127.0.0.1:8000/admin'; for($i=0;$i -lt 30;$i++){try{$r=Invoke-WebRequest -UseBasicParsing -Uri $url -TimeoutSec 2; if($r.StatusCode -eq 200){Start-Process $url;break}}catch{}; Start-Sleep -Seconds 1}"
"%POLL_PHP%" artisan serve --host=127.0.0.1 --port=8000 --tries=1 --no-reload
if errorlevel 1 goto fail
popd
exit /b 0

:check
if not exist "%~1" exit /b 0
"%~1" -r "exit(PHP_VERSION_ID >= 80200 && extension_loaded('pdo_mysql') && extension_loaded('mbstring') ? 0 : 1);" >nul 2>&1
if not errorlevel 1 set "POLL_PHP=%~1"
exit /b 0

:fail
echo Проверьте сообщения выше и инструкцию в README.md.
pause
popd
exit /b 1
