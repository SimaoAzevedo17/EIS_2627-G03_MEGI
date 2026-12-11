# PandaExpress – Sprint 2 backend plan (G03, M.EGI)

Target stack: XAMPP (Apache + PHP 8 + MySQL/MariaDB + phpMyAdmin), plain OOP PHP, PDO, no frameworks, no Composer.
Team size: README lists 4 members, so **WP5 (delivery code) is out of scope**. WP1–WP4 are mandatory.

## 1. What Sprint 1 gives us

* 7 static pages (`index`, `login`, `client`, `courier`, `staff`, `admin`, `team`) with a solid CSS design and Portuguese UI.
* All data lives in `localStorage` (`order-workflow.js`, `vehicle-workflow.js`, `profile.js`). Staff/admin tables and KPIs are hard‑coded HTML.
* Login has a "role" dropdown and opens a demo page; no real auth.
* Leaflet maps show one marker; no OSRM yet.

Sprint 2 keeps the look and the forms, and replaces every `localStorage` call with a `fetch()` to our PHP REST API.

## 2. Architecture (3 tiers)

| Tier | Where | What it does |
|---|---|---|
| Presentation | `public_html/*.php` pages + `public_html/js/*.js` | HTML/CSS, Leaflet, OSRM drawing, `fetch()` to the API. The `.php` page only adds a session/role guard on top, the rest is the Sprint 1 HTML. |
| BLL | `app/bll/` | `Router` (REST routing), one Controller per resource (reads JSON, checks role, returns JSON), one Service per business area (pricing, dispatch, pooling, RTO, payments…). All rules live here. |
| DAL | `app/dal/` | `Database` (single PDO connection) + one DAO per table group. **Only** place with SQL, always prepared statements. |

Rule of thumb for the oral: *Controller → Service → DAO*. A controller never writes SQL; a DAO never decides business rules.

## 3. Folder structure

```
EIS_2627-G03_MEGI/
├── database/
│   └── pandaexpress.sql          schema + sample data (import in phpMyAdmin)
├── app/                          (not web-accessible: .htaccess "Require all denied")
│   ├── config.php                DB credentials, OSRM URL, MockGateway key
│   ├── bootstrap.php             autoload + session_start + error handling
│   ├── dal/
│   │   ├── Database.php
│   │   ├── UserDAO.php  VehicleDAO.php  OrderDAO.php  ProductDAO.php
│   │   ├── RouteDAO.php  PaymentDAO.php  DispatchOfferDAO.php
│   │   └── SettingsDAO.php  StatsDAO.php
│   └── bll/
│       ├── Router.php  Request.php  Response.php  Auth.php
│       ├── services/  AuthService  PricingService  OsrmService  OrderService
│       │              PaymentService (MockGateway)  DispatchService  RouteService
│       │              VehicleService  StatsService  CsvService
│       └── controllers/  AuthController  OrderController  PaymentController ...
├── public_html/                  (web root)
│   ├── api/index.php             the only API entry point  -> Router
│   ├── index.html login.html team.html  client.php courier.php staff.php admin.php
│   ├── style.css   js/api.js js/map.js js/client.js js/courier.js js/staff.js js/admin.js js/profile.js
│   └── uploads/                  vehicle docs, e-POD photos (no PHP execution)
└── docs/SPRINT2_PLAN.md, API.md
```

API URLs use PATH_INFO so they work on a stock XAMPP without mod_rewrite:
`GET /public_html/api/index.php/orders`, `POST .../orders/12/pay`, `PUT .../settings/pricing`.

## 4. Database schema (MySQL, InnoDB, utf8mb4)

```
vehicle_type   (id PK, type_name UNIQUE, max_weight_kg, max_volume_m3)            -- Bike, Moto, Van, Truck
user           (id PK, username UNIQUE, password_hash, email UNIQUE, name, phone, nif,
                role ENUM(client,courier,staff,admin),
                account_status ENUM(pending,active,rejected), driving_license_doc, citizen_card_doc,
                citizen_card_number, citizen_card_expiry, driving_license_number,
                created_at)
vehicle        (id PK, courier_id FK user, vehicle_type_id FK, license_plate UNIQUE, model,
                insurance_expiry_date, inspection_expiry_date, insurance_doc, inspection_doc,
                approval_status ENUM(pending,approved,rejected), created_at)
route          (id PK, courier_id FK user, vehicle_id FK vehicle,
                status ENUM(active,completed,cancelled), created_at, completed_at)
orders         (id PK, client_id FK user, route_id FK route NULL,
                origin_lat, origin_long, dest_lat, dest_long, distance_km,
                total_weight_kg, total_volume_m3, real_weight_kg NULL,
                price, rto_new_price NULL, rto_amount_due NULL, rto_reason NULL, rto_outcome ENUM(deliver,return) NULL,
                status ENUM(awaiting_payment,pending,initiated,in_progress,rto_hold,completed,returned,cancelled),
                attempt, epod_signature NULL, epod_photo NULL,
                created_at, paid_at, initiated_at, completed_at)
product        (id PK, order_id FK orders, description, category, weight_kg, volume_m3, quantity, created_at)
payment        (id PK, order_id FK, purpose ENUM(order,rto), amount, gateway_ref, status ENUM(created,paid,failed), created_at, paid_at)
dispatch_offer (id PK, order_id FK, courier_id FK user, offered_at, expires_at,
                status ENUM(offered,accepted,declined,expired))
pricing_setting(id PK =1, base_fee, rate_km, rate_kg, updated_at, updated_by FK user)
```

Key relationships: user 1:N vehicle, vehicle_type 1:N vehicle, user(client) 1:N orders, orders 1:N product, **route 1:N orders** (WP2 pooling), orders 1:N payment, orders 1:N dispatch_offer.
`orders` is plural because `ORDER` is a reserved SQL word. Vehicle capacity comes from `vehicle_type` as the spec asks (the Sprint 1 per-vehicle max fields are removed from the form).

Sample data: 1 admin, 2 staff (1 pending), 3 clients, 4 couriers (1 pending), 6 vehicles of all types (one with expired insurance for the staff alert), ~20 orders across every status and the last 6 months (so the revenue-by-month chart has data). Every demo password is documented in the README.

## 5. Order lifecycle

```
awaiting_payment --pay OK--> pending --courier accepts offer / picks it--> initiated --> in_progress --> completed (+ e-POD)
                                 ^                                         |  re-weigh > declared        |
                                 +------------- cancel (attempt+1) -------+  v                           |
                                                                       rto_hold --client pays--> back to previous status
```

## 6. How each work package is implemented

**Auth & roles.** Register client/courier/staff (admin only via SQL seed). `password_hash()` / `password_verify()` (bcrypt). Clients are active at once, couriers need staff approval, staff need admin approval. `$_SESSION['user']` holds id+role; `Auth::requireRole('courier')` in every controller method and every page guard. Login form loses the role dropdown (role comes from the DB).

**Public stats (home page).** `GET /stats/public` → routes created today, number of active couriers, vehicles per type. No login needed.

**Pricing (§5).** `PricingService::quote(distanceKm, weightKg, volumeM3)` = `base_fee + km*rate_km + max(weight, volume*200)*rate_kg`, rates read from `pricing_setting`. Distance from `OsrmService` (PHP calls `router.project-osrm.org`; falls back to Haversine if offline so demos never break). Admin edits the three rates in the admin page. Client sees the quote before paying.

**WP1 MockGateway.** After the order is saved (`awaiting_payment`), "Pagar" calls `POST /orders/{id}/pay`. `PaymentService` creates a payment intent at `https://mockgateway.com/api/base/stripe-demo/v1/payment_intents` (amount in cents, EUR, `return_url` = our `payment-return.php`) and the browser is redirected to the MockGateway checkout. MockGateway redirects to `api/index.php/payments/{id}/return`; we verify the intent with the gateway, mark the payment `paid`, set the order to `pending` and trigger dispatch. A `MOCKGATEWAY_OFFLINE` flag in `config.php` switches to a local simulated checkout page so the demo still works without internet. Every courier query filters `status <> 'awaiting_payment'`, which is how "couriers only see paid orders" is enforced in SQL.

**WP3 Dispatch.** When an order becomes `pending`, `DispatchService::dispatch(orderId)` picks the nearest eligible courier: active account, has an approved vehicle whose type fits the order, no open offer. Courier location = destination of their last completed order (default: FEUP). Distance by Haversine in PHP. An offer row is inserted with `expires_at = NOW() + 60s`. The courier page polls `GET /offers/current` every 5 s and shows a countdown with Accept/Decline. On decline or expiry the next nearest courier (excluding previous ones) gets it. Expiry is handled lazily on each poll, so no cron job is needed. If nobody accepts, the order stays in the public "available" list for pooling.

**WP2 Route pooling.** Courier picks an approved vehicle and ticks several available orders → `POST /routes {vehicle_id, order_ids[]}`. `RouteService` runs inside a transaction with `SELECT … FOR UPDATE`, sums weight and volume of the selected orders (plus any orders already on the courier's active route) and rejects if they exceed `vehicle_type.max_weight_kg / max_volume_m3`. Accepting a dispatch offer uses the same method. The map calls OSRM with all stops (pickups in order, then drop-offs, nearest-neighbour ordering) and draws the polyline plus numbered markers.

**WP4 Re-weighing / RTO.** While `initiated` or `in_progress`, the courier can submit real weight (`POST /orders/{id}/weigh`). If it exceeds the declared weight the service recomputes the price; `rto_amount_due = (new price − price paid) + distance_km × rate_km` (the distance adjustment from the spec), status → `rto_hold` with a reason text. The courier sees "parar entrega", the client sees the explanation and pays with the WP1 payment flow (`purpose = rto`), choosing "entregar" or "devolver à origem" (spec: *"completed or returned"*). When paid, the order goes back to its previous status and `price` becomes the recalculated freight price (the distance adjustment stays only in the payment). The courier then finishes with the e-POD: status `completed`, or `returned` if the client chose the return. Re-weighing compares with the last measured weight, so the same parcel is not held twice for the same weight, and the distance adjustment (RTO) is charged only on the first hold; the weigh form is hidden once the parcel is weighed.

**Admin dashboard.** `GET /stats/admin` returns orders by status, active couriers, vehicles by type, revenue by month, average delivery time (created→completed), RTO rate. Rendered into the existing KPI cards and charts. Admin also approves staff and edits pricing.

**Staff.** Approve/reject couriers and vehicles; alerts list vehicles whose insurance/inspection is expired or expires within 30 days, and vehicles whose documents were re-uploaded (status back to `pending`).

**CSV.** Admin: `GET /csv/export?entity=users|vehicles|orders|staff` (download) and `POST /csv/import` (upload). Import validates each row, hashes passwords, runs inside one transaction and reports row errors.

## 7. Order of work (≈2 weeks to Dec 13)

1. SQL schema + seed data (import in phpMyAdmin, check the ER matches Sprint 1).
2. Core: `config`, `Database`, `Router`, `Request/Response`, `Auth` + login/register/logout + page guards.
3. Client orders + pricing + OSRM distance; client page reads/writes through the API.
4. WP1 payments (MockGateway + offline fallback).
5. Courier vehicles + staff approvals + admin staff approvals.
6. WP3 dispatch offers with 60 s countdown.
7. WP2 pooling + multi-stop OSRM map + status transitions + e-POD upload.
8. WP4 re-weighing/RTO.
9. Admin dashboard stats, pricing editor, public stats, CSV import/export.
10. README (install steps, demo accounts, API list) and a demo script for the oral.

Suggested split for 4 people so each can defend their part: (A) auth, users, staff/admin approvals, CSV; (B) orders, pricing, WP1 payments; (C) vehicles, WP2 pooling + map; (D) WP3 dispatch, WP4 RTO, dashboards. Everybody should read `Database.php`, `Router.php` and one DAO end to end.
