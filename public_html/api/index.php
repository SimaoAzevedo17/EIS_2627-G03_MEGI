<?php
/**
 * The single entry point of the REST API.
 * Example: fetch('api/index.php/orders')  ->  PATH_INFO = "/orders"
 */
require __DIR__ . '/../../app/bootstrap.php';

$router = require __DIR__ . '/../../app/bll/routes.php';
$router->dispatch($_SERVER['REQUEST_METHOD'], $_SERVER['PATH_INFO'] ?? '');
