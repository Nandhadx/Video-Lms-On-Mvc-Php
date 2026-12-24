<?php
declare(strict_types=1);

define('ROOT_PATH', dirname(__DIR__));
define('BASE_PATH', rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/'));

spl_autoload_register(function (string $class): void {
    $map = ['App\\' => ROOT_PATH . '/app/', 'Core\\' => ROOT_PATH . '/core/'];
    foreach ($map as $prefix => $dir) {
        if (str_starts_with($class, $prefix)) {
            $file = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) { require $file; }
            return;
        }
    }
});

Core\Environment::load(ROOT_PATH . '/.env');
require ROOT_PATH . '/app/Helpers/helpers.php';

$cfg = config('app');
error_reporting(E_ALL);
ini_set('display_errors', $cfg['debug'] ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', ROOT_PATH . '/storage/logs/php-error.log');

Core\Session::start();
