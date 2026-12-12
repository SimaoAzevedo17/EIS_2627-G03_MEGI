# REST API (all under `public_html/api/index.php/`)

Requests and responses are JSON, except file uploads (multipart/form-data) and the CSV export.
Errors: `{ "error": "message" }` with HTTP 401 (not logged in), 403 (wrong role), 404, 409 (conflict), 410 (offer expired), 422 (invalid data).

| Method | Path | Role | Body / query | What it does |
|---|---|---|---|---|
| POST | auth/login | – | username, password | clients, couriers, staff: starts the session; admin accounts are refused |
| POST | auth/admin-login | – | username, password | administrator only (used by admin-login.html) |
| POST | auth/register | – | form: username, password, email, name, phone, nif, role, driving_license, citizen_card (+ citizen_card_number, citizen_card_expiry, driving_license_number for couriers) | creates an account |
| POST | auth/logout | any | – | ends the session |
| GET | auth/me | any | – | own data |
| PUT | auth/password | any | current_password, new_password (min. 8 characters), confirm_password | changes own password after verifying the current one |
| PUT | profile | any | name, email, phone, nif | edits own data |
| GET | stats/public | – | – | routes today, couriers, vehicles by type |
| GET | stats/admin | admin | – | dashboard numbers |
| GET | pricing | – | – | current rates |
| PUT | pricing | admin | base_fee, rate_km, rate_kg | changes the rates |
| POST | pricing/quote | client | same as POST orders | price preview |
| GET | product-categories | – | – | list of product categories (combo box) |
| GET | orders | client | – | own orders |
| POST | orders | client | origin_lat, origin_long, dest_lat, dest_long, products[] | creates an order (awaiting_payment) |
| GET | orders/{id} | owner/courier/staff/admin | – | one order |
| POST | orders/{id}/cancel | client | – | cancels only before payment (`awaiting_payment`) |
| POST | orders/{id}/pay | client | – | WP1: returns checkout_url |
| POST | orders/{id}/pay-rto | client | outcome (`deliver` \| `return`) | WP4: returns checkout_url for the difference; after payment the order is delivered or returned to origin |
| GET | payments/{id}/return | client | gateway query | confirms the payment and redirects to client.php |
| GET | payments/return | client | ?status=…&id=<MockGateway id> | same, when the gateway only sends its own id |
| GET | payments/{id}/simulate | client | – | offline checkout page |
| GET | courier/available-orders | courier | – | paid orders not on a route |
| GET | courier/route | courier | – | active route, stops and usable vehicles |
| POST | courier/route/orders | courier | vehicle_id, order_ids[] | WP2: pool orders (capacity check) |
| GET | courier/history | courier | – | completed deliveries |
| POST | orders/{id}/start | courier | – | Initiated → In Progress |
| POST | orders/{id}/release | courier | – | back to the available list (attempt + 1), only before pickup (`initiated`) |
| POST | orders/{id}/weigh | courier | real_weight_kg | WP4 re-weighing |
| POST | orders/{id}/complete | courier | form: signature (data URL) and/or photo | e-POD → Completed |
| GET | offers/current | courier | – | WP3: open proposal (also expires old ones) |
| POST | offers/{id}/accept | courier | vehicle_id | WP3: accept |
| POST | offers/{id}/decline | courier | – | WP3: decline → next courier |
| GET | vehicle-types | – | – | types and capacities |
| GET | vehicles | courier/staff/admin | – | own vehicles (courier) or all |
| POST | vehicles | courier | form: license_plate, vehicle_type_id, model, dates, insurance_doc, inspection_doc | new vehicle (pending) |
| POST | vehicles/{id}/documents | courier | form: dates + new docs | back to pending |
| DELETE | vehicles/{id} | courier | – | removes the vehicle (hidden if old routes use it) |
| POST | vehicles/{id}/review | staff/admin | decision = approved/rejected | approval |
| GET | vehicles/alerts | staff/admin | – | expired / expiring documents |
| GET | users | staff/admin | role, status | accounts to review |
| POST | users/{id}/review | staff (couriers) / admin (staff) | decision = active/rejected | approval |
| GET | csv/export | admin | entity = users/staff/vehicles/orders | CSV download in the same format as the import (users: `password_hash`; orders: one line per product, `order_ref`) |
| POST | csv/import | admin | form: entity, file | CSV import |
