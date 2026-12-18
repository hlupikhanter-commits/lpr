<?php

use Symfony\Component\Process\Process;

require __DIR__.'/vendor/autoload.php';

$origin = 'http://127.0.0.1:8010';
$public = new Process(
    [PHP_BINARY, '-S', '127.0.0.1:8010', __DIR__.'/survey-router.php'],
    __DIR__.'/public',
    ['SESSION_COOKIE' => 'poll_participant', 'APP_DEBUG' => 'false']
);
$admin = new Process(
    [PHP_BINARY, '-S', '127.0.0.1:8000', __DIR__.'/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'],
    __DIR__.'/public',
    ['POLL_PUBLIC_URL' => $origin]
);

$servers = [$public, $admin];
register_shutdown_function(function () use ($servers) {
    foreach ($servers as $server) {
        if ($server->isRunning()) {
            $server->stop(1);
        }
    }
});

foreach ($servers as $server) {
    $server->setTimeout(null);
    $server->disableOutput();
    $server->start();
}

echo "Админ-панель: http://127.0.0.1:8000/admin\nСайт для участников: $origin/\n";
echo "Оставьте это окно открытым. Для остановки нажмите Ctrl+C.\n";
while ($public->isRunning() && $admin->isRunning()) {
    usleep(250000);
}

$port = $public->isRunning() ? 8000 : 8010;
fwrite(STDERR, "Сервер на порту $port остановился. Закройте предыдущий запуск и проверьте доступность порта.\n");
exit(1);
