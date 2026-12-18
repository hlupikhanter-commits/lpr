@echo off
setlocal EnableExtensions DisableDelayedExpansion
chcp 65001 >nul
title Admin Polls - 10
pushd "%~dp0" || exit /b 1
if not exist "compose.yaml" goto missing
if not exist "artisan" goto missing
docker compose version >nul 2>&1
if errorlevel 1 goto install

echo Проверка Docker Desktop...
docker info >nul 2>&1
if not errorlevel 1 goto ready
if exist "%ProgramFiles%\Docker\Docker\Docker Desktop.exe" start "" "%ProgramFiles%\Docker\Docker\Docker Desktop.exe"
echo Дождитесь запуска Docker Desktop в режиме Linux-контейнеров.
for /l %%i in (1,1,60) do (
    timeout /t 3 /nobreak >nul
    docker info >nul 2>&1
    if not errorlevel 1 goto ready
)
echo Docker недоступен. Запустите Docker Desktop и повторите попытку.
goto fail

:ready
if exist ".env" goto database
copy /y ".env.example" ".env" >nul || goto fail

:database
echo Запускаю MySQL. Первая сборка может занять несколько минут.
docker compose up -d --wait db || goto fail
if exist "vendor\autoload.php" goto key
echo Устанавливаю зависимости Laravel...
docker compose run --rm -T php composer install --prefer-dist --no-interaction --no-progress || goto fail

:key
findstr /r /b /c:"APP_KEY=." ".env" >nul
if not errorlevel 1 goto migrate
docker compose run --rm -T php php artisan key:generate --no-interaction || goto fail

:migrate
echo Проверяю структуру базы и начальные данные...
docker compose run --rm -T php php artisan migrate --no-interaction || goto fail
docker compose run --rm -T php php -r "require 'vendor/autoload.php'; $app = require 'bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); if (App\Models\User::count() === 0 && App\Models\Category::count() === 0) { exit(Illuminate\Support\Facades\Artisan::call('db:seed')); }" || goto fail

echo Запускаю сайт...
docker compose up -d php || goto fail
for /l %%i in (1,1,45) do (
    curl.exe --noproxy "*" -fsS --max-time 3 -o NUL http://127.0.0.1:8000/admin/login 2>nul
    if not errorlevel 1 goto open
    timeout /t 2 /nobreak >nul
)
docker compose logs --tail 20 php
echo Сайт не ответил. Проверьте сообщения выше и доступность порта 8000.
goto fail

:open
echo Админ-панель доступна по адресу http://127.0.0.1:8000/admin
start "" "http://127.0.0.1:8000/admin"
popd
exit /b 0

:missing
echo Полностью распакуйте архив и запустите start.bat из папки с compose.yaml.
goto fail

:install
echo Установите Docker Desktop с Docker Compose и запустите этот файл снова.
echo https://www.docker.com/products/docker-desktop/

:fail
echo Запуск прерван. Подробности указаны выше.
pause
popd
exit /b 1
