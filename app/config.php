<?php
/**
 * Application settings. Change the database values to match your XAMPP install.
 */

// --- Database (XAMPP default: user "root", empty password) ---
define('DB_HOST', '127.0.0.1');
define('DB_NAME', 'pandaexpress');
define('DB_USER', 'root');
define('DB_PASS', '');

// --- OSRM routing server (used for distance in the pricing formula) ---
define('OSRM_URL', 'https://router.project-osrm.org');

// --- MockGateway (WP1) ---
// 1. Create a free account at https://mockgateway.com/register and confirm the email.
// 2. Create a gateway (Stripe template). On the gateway page copy the SLUG and,
//    in the "Integration" tab, the API KEY (starts with sk_test_).
// 3. Paste both below.
define('MOCKGATEWAY_BASE', 'https://mockgateway.com/api/base');
define('MOCKGATEWAY_SLUG', 'pandaexpress-5q6c0xtv');
define('MOCKGATEWAY_KEY', 'sk_test_aqtQwyH6BB2Wzwrj1VY0fsbpao0PtXFd');
// Only if PHP gives an SSL certificate error: full path to a CA file, e.g. 'C:/xampp/apache/bin/curl-ca-bundle.crt'
define('MOCKGATEWAY_CA_FILE', '');
// true = always use our local simulated checkout page (e.g. no internet during the presentation).
// When false and MockGateway fails, the simulated page is used too and it shows the reason.
define('MOCKGATEWAY_OFFLINE', false);

// --- Dispatch (WP3) ---
define('OFFER_SECONDS', 60);
// If every eligible courier declined/ignored an order, offer it to them again after this time.
define('REOFFER_SECONDS', 300);
// Default courier position when he has not delivered anything yet (FEUP).
define('DEFAULT_LAT', 41.1778);
define('DEFAULT_LONG', -8.5980);

// Folder where uploaded documents and e-POD images are saved.
define('UPLOAD_DIR', __DIR__ . '/../public_html/uploads');
