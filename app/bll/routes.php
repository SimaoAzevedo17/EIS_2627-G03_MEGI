<?php
/**
 * BLL - The full REST API in one list.
 * URL format: api/index.php/<path>   e.g.  POST api/index.php/orders/12/pay
 */
$router = new Router();

// Authentication and own profile
$router->add('POST', 'auth/login',    'AuthController', 'login');       // clients, couriers, staff
$router->add('POST', 'auth/admin-login', 'AuthController', 'adminLogin'); // administrator only
$router->add('POST', 'auth/register', 'AuthController', 'register');
$router->add('POST', 'auth/logout',   'AuthController', 'logout');
$router->add('GET',  'auth/me',       'AuthController', 'me');
$router->add('PUT',  'auth/password', 'AuthController', 'changePassword');
$router->add('PUT',  'profile',       'AuthController', 'updateProfile');

// Public data and dashboards
$router->add('GET', 'stats/public', 'StatsController', 'publicStats');
$router->add('GET', 'stats/admin',  'StatsController', 'adminStats');

// Pricing (section 5 of the spec)
$router->add('GET',  'pricing',       'PricingController', 'show');
$router->add('PUT',  'pricing',       'PricingController', 'update');
$router->add('POST', 'pricing/quote', 'PricingController', 'quote');

// Client orders + payments (WP1, WP4)
$router->add('GET',  'product-categories', 'OrderController', 'categories');
$router->add('GET',  'orders',             'OrderController', 'listMine');
$router->add('POST', 'orders',             'OrderController', 'create');
$router->add('GET',  'orders/{id}',        'OrderController', 'show');
$router->add('POST', 'orders/{id}/cancel', 'OrderController', 'cancelByClient');
$router->add('POST', 'orders/{id}/pay',    'PaymentController', 'payOrder');
$router->add('POST', 'orders/{id}/pay-rto','PaymentController', 'payRto');
$router->add('GET',  'payments/{id}/return',   'PaymentController', 'gatewayReturn');
$router->add('GET',  'payments/return',        'PaymentController', 'gatewayReturnByRef');
$router->add('GET',  'payments/{id}/simulate', 'PaymentController', 'simulatedCheckout');

// Courier work (WP2, WP3, WP4)
$router->add('GET',  'courier/available-orders', 'CourierController', 'availableOrders');
$router->add('GET',  'courier/route',            'CourierController', 'activeRoute');
$router->add('POST', 'courier/route/orders',     'CourierController', 'addOrdersToRoute');
$router->add('GET',  'courier/history',          'CourierController', 'history');
$router->add('POST', 'orders/{id}/start',        'CourierController', 'startDelivery');
$router->add('POST', 'orders/{id}/release',      'CourierController', 'releaseOrder');
$router->add('POST', 'orders/{id}/weigh',        'CourierController', 'weigh');
$router->add('POST', 'orders/{id}/complete',     'CourierController', 'complete');
$router->add('GET',  'offers/current',           'DispatchController', 'current');
$router->add('POST', 'offers/{id}/accept',       'DispatchController', 'accept');
$router->add('POST', 'offers/{id}/decline',      'DispatchController', 'decline');

// Vehicles
$router->add('GET',  'vehicle-types',          'VehicleController', 'types');
$router->add('GET',  'vehicles',               'VehicleController', 'index');
$router->add('POST', 'vehicles',               'VehicleController', 'create');
$router->add('POST', 'vehicles/{id}/documents','VehicleController', 'updateDocuments');
$router->add('DELETE', 'vehicles/{id}',        'VehicleController', 'remove');
$router->add('POST', 'vehicles/{id}/review',   'VehicleController', 'review');
$router->add('GET',  'vehicles/alerts',        'VehicleController', 'alerts');

// Account approvals (staff approves couriers, admin approves staff)
$router->add('GET',  'users',              'UserController', 'index');
$router->add('POST', 'users/{id}/review',  'UserController', 'review');

// CSV import / export (admin)
$router->add('GET',  'csv/export', 'CsvController', 'export');
$router->add('POST', 'csv/import', 'CsvController', 'import');

return $router;
