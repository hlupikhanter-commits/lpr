<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Console\Question\Question;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
chdir(__DIR__);
require 'vendor/autoload.php';

function askLocal(string $prompt, string $default = '', bool $hidden = false): string
{
    $question = new Question($prompt, $default);
    $question->setHidden($hidden);
    $question->setTrimmable(!$hidden);
    return rtrim((new QuestionHelper)->ask(new ArgvInput, new ConsoleOutput, $question) ?? '', "\r\n");
}

function writeLocalConfig(): void
{
    echo "Включите MySQL 8 в OSPanel. Укажите имя модуля или его локальный IP.\n";
    $defaultHost = '127.0.0.1';
    foreach (['MySQL-8.4', 'MySQL-8.0'] as $module) {
        if (is_dir('C:/OSPanel/modules/'.$module) && str_starts_with(gethostbyname($module), '127.')) {
            $defaultHost = $module;
            break;
        }
    }
    $host = askLocal("Адрес MySQL [$defaultHost]: ", $defaultHost);
    if (!preg_match('/^[a-zA-Z0-9.-]+$/D', $host) || !str_starts_with(gethostbyname($host), '127.')) {
        throw new RuntimeException('Укажите локальный IP из OSPanel (127.x.x.x) или имя активного модуля MySQL.');
    }
    $port = askLocal('Порт MySQL [3306]: ', '3306');
    $user = askLocal('Логин MySQL [root]: ', 'root');
    $password = askLocal('Пароль MySQL [пустой]: ', '', true);
    if (!ctype_digit($port) || (int) $port < 1 || (int) $port > 65535) {
        throw new RuntimeException('Недопустимый порт MySQL.');
    }
    $pdo = new PDO("mysql:host={$host};port={$port};charset=utf8mb4", $user, $password);
    if (!str_starts_with($pdo->getAttribute(PDO::ATTR_SERVER_VERSION), '8.')) {
        throw new RuntimeException('Для задания выберите MySQL 8.x в настройках сервера.');
    }
    $pdo->exec('CREATE DATABASE IF NOT EXISTS admin_polls_v10 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $settings = [
        'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
        'DB_HOST' => $host,
        'DB_PORT' => $port,
        'DB_USERNAME' => $user,
        'DB_PASSWORD' => $password,
    ];
    $config = file_get_contents('.env.example');
    foreach ($settings as $key => $value) {
        $quoted = '"'.addcslashes($value, "\\\"\$").'"';
        $config = preg_replace_callback('/^'.$key.'=.*$/m', fn () => $key.'='.$quoted, $config);
    }
    $tmp = tempnam(__DIR__, 'env');
    if (file_put_contents($tmp, $config) !== strlen($config) || !rename($tmp, '.env')) {
        throw new RuntimeException('Невозможно сохранить .env. Проверьте права на папку.');
    }
}

try {
    if (!is_file('.env')) {
        writeLocalConfig();
    }
    $app = require 'bootstrap/app.php';
    $kernel = $app->make(Kernel::class);
    $kernel->bootstrap();
    if (!config('app.key')) {
        if ($kernel->call('key:generate', ['--force' => true]) !== 0) {
            throw new RuntimeException('Не удалось создать ключ приложения.');
        }
    }
    $connection = DB::connection();
    if ($connection->getDriverName() !== 'mysql' || !str_starts_with($connection->getPdo()->getAttribute(PDO::ATTR_SERVER_VERSION), '8.')) {
        throw new RuntimeException('Требуется MySQL 8.x.');
    }
    if (!Schema::hasTable('migrations') && Schema::getTableListing($connection->getDatabaseName())) {
        throw new RuntimeException('Выберите пустую базу данных в .env.');
    }
    if (Schema::hasTable('migrations') && !Schema::hasTable('polls') && DB::table('migrations')->whereNotIn('migration', array_map(fn ($file) => basename($file, '.php'), glob('database/migrations/*.php')))->exists()) {
        throw new RuntimeException('В базе есть миграции другого проекта. Проверьте .env.');
    }
    if ($kernel->call('migrate', ['--no-interaction' => true]) !== 0) {
        throw new RuntimeException($kernel->output());
    }
    if (!DB::table('users')->exists() && !DB::table('categories')->exists()) {
        if ($kernel->call('db:seed', ['--no-interaction' => true]) !== 0) {
            throw new RuntimeException($kernel->output());
        }
    }
    echo 'База готова. Опросов: '.DB::table('polls')->count().PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage().PHP_EOL);
    fwrite(STDERR, "Проверьте запуск MySQL, порт, логин и пароль. Сохранённые параметры находятся в .env.\n");
    exit(1);
}
