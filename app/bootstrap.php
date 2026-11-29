<?php
/**
 * Loaded at the start of every request (API and protected pages).
 * - loads the configuration
 * - registers an autoloader so "new OrderService()" finds bll/services/OrderService.php
 * - starts the PHP session (login state)
 */
require_once __DIR__ . '/config.php';

spl_autoload_register(function (string $className): void {
    $folders = ['dal', 'bll', 'bll/services', 'bll/controllers'];
    foreach ($folders as $folder) {
        $file = __DIR__ . '/' . $folder . '/' . $className . '.php';
        if (is_file($file)) {
            require_once $file;
            return;
        }
    }
});

date_default_timezone_set('Europe/Lisbon');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
