# PandaExpress – Courier Management System (EIS 2026/27 · G03 · M.EGI)

Group Members:
  Bárbara Fernandes Faria;
  Denise da Conceição Baptista;
  Simão Pedro Freitas Azevedo;
  José Diogo Simões Torres Cardoso de Almeida;

Sprint 2: dynamic web application with MySQL + object-oriented PHP in a 3-tier architecture.

## 1. Install (XAMPP)

1. Copy the whole project folder into `C:\xampp\htdocs\` (Windows) or `/Applications/XAMPP/htdocs/` (macOS).
2. Start **Apache** and **MySQL** in the XAMPP control panel.
3. Open phpMyAdmin (<http://localhost/phpmyadmin>) → *Importar* → choose `database/pandaexpress.sql` → *Executar*.
   This creates the `pandaexpress` database with sample data.
4. If your MySQL user is not `root` with an empty password, edit `app/config.php`.
5. Open <http://localhost/EIS_2627-G03_MEGI/public_html/> (adapt the folder name).

PHP 8.0+ with the `pdo_mysql` and `curl` extensions (both on by default in XAMPP).

## 2. Demo accounts (password for all: `panda2026`)

After signing in, every account (including the administrator) can change its own password in **Dados pessoais**.
The new password must have at least 8 characters; re-importing the sample SQL restores the demo password.

There are **two entrances**:

* `login.html` (linked as "Entrar") – clients, couriers and staff. **Admin accounts are refused here**, as decided in
  Sprint 1 ("Retirar Admin do Login"). The refusal is done in PHP (`AuthService::login`), not only in the form.
* `admin-login.html` – administrator only. It is not linked from any page; type the address directly:
  <http://localhost/EIS_2627-G03_MEGI/public_html/admin-login.html>. Non-admin accounts are refused here.
  Opening `admin.php` without an admin session also redirects to this page.

Usernames: `admin`; clients `c_<first name>`; couriers (estafetas) `e_<first name>`; staff `s_<first name>`
(first name as in "Dados pessoais", lowercase, no accents).

| Username | Name | Role | Notes |
|---|---|---|---|
| `admin` | Alexandre Pereira | Admin | only through `admin-login.html`; dashboard, pricing, CSV, staff approvals |
| `s_sofia` | Sofia Martins | Staff | courier and vehicle approvals |
| `s_tiago` | Tiago Lopes | Staff | **pending** – approve him as admin |
| `c_ana` | Ana Costa | Client | has an order on RTO hold and one waiting for payment |
| `c_bruno` | Bruno Silva | Client | |
| `c_catarina` | Catarina Rocha | Client | |
| `e_carlos` | Carlos Mendes | Courier | has an active route (van) |
| `e_diana` | Diana Ferreira | Courier | bicycle; her van has expired insurance |
| `e_eduardo` | Eduardo Sousa | Courier | truck, active route |
| `e_fabio` | Fábio Nunes | Courier | **pending** – approve him as staff |

## 3. Architecture

```
public_html/            PRESENTATION  – HTML/CSS/JS, Leaflet, fetch() to the API
  *.html / *.php        pages (the .php pages only check the session at the top)
  js/api.js             fetch helper used by every page
  js/map.js             Leaflet + OSRM multi-stop routes
  js/client.js, courier.js, staff.js, admin.js, profile.js
  api/index.php         single entry point of the REST API
  uploads/              documents and e-POD images
app/                    (blocked from the browser by app/.htaccess)
  config.php            DB, OSRM and MockGateway settings
  bootstrap.php         autoloader + session
  bll/                  BUSINESS LOGIC
    routes.php          the whole REST API in one list
    Router.php Request.php Response.php Auth.php Validator.php FileStorage.php ApiException.php
    controllers/        read the request, check the role, call a service, return JSON
    services/           business rules (pricing, payments, dispatch, pooling, RTO, ...)
  dal/                  DATA ACCESS – the only place with SQL (PDO prepared statements)
    Database.php BaseDAO.php UserDAO.php VehicleDAO.php OrderDAO.php ProductDAO.php
    RouteDAO.php PaymentDAO.php DispatchOfferDAO.php SettingsDAO.php StatsDAO.php
database/
  pandaexpress.sql      schema + sample data
  csv-examples/         files to test the CSV import
docs/                   SPRINT2_PLAN.md (design) and API.md (endpoint list)
```

One request, end to end (example "courier pools orders"):
`courier.js` → `POST api/index.php/courier/route/orders` → `Router` → `CourierController::addOrdersToRoute`
→ `RouteService::addOrders` (capacity rule) → `RouteDAO` / `OrderDAO` (SQL) → JSON back to the page.

Security: passwords stored with `password_hash()` (bcrypt) and checked with `password_verify()`;
every SQL query is a prepared statement; every controller checks the role with `Auth::requireRole()`;
every page checks the role with `Auth::requirePageRole()`; the admin can only sign in through `auth/admin-login`; uploads are type-checked and PHP cannot run in `uploads/`.

## 4. Work packages – where to look

| Feature | Main code |
|---|---|
| Public stats (home page) | `StatsService::publicStats`, `StatsDAO` |
| Pricing formula + admin rates | `PricingService`, `OsrmService`, `SettingsDAO` |
| WP1 MockGateway payment | `MockGatewayClient`, `PaymentService`, `PaymentController` (offline fallback: `MOCKGATEWAY_OFFLINE` in config) |
| WP2 route pooling + capacity + vehicle recommendation | `RouteService::addOrders`, `RouteDAO::currentLoad`, map in `js/map.js` + `js/courier.js` (recommends the smallest approved vehicle that fits the combined selected load) |
| WP3 nearest courier, 60 s offer | `DispatchService`, `DispatchOfferDAO`, polling in `js/courier.js` (offers respect the capacity left on the courier's active route; a courier is asked again after `REOFFER_SECONDS`, 300 s) |
| WP4 re-weighing / RTO | `RtoService::weigh`, `OrderDAO::putOnRtoHold`, `PaymentService::confirm` (purpose `rto`), `RouteService::complete` (status `returned`), `RouteService::removeIfOverCapacity` |
| Admin dashboard | `StatsService::adminStats`, `js/admin.js` |
| CSV import/export | `CsvService`, `CsvController` (the export uses the same format as the import: users with `password_hash`, orders one line per product grouped by `order_ref`) |

## 5. Demo script for the presentation

1. Home page: live stats (routes today, couriers, vehicles by type).
2. Login `c_ana` → *Nova encomenda* → click the map twice (origin, destination) → add a product → *Calcular preço*
   (shows the formula step by step) → *Criar encomenda e pagar* → MockGateway → approve → back with "Pagamento confirmado".
3. Log in as the nearest courier (`e_carlos`, `e_diana` or `e_eduardo`, depending on where each one is) in another browser / private window
   → the 60 s proposal appears → choose vehicle → *Aceitar*.
4. Tick the available orders → the vehicle recommendation updates for the combined weight and volume; then click *Juntar selecionadas à rota*. The list only shows orders that are not being offered to another
   courier at that moment, so it may show fewer orders than expected. To show the capacity error, use `e_diana` and her bicycle
   (15 kg / 0.08 m³) and select orders above that limit (e.g. the three seed orders 16, 17 and 18 together exceed the volume).
   When her page opens she only sees order 16, because 17 and 18 are being offered to the other couriers; they appear in
   her list after about 2 minutes, once those offers expire (60 s each).
   The map shows numbered stops and the OSRM road route.
5. *Recolhida — iniciar entrega* → type a real weight higher than declared → *Registar peso* → order goes to RTO hold.
6. As `c_ana` → *Encomendas* → reason shown → *Pagar X € e entregar* (or *Pagar X € e devolver à origem*) → the courier can continue
   → *Concluir com e-POD* (sign). With the return option the order ends as "Devolvida à origem (RTO)".
   `c_ana` already has order 21 on RTO hold (courier `e_eduardo`), so this step can be shown without weighing first.
7. Login `s_sofia` → approve `e_fabio` and his motorbike; see the expired-insurance alert.
8. Show that `admin` is refused on `login.html`, then open `admin-login.html` and log in as `admin` → KPIs and charts, change the pricing, approve `s_tiago`, export/import CSV (`database/csv-examples`).

## 6. Notes

* **MockGateway (WP1) setup** – the group's slug and API key are already in `app/config.php`, so nothing needs to be done.
  Only if the key changes or stops working (otherwise the app uses the local simulated checkout):
  1. Create a free account at <https://mockgateway.com/register> and confirm the email.
  2. In the dashboard create a gateway (Stripe template). Copy its **slug** and, in the *Integration* tab, the **API key** (`sk_test_...`).
  3. Paste them in `app/config.php` (`MOCKGATEWAY_SLUG`, `MOCKGATEWAY_KEY`).
  4. If the gateway lets you set a success/return URL in its settings, use
     `http://localhost/EIS_2627-G03_MEGI/public_html/api/index.php/payments/return` (we also send our own `return_url` with every payment).
  5. Create an order and pay. If the simulated page still appears, it now shows **why** the real gateway was not used
     (missing key, HTTP 401, SSL certificate, no connection...). The same reason is written to the Apache/PHP error log.
     - SSL certificate error on Windows: set `MOCKGATEWAY_CA_FILE` to `C:/xampp/apache/bin/curl-ca-bundle.crt`
       (or `curl.cainfo` in `php.ini`) and restart Apache.
     - "extensão cURL não está ativa": in `C:\xampp\php\php.ini` remove the `;` before `extension=curl` and restart Apache.
  The code is in `MockGatewayClient` (HTTP calls) and `PaymentService` (what happens after paying). Because each MockGateway
  template can rename the response fields, the client accepts the usual names (`payment_id`/`txn_id`/`id`,
  `payment_url`/`checkout_link`/`checkout_url`); if yours differ, add them in `MockGatewayClient::createPayment`.
* **OSRM**: the public server is used for the distance in the price (PHP) and to draw the route (JavaScript).
  Without internet the distance falls back to straight line × 1.3 and the map draws a dashed straight line.
* Dispatch expiry runs when a courier page polls (every 5 s), so no cron job is needed.
* **Business rules added in the review**:
  - an order can only be cancelled while it is waiting for payment (no cancel after paying);
  - a courier can only release an order before pickup (status `initiated`);
  - after an RTO payment, if the route no longer fits the vehicle, the order is removed from the route and offered again;
  - rejected or pending accounts lose access immediately, even with an open session;
  - the e-POD photo must be an image; vehicle documents cannot have an expiry date in the past.
