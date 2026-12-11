-- =====================================================================
-- PandaExpress - Courier Management System (EIS 2026/27, G03 M.EGI)
-- Physical schema + sample data. Import in phpMyAdmin (tab "Importar").
-- All demo accounts use the password:  panda2026
-- Usernames: admin, clients c_<first name>, couriers e_<first name>, staff s_<first name>
-- =====================================================================

SET NAMES utf8mb4;

DROP DATABASE IF EXISTS pandaexpress;
CREATE DATABASE pandaexpress CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE pandaexpress;

-- ---------------------------------------------------------------------
-- Vehicle categories. Capacity limits used by route pooling (WP2).
-- ---------------------------------------------------------------------
CREATE TABLE vehicle_type (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    type_name      VARCHAR(30)   NOT NULL UNIQUE,
    max_weight_kg  DECIMAL(8,2)  NOT NULL,
    max_volume_m3  DECIMAL(8,3)  NOT NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- One table for every person in the system (client, courier, staff, admin).
-- account_status: couriers wait for staff approval, staff for admin approval.
-- ---------------------------------------------------------------------
CREATE TABLE user (
    id                  INT AUTO_INCREMENT PRIMARY KEY,
    username            VARCHAR(50)  NOT NULL UNIQUE,
    password_hash       VARCHAR(255) NOT NULL,
    email               VARCHAR(120) NOT NULL UNIQUE,
    name                VARCHAR(120) NOT NULL,
    phone               CHAR(9)      NOT NULL,
    nif                 CHAR(9)      NOT NULL,
    role                ENUM('client','courier','staff','admin') NOT NULL,
    account_status      ENUM('pending','active','rejected') NOT NULL DEFAULT 'pending',
    driving_license_doc    VARCHAR(255) NULL,  -- couriers only: uploaded driving licence file
    citizen_card_doc       VARCHAR(255) NULL,  -- couriers only: uploaded Cartão de Cidadão file
    citizen_card_number    VARCHAR(20) NULL,   -- couriers only: Cartão de Cidadão number
    citizen_card_expiry    DATE NULL,          -- couriers only: Cartão de Cidadão expiry date
    driving_license_number VARCHAR(20) NULL,   -- couriers only: carta de condução number
    created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Vehicles registered by couriers and approved by staff.
-- ---------------------------------------------------------------------
CREATE TABLE vehicle (
    id                     INT AUTO_INCREMENT PRIMARY KEY,
    courier_id             INT NOT NULL,
    vehicle_type_id        INT NOT NULL,
    license_plate          VARCHAR(20)  NOT NULL UNIQUE,
    model                  VARCHAR(80)  NOT NULL,
    insurance_expiry_date  DATE NOT NULL,
    inspection_expiry_date DATE NOT NULL,
    insurance_doc          VARCHAR(255) NULL,
    inspection_doc         VARCHAR(255) NULL,
    approval_status        ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    removed_at             DATETIME NULL,      -- removed by the courier but kept because old routes use it
    created_at             DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_vehicle_courier FOREIGN KEY (courier_id)      REFERENCES user(id),
    CONSTRAINT fk_vehicle_type    FOREIGN KEY (vehicle_type_id) REFERENCES vehicle_type(id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- A route is one trip of one courier with one vehicle. It groups 1..N orders (WP2).
-- ---------------------------------------------------------------------
CREATE TABLE route (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    courier_id    INT NOT NULL,
    vehicle_id    INT NOT NULL,
    status        ENUM('active','completed','cancelled') NOT NULL DEFAULT 'active',
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    completed_at  DATETIME NULL,
    CONSTRAINT fk_route_courier FOREIGN KEY (courier_id) REFERENCES user(id),
    CONSTRAINT fk_route_vehicle FOREIGN KEY (vehicle_id) REFERENCES vehicle(id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Orders ("orders" because ORDER is a reserved SQL word).
-- Status flow: awaiting_payment -> pending -> initiated -> in_progress -> completed
--              cancelled by courier: back to pending (attempt + 1)
--              re-weighing (WP4):   initiated/in_progress -> rto_hold -> back after payment
-- ---------------------------------------------------------------------
CREATE TABLE orders (
    id                INT AUTO_INCREMENT PRIMARY KEY,
    client_id         INT NOT NULL,
    route_id          INT NULL,
    origin_lat        DECIMAL(9,6) NOT NULL,
    origin_long       DECIMAL(9,6) NOT NULL,
    dest_lat          DECIMAL(9,6) NOT NULL,
    dest_long         DECIMAL(9,6) NOT NULL,
    distance_km       DECIMAL(8,2) NOT NULL,
    total_weight_kg   DECIMAL(8,2) NOT NULL,
    total_volume_m3   DECIMAL(8,3) NOT NULL,
    real_weight_kg    DECIMAL(8,2) NULL,
    price             DECIMAL(10,2) NOT NULL,
    rto_new_price     DECIMAL(10,2) NULL,                  -- WP4: freight price recalculated with the real weight
    rto_amount_due    DECIMAL(10,2) NULL,
    rto_reason        VARCHAR(500) NULL,
    rto_outcome       ENUM('deliver','return') NULL,        -- WP4: client's choice when paying the RTO
    status            ENUM('awaiting_payment','pending','initiated','in_progress','rto_hold','completed','returned','cancelled')
                      NOT NULL DEFAULT 'awaiting_payment',
    status_before_rto ENUM('initiated','in_progress') NULL,
    attempt           INT NOT NULL DEFAULT 0,
    epod_signature    VARCHAR(255) NULL,
    epod_photo        VARCHAR(255) NULL,
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    paid_at           DATETIME NULL,
    initiated_at      DATETIME NULL,
    completed_at      DATETIME NULL,
    CONSTRAINT fk_orders_client FOREIGN KEY (client_id) REFERENCES user(id),
    CONSTRAINT fk_orders_route  FOREIGN KEY (route_id)  REFERENCES route(id),
    INDEX idx_orders_status (status)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Products inside an order (1 order : N products).
-- ---------------------------------------------------------------------
CREATE TABLE product (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    order_id     INT NOT NULL,
    description  VARCHAR(120) NOT NULL,
    category     VARCHAR(60)  NOT NULL,
    weight_kg    DECIMAL(8,2) NOT NULL,
    volume_m3    DECIMAL(8,3) NOT NULL,
    quantity     INT NOT NULL DEFAULT 1,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_product_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Payments made through MockGateway (WP1). purpose 'rto' = re-weighing difference (WP4).
-- ---------------------------------------------------------------------
CREATE TABLE payment (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    order_id     INT NOT NULL,
    purpose      ENUM('order','rto') NOT NULL,
    amount       DECIMAL(10,2) NOT NULL,
    gateway_ref  VARCHAR(100) NULL,
    status       ENUM('created','paid','failed','rejected') NOT NULL DEFAULT 'created', -- rejected = paid but not applied (order already paid/cancelled)
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    paid_at      DATETIME NULL,
    CONSTRAINT fk_payment_order FOREIGN KEY (order_id) REFERENCES orders(id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Delivery proposals sent to the nearest courier with a 60 s window (WP3).
-- ---------------------------------------------------------------------
CREATE TABLE dispatch_offer (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    order_id    INT NOT NULL,
    courier_id  INT NOT NULL,
    offered_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at  DATETIME NOT NULL,
    status      ENUM('offered','accepted','declined','expired') NOT NULL DEFAULT 'offered',
    CONSTRAINT fk_offer_order   FOREIGN KEY (order_id)   REFERENCES orders(id),
    CONSTRAINT fk_offer_courier FOREIGN KEY (courier_id) REFERENCES user(id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Pricing parameters edited by the admin (single row, id = 1).
-- Price = base_fee + distance_km * rate_km + MAX(weight, volume * 200) * rate_kg
-- ---------------------------------------------------------------------
CREATE TABLE pricing_setting (
    id          INT PRIMARY KEY,
    base_fee    DECIMAL(8,2) NOT NULL,
    rate_km     DECIMAL(8,2) NOT NULL,
    rate_kg     DECIMAL(8,2) NOT NULL,
    updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    updated_by  INT NULL,
    CONSTRAINT fk_pricing_user FOREIGN KEY (updated_by) REFERENCES user(id)
) ENGINE=InnoDB;

-- =====================================================================
-- SAMPLE DATA
-- =====================================================================

INSERT INTO vehicle_type (id, type_name, max_weight_kg, max_volume_m3) VALUES
(1, 'Bicicleta',  15,   0.080),
(2, 'Motociclo',  30,   0.150),
(3, 'Carrinha',   1000, 8.000),
(4, 'Camião',     5000, 30.000);

INSERT INTO user (id, username, password_hash, email, name, phone, nif, role, account_status, citizen_card_number, citizen_card_expiry, driving_license_number, created_at) VALUES
(1,  'admin',    '$2y$10$GRpSuusOim6P5NQKQlLdnOADvGenech5l6USBfW0eftdZt17uNxce', 'admin@pandaexpress.pt',    'Alexandre Pereira',  '220000000', '500000001', 'admin',   'active',  NULL, NULL, NULL, DATE_SUB(NOW(), INTERVAL 200 DAY)),
(2,  's_sofia',    '$2y$10$GRpSuusOim6P5NQKQlLdnOADvGenech5l6USBfW0eftdZt17uNxce', 'staff@pandaexpress.pt',    'Sofia Martins',      '910000002', '200000002', 'staff',   'active',  NULL, NULL, NULL, DATE_SUB(NOW(), INTERVAL 190 DAY)),
(3,  's_tiago',    '$2y$10$GRpSuusOim6P5NQKQlLdnOADvGenech5l6USBfW0eftdZt17uNxce', 'tiago@pandaexpress.pt',    'Tiago Lopes',        '910000003', '200000003', 'staff',   'pending', NULL, NULL, NULL, DATE_SUB(NOW(), INTERVAL 2 DAY)),
(4,  'c_ana',  '$2y$10$GRpSuusOim6P5NQKQlLdnOADvGenech5l6USBfW0eftdZt17uNxce', 'ana.costa@example.pt',     'Ana Costa',          '920000004', '200000004', 'client',  'active',  NULL, NULL, NULL, DATE_SUB(NOW(), INTERVAL 180 DAY)),
(5,  'c_bruno',    '$2y$10$GRpSuusOim6P5NQKQlLdnOADvGenech5l6USBfW0eftdZt17uNxce', 'bruno.silva@example.pt',   'Bruno Silva',        '920000005', '200000005', 'client',  'active',  NULL, NULL, NULL, DATE_SUB(NOW(), INTERVAL 170 DAY)),
(6,  'c_catarina', '$2y$10$GRpSuusOim6P5NQKQlLdnOADvGenech5l6USBfW0eftdZt17uNxce', 'catarina.r@example.pt',    'Catarina Rocha',     '920000006', '200000006', 'client',  'active',  NULL, NULL, NULL, DATE_SUB(NOW(), INTERVAL 150 DAY)),
(7,  'e_carlos',  '$2y$10$GRpSuusOim6P5NQKQlLdnOADvGenech5l6USBfW0eftdZt17uNxce', 'carlos.m@pandaexpress.pt', 'Carlos Mendes',      '930000007', '200000007', 'courier', 'active',  '12345678 9 ZZ1', DATE_ADD(CURDATE(), INTERVAL 900 DAY), 'P-1234567 8', DATE_SUB(NOW(), INTERVAL 185 DAY)),
(8,  'e_diana',    '$2y$10$GRpSuusOim6P5NQKQlLdnOADvGenech5l6USBfW0eftdZt17uNxce', 'diana.f@pandaexpress.pt',  'Diana Ferreira',     '930000008', '200000008', 'courier', 'active',  '23456789 0 ZY2', DATE_ADD(CURDATE(), INTERVAL 1500 DAY), 'P-2345678 9', DATE_SUB(NOW(), INTERVAL 175 DAY)),
(9,  'e_eduardo',  '$2y$10$GRpSuusOim6P5NQKQlLdnOADvGenech5l6USBfW0eftdZt17uNxce', 'eduardo.s@pandaexpress.pt','Eduardo Sousa',      '930000009', '200000009', 'courier', 'active',  '34567890 1 ZX3', DATE_ADD(CURDATE(), INTERVAL 40 DAY), 'P-3456789 0', DATE_SUB(NOW(), INTERVAL 130 DAY)),
(10, 'e_fabio',    '$2y$10$GRpSuusOim6P5NQKQlLdnOADvGenech5l6USBfW0eftdZt17uNxce', 'fabio.n@pandaexpress.pt',  'Fábio Nunes',        '930000010', '200000010', 'courier', 'pending', '45678901 2 ZW4', DATE_ADD(CURDATE(), INTERVAL 2000 DAY), 'P-4567890 1', DATE_SUB(NOW(), INTERVAL 1 DAY));

INSERT INTO vehicle (id, courier_id, vehicle_type_id, license_plate, model, insurance_expiry_date, inspection_expiry_date, approval_status, created_at) VALUES
(1, 7,  3, 'AA-00-AA', 'Renault Kangoo',  DATE_ADD(CURDATE(), INTERVAL 200 DAY), DATE_ADD(CURDATE(), INTERVAL 150 DAY), 'approved', DATE_SUB(NOW(), INTERVAL 180 DAY)),
(2, 7,  2, 'CC-22-CC', 'Honda PCX 125',   DATE_ADD(CURDATE(), INTERVAL 90 DAY),  DATE_ADD(CURDATE(), INTERVAL 20 DAY),  'approved', DATE_SUB(NOW(), INTERVAL 160 DAY)),
(3, 8,  1, 'BIC-0001', 'Bicicleta Cargo', DATE_ADD(CURDATE(), INTERVAL 300 DAY), DATE_ADD(CURDATE(), INTERVAL 300 DAY), 'approved', DATE_SUB(NOW(), INTERVAL 170 DAY)),
(4, 8,  3, 'BB-11-BB', 'Citroën Berlingo',DATE_SUB(CURDATE(), INTERVAL 10 DAY),  DATE_ADD(CURDATE(), INTERVAL 100 DAY), 'approved', DATE_SUB(NOW(), INTERVAL 120 DAY)),
(5, 9,  4, 'TR-33-TR', 'Iveco Daily',     DATE_ADD(CURDATE(), INTERVAL 250 DAY), DATE_ADD(CURDATE(), INTERVAL 250 DAY), 'approved', DATE_SUB(NOW(), INTERVAL 125 DAY)),
(6, 10, 2, 'DD-44-DD', 'Yamaha NMAX',     DATE_ADD(CURDATE(), INTERVAL 365 DAY), DATE_ADD(CURDATE(), INTERVAL 365 DAY), 'pending',  DATE_SUB(NOW(), INTERVAL 1 DAY));

INSERT INTO pricing_setting (id, base_fee, rate_km, rate_kg, updated_by) VALUES (1, 2.50, 0.40, 0.30, 1);

INSERT INTO route (id, courier_id, vehicle_id, status, created_at, completed_at) VALUES
(1, 7, 1, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 4083 HOUR), INTERVAL 20 MINUTE), DATE_ADD(DATE_SUB(NOW(), INTERVAL 4083 HOUR), INTERVAL 77 MINUTE)),
(2, 8, 3, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 3843 HOUR), INTERVAL 20 MINUTE), DATE_ADD(DATE_SUB(NOW(), INTERVAL 3843 HOUR), INTERVAL 94 MINUTE)),
(3, 7, 2, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 3363 HOUR), INTERVAL 20 MINUTE), DATE_ADD(DATE_SUB(NOW(), INTERVAL 3363 HOUR), INTERVAL 111 MINUTE)),
(4, 9, 5, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 3003 HOUR), INTERVAL 20 MINUTE), DATE_ADD(DATE_SUB(NOW(), INTERVAL 3003 HOUR), INTERVAL 128 MINUTE)),
(5, 7, 1, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 2403 HOUR), INTERVAL 20 MINUTE), DATE_ADD(DATE_SUB(NOW(), INTERVAL 2403 HOUR), INTERVAL 145 MINUTE)),
(6, 8, 3, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 2283 HOUR), INTERVAL 20 MINUTE), DATE_ADD(DATE_SUB(NOW(), INTERVAL 2283 HOUR), INTERVAL 162 MINUTE)),
(7, 7, 2, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 1683 HOUR), INTERVAL 20 MINUTE), DATE_ADD(DATE_SUB(NOW(), INTERVAL 1683 HOUR), INTERVAL 179 MINUTE)),
(8, 9, 5, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 1491 HOUR), INTERVAL 20 MINUTE), DATE_ADD(DATE_SUB(NOW(), INTERVAL 1491 HOUR), INTERVAL 196 MINUTE)),
(9, 7, 1, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 963 HOUR), INTERVAL 20 MINUTE), DATE_ADD(DATE_SUB(NOW(), INTERVAL 963 HOUR), INTERVAL 213 MINUTE)),
(10, 8, 3, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 795 HOUR), INTERVAL 20 MINUTE), DATE_ADD(DATE_SUB(NOW(), INTERVAL 795 HOUR), INTERVAL 230 MINUTE)),
(11, 7, 2, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 291 HOUR), INTERVAL 20 MINUTE), DATE_ADD(DATE_SUB(NOW(), INTERVAL 291 HOUR), INTERVAL 67 MINUTE)),
(12, 9, 5, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 123 HOUR), INTERVAL 20 MINUTE), DATE_ADD(DATE_SUB(NOW(), INTERVAL 123 HOUR), INTERVAL 84 MINUTE)),
(13, 7, 1, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 27 HOUR), INTERVAL 20 MINUTE), DATE_ADD(DATE_SUB(NOW(), INTERVAL 27 HOUR), INTERVAL 101 MINUTE)),
(14, 7, 1, 'active', DATE_ADD(DATE_SUB(NOW(), INTERVAL 3 HOUR), INTERVAL 20 MINUTE), NULL),
(15, 9, 5, 'active', DATE_ADD(DATE_SUB(NOW(), INTERVAL 3 HOUR), INTERVAL 20 MINUTE), NULL);

INSERT INTO orders (id, client_id, route_id, origin_lat, origin_long, dest_lat, dest_long, distance_km, total_weight_kg, total_volume_m3, real_weight_kg, price, rto_new_price, rto_amount_due, rto_reason, status, status_before_rto, attempt, epod_signature, created_at, paid_at, initiated_at, completed_at) VALUES
(1, 4, 1, 41.1778, -8.598, 41.1496, -8.6109, 4.31, 4, 0.02, NULL, 5.42, NULL, NULL, NULL, 'completed', NULL, 0, 'uploads/epod/demo-signature.png', DATE_SUB(NOW(), INTERVAL 4083 HOUR), DATE_ADD(DATE_SUB(NOW(), INTERVAL 4083 HOUR), INTERVAL 5 MINUTE), DATE_ADD(DATE_SUB(NOW(), INTERVAL 4083 HOUR), INTERVAL 20 MINUTE), DATE_ADD(DATE_SUB(NOW(), INTERVAL 4083 HOUR), INTERVAL 77 MINUTE)),
(2, 5, 2, 41.1778, -8.598, 41.1579, -8.6291, 4.44, 0.5, 0.002, NULL, 4.43, NULL, NULL, NULL, 'completed', NULL, 0, 'uploads/epod/demo-signature.png', DATE_SUB(NOW(), INTERVAL 3843 HOUR), DATE_ADD(DATE_SUB(NOW(), INTERVAL 3843 HOUR), INTERVAL 5 MINUTE), DATE_ADD(DATE_SUB(NOW(), INTERVAL 3843 HOUR), INTERVAL 20 MINUTE), DATE_ADD(DATE_SUB(NOW(), INTERVAL 3843 HOUR), INTERVAL 94 MINUTE)),
(3, 6, 3, 41.1621, -8.5832, 41.1405, -8.611, 4.35, 2, 0.01, NULL, 4.84, NULL, NULL, NULL, 'completed', NULL, 0, 'uploads/epod/demo-signature.png', DATE_SUB(NOW(), INTERVAL 3363 HOUR), DATE_ADD(DATE_SUB(NOW(), INTERVAL 3363 HOUR), INTERVAL 5 MINUTE), DATE_ADD(DATE_SUB(NOW(), INTERVAL 3363 HOUR), INTERVAL 20 MINUTE), DATE_ADD(DATE_SUB(NOW(), INTERVAL 3363 HOUR), INTERVAL 111 MINUTE)),
(4, 4, 4, 41.1824, -8.6891, 41.1335, -8.617, 10.56, 100, 0.4, NULL, 36.72, NULL, NULL, NULL, 'completed', NULL, 0, 'uploads/epod/demo-signature.png', DATE_SUB(NOW(), INTERVAL 3003 HOUR), DATE_ADD(DATE_SUB(NOW(), INTERVAL 3003 HOUR), INTERVAL 5 MINUTE), DATE_ADD(DATE_SUB(NOW(), INTERVAL 3003 HOUR), INTERVAL 20 MINUTE), DATE_ADD(DATE_SUB(NOW(), INTERVAL 3003 HOUR), INTERVAL 128 MINUTE)),
(5, 5, 5, 41.1496, -8.6109, 41.2357, -8.6199, 12.48, 24, 0.4, NULL, 31.49, NULL, NULL, NULL, 'completed', NULL, 0, 'uploads/epod/demo-signature.png', DATE_SUB(NOW(), INTERVAL 2403 HOUR), DATE_ADD(DATE_SUB(NOW(), INTERVAL 2403 HOUR), INTERVAL 5 MINUTE), DATE_ADD(DATE_SUB(NOW(), INTERVAL 2403 HOUR), INTERVAL 20 MINUTE), DATE_ADD(DATE_SUB(NOW(), INTERVAL 2403 HOUR), INTERVAL 145 MINUTE)),
(6, 6, 6, 41.1693, -8.6064, 41.1496, -8.6109, 2.89, 1.5, 0.006, NULL, 4.11, NULL, NULL, NULL, 'completed', NULL, 0, 'uploads/epod/demo-signature.png', DATE_SUB(NOW(), INTERVAL 2283 HOUR), DATE_ADD(DATE_SUB(NOW(), INTERVAL 2283 HOUR), INTERVAL 5 MINUTE), DATE_ADD(DATE_SUB(NOW(), INTERVAL 2283 HOUR), INTERVAL 20 MINUTE), DATE_ADD(DATE_SUB(NOW(), INTERVAL 2283 HOUR), INTERVAL 162 MINUTE)),
(7, 4, 7, 41.1579, -8.6291, 41.145, -8.64, 2.21, 4, 0.02, NULL, 4.58, NULL, NULL, NULL, 'completed', NULL, 0, 'uploads/epod/demo-signature.png', DATE_SUB(NOW(), INTERVAL 1683 HOUR), DATE_ADD(DATE_SUB(NOW(), INTERVAL 1683 HOUR), INTERVAL 5 MINUTE), DATE_ADD(DATE_SUB(NOW(), INTERVAL 1683 HOUR), INTERVAL 20 MINUTE), DATE_ADD(DATE_SUB(NOW(), INTERVAL 1683 HOUR), INTERVAL 179 MINUTE)),
(8, 5, 8, 41.111, -8.608, 41.1778, -8.598, 9.72, 150, 0.6, NULL, 51.39, NULL, NULL, NULL, 'completed', NULL, 0, 'uploads/epod/demo-signature.png', DATE_SUB(NOW(), INTERVAL 1491 HOUR), DATE_ADD(DATE_SUB(NOW(), INTERVAL 1491 HOUR), INTERVAL 5 MINUTE), DATE_ADD(DATE_SUB(NOW(), INTERVAL 1491 HOUR), INTERVAL 20 MINUTE), DATE_ADD(DATE_SUB(NOW(), INTERVAL 1491 HOUR), INTERVAL 196 MINUTE)),
(9, 6, 9, 41.1405, -8.611, 41.178, -8.65, 6.88, 24, 0.15, NULL, 14.25, NULL, NULL, NULL, 'completed', NULL, 0, 'uploads/epod/demo-signature.png', DATE_SUB(NOW(), INTERVAL 963 HOUR), DATE_ADD(DATE_SUB(NOW(), INTERVAL 963 HOUR), INTERVAL 5 MINUTE), DATE_ADD(DATE_SUB(NOW(), INTERVAL 963 HOUR), INTERVAL 20 MINUTE), DATE_ADD(DATE_SUB(NOW(), INTERVAL 963 HOUR), INTERVAL 213 MINUTE)),
(10, 4, 10, 41.1778, -8.598, 41.1693, -8.6064, 1.53, 2, 0.01, NULL, 3.71, NULL, NULL, NULL, 'completed', NULL, 0, 'uploads/epod/demo-signature.png', DATE_SUB(NOW(), INTERVAL 795 HOUR), DATE_ADD(DATE_SUB(NOW(), INTERVAL 795 HOUR), INTERVAL 5 MINUTE), DATE_ADD(DATE_SUB(NOW(), INTERVAL 795 HOUR), INTERVAL 20 MINUTE), DATE_ADD(DATE_SUB(NOW(), INTERVAL 795 HOUR), INTERVAL 230 MINUTE)),
(11, 5, 11, 41.1335, -8.617, 41.1579, -8.6291, 3.77, 6, 0.06, NULL, 7.61, NULL, NULL, NULL, 'completed', NULL, 0, 'uploads/epod/demo-signature.png', DATE_SUB(NOW(), INTERVAL 291 HOUR), DATE_ADD(DATE_SUB(NOW(), INTERVAL 291 HOUR), INTERVAL 5 MINUTE), DATE_ADD(DATE_SUB(NOW(), INTERVAL 291 HOUR), INTERVAL 20 MINUTE), DATE_ADD(DATE_SUB(NOW(), INTERVAL 291 HOUR), INTERVAL 67 MINUTE)),
(12, 6, 12, 41.2357, -8.6199, 41.1824, -8.6891, 10.77, 36, 0.6, NULL, 42.81, NULL, NULL, NULL, 'completed', NULL, 0, 'uploads/epod/demo-signature.png', DATE_SUB(NOW(), INTERVAL 123 HOUR), DATE_ADD(DATE_SUB(NOW(), INTERVAL 123 HOUR), INTERVAL 5 MINUTE), DATE_ADD(DATE_SUB(NOW(), INTERVAL 123 HOUR), INTERVAL 20 MINUTE), DATE_ADD(DATE_SUB(NOW(), INTERVAL 123 HOUR), INTERVAL 84 MINUTE)),
(13, 4, 13, 41.1778, -8.598, 41.1496, -8.6109, 4.31, 16, 0.1, NULL, 10.22, NULL, NULL, NULL, 'completed', NULL, 0, 'uploads/epod/demo-signature.png', DATE_SUB(NOW(), INTERVAL 27 HOUR), DATE_ADD(DATE_SUB(NOW(), INTERVAL 27 HOUR), INTERVAL 5 MINUTE), DATE_ADD(DATE_SUB(NOW(), INTERVAL 27 HOUR), INTERVAL 20 MINUTE), DATE_ADD(DATE_SUB(NOW(), INTERVAL 27 HOUR), INTERVAL 101 MINUTE)),
(14, 5, NULL, 41.1496, -8.6109, 41.1621, -8.5832, 3.51, 2, 0.01, NULL, 4.5, NULL, NULL, NULL, 'cancelled', NULL, 1, NULL, DATE_SUB(NOW(), INTERVAL 483 HOUR), DATE_ADD(DATE_SUB(NOW(), INTERVAL 483 HOUR), INTERVAL 5 MINUTE), NULL, NULL),
(15, 4, NULL, 41.1778, -8.598, 41.1824, -8.6891, 9.93, 4, 0.02, NULL, 7.67, NULL, NULL, NULL, 'awaiting_payment', NULL, 0, NULL, DATE_SUB(NOW(), INTERVAL 3 HOUR), NULL, NULL, NULL),
(16, 5, NULL, 41.1693, -8.6064, 41.145, -8.64, 5.07, 4, 0.02, NULL, 5.73, NULL, NULL, NULL, 'pending', NULL, 0, NULL, DATE_SUB(NOW(), INTERVAL 3 HOUR), DATE_ADD(DATE_SUB(NOW(), INTERVAL 3 HOUR), INTERVAL 5 MINUTE), NULL, NULL),
(17, 6, NULL, 41.1621, -8.5832, 41.111, -8.608, 7.86, 6, 0.06, NULL, 9.24, NULL, NULL, NULL, 'pending', NULL, 0, NULL, DATE_SUB(NOW(), INTERVAL 3 HOUR), DATE_ADD(DATE_SUB(NOW(), INTERVAL 3 HOUR), INTERVAL 5 MINUTE), NULL, NULL),
(18, 4, NULL, 41.1496, -8.6109, 41.2357, -8.6199, 12.48, 0.5, 0.002, NULL, 7.64, NULL, NULL, NULL, 'pending', NULL, 0, NULL, DATE_SUB(NOW(), INTERVAL 3 HOUR), DATE_ADD(DATE_SUB(NOW(), INTERVAL 3 HOUR), INTERVAL 5 MINUTE), NULL, NULL),
(19, 6, 14, 41.1778, -8.598, 41.1405, -8.611, 5.57, 16, 0.1, NULL, 10.73, NULL, NULL, NULL, 'initiated', NULL, 0, NULL, DATE_SUB(NOW(), INTERVAL 3 HOUR), DATE_ADD(DATE_SUB(NOW(), INTERVAL 3 HOUR), INTERVAL 5 MINUTE), DATE_ADD(DATE_SUB(NOW(), INTERVAL 3 HOUR), INTERVAL 20 MINUTE), NULL),
(20, 5, 15, 41.1824, -8.6891, 41.178, -8.65, 4.3, 50, 0.2, NULL, 19.22, NULL, NULL, NULL, 'in_progress', NULL, 0, NULL, DATE_SUB(NOW(), INTERVAL 3 HOUR), DATE_ADD(DATE_SUB(NOW(), INTERVAL 3 HOUR), INTERVAL 5 MINUTE), DATE_ADD(DATE_SUB(NOW(), INTERVAL 3 HOUR), INTERVAL 20 MINUTE), NULL),
(21, 4, 15, 41.1579, -8.6291, 41.1693, -8.6064, 2.97, 25, 0.1, 35, 11.19, 14.19, 4.19, 'Peso real (35.00 kg) superior ao declarado (25.00 kg). Diferença de tarifa 3.00 € + ajuste de distância (RTO) 1.19 €.', 'rto_hold', 'in_progress', 0, NULL, DATE_SUB(NOW(), INTERVAL 3 HOUR), DATE_ADD(DATE_SUB(NOW(), INTERVAL 3 HOUR), INTERVAL 5 MINUTE), DATE_ADD(DATE_SUB(NOW(), INTERVAL 3 HOUR), INTERVAL 20 MINUTE), NULL);

INSERT INTO product (order_id, description, category, weight_kg, volume_m3, quantity) VALUES
(1, 'Caixa pequena', 'Outros', 2, 0.01, 2),
(2, 'Envelope de documentos', 'Documentos', 0.5, 0.002, 1),
(3, 'Caixa pequena', 'Outros', 2, 0.01, 1),
(4, 'Peças auto', 'Peças e ferramentas', 25, 0.1, 4),
(5, 'Cadeira', 'Casa e mobiliário', 12, 0.2, 2),
(6, 'Envelope de documentos', 'Documentos', 0.5, 0.002, 3),
(7, 'Livros', 'Livros e papelaria', 4, 0.02, 1),
(8, 'Peças auto', 'Peças e ferramentas', 25, 0.1, 6),
(9, 'Cabaz de Natal', 'Alimentação e bebidas', 8, 0.05, 3),
(10, 'Caixa pequena', 'Outros', 2, 0.01, 1),
(11, 'Monitor', 'Eletrónica', 6, 0.06, 1),
(12, 'Cadeira', 'Casa e mobiliário', 12, 0.2, 3),
(13, 'Cabaz de Natal', 'Alimentação e bebidas', 8, 0.05, 2),
(14, 'Caixa pequena', 'Outros', 2, 0.01, 1),
(15, 'Livros', 'Livros e papelaria', 4, 0.02, 1),
(16, 'Caixa pequena', 'Outros', 2, 0.01, 2),
(17, 'Monitor', 'Eletrónica', 6, 0.06, 1),
(18, 'Envelope de documentos', 'Documentos', 0.5, 0.002, 1),
(19, 'Cabaz de Natal', 'Alimentação e bebidas', 8, 0.05, 2),
(20, 'Peças auto', 'Peças e ferramentas', 25, 0.1, 2),
(21, 'Peças auto', 'Peças e ferramentas', 25, 0.1, 1);

INSERT INTO payment (order_id, purpose, amount, gateway_ref, status, created_at, paid_at) VALUES
(1, 'order', 5.42, 'demo_pi_1', 'paid', DATE_SUB(NOW(), INTERVAL 4083 HOUR), DATE_ADD(DATE_SUB(NOW(), INTERVAL 4083 HOUR), INTERVAL 5 MINUTE)),
(2, 'order', 4.43, 'demo_pi_2', 'paid', DATE_SUB(NOW(), INTERVAL 3843 HOUR), DATE_ADD(DATE_SUB(NOW(), INTERVAL 3843 HOUR), INTERVAL 5 MINUTE)),
(3, 'order', 4.84, 'demo_pi_3', 'paid', DATE_SUB(NOW(), INTERVAL 3363 HOUR), DATE_ADD(DATE_SUB(NOW(), INTERVAL 3363 HOUR), INTERVAL 5 MINUTE)),
(4, 'order', 36.72, 'demo_pi_4', 'paid', DATE_SUB(NOW(), INTERVAL 3003 HOUR), DATE_ADD(DATE_SUB(NOW(), INTERVAL 3003 HOUR), INTERVAL 5 MINUTE)),
(5, 'order', 31.49, 'demo_pi_5', 'paid', DATE_SUB(NOW(), INTERVAL 2403 HOUR), DATE_ADD(DATE_SUB(NOW(), INTERVAL 2403 HOUR), INTERVAL 5 MINUTE)),
(6, 'order', 4.11, 'demo_pi_6', 'paid', DATE_SUB(NOW(), INTERVAL 2283 HOUR), DATE_ADD(DATE_SUB(NOW(), INTERVAL 2283 HOUR), INTERVAL 5 MINUTE)),
(7, 'order', 4.58, 'demo_pi_7', 'paid', DATE_SUB(NOW(), INTERVAL 1683 HOUR), DATE_ADD(DATE_SUB(NOW(), INTERVAL 1683 HOUR), INTERVAL 5 MINUTE)),
(8, 'order', 51.39, 'demo_pi_8', 'paid', DATE_SUB(NOW(), INTERVAL 1491 HOUR), DATE_ADD(DATE_SUB(NOW(), INTERVAL 1491 HOUR), INTERVAL 5 MINUTE)),
(9, 'order', 14.25, 'demo_pi_9', 'paid', DATE_SUB(NOW(), INTERVAL 963 HOUR), DATE_ADD(DATE_SUB(NOW(), INTERVAL 963 HOUR), INTERVAL 5 MINUTE)),
(10, 'order', 3.71, 'demo_pi_10', 'paid', DATE_SUB(NOW(), INTERVAL 795 HOUR), DATE_ADD(DATE_SUB(NOW(), INTERVAL 795 HOUR), INTERVAL 5 MINUTE)),
(11, 'order', 7.61, 'demo_pi_11', 'paid', DATE_SUB(NOW(), INTERVAL 291 HOUR), DATE_ADD(DATE_SUB(NOW(), INTERVAL 291 HOUR), INTERVAL 5 MINUTE)),
(12, 'order', 42.81, 'demo_pi_12', 'paid', DATE_SUB(NOW(), INTERVAL 123 HOUR), DATE_ADD(DATE_SUB(NOW(), INTERVAL 123 HOUR), INTERVAL 5 MINUTE)),
(13, 'order', 10.22, 'demo_pi_13', 'paid', DATE_SUB(NOW(), INTERVAL 27 HOUR), DATE_ADD(DATE_SUB(NOW(), INTERVAL 27 HOUR), INTERVAL 5 MINUTE)),
(14, 'order', 4.5, 'demo_pi_14', 'paid', DATE_SUB(NOW(), INTERVAL 483 HOUR), DATE_ADD(DATE_SUB(NOW(), INTERVAL 483 HOUR), INTERVAL 5 MINUTE)),
(16, 'order', 5.73, 'demo_pi_16', 'paid', DATE_SUB(NOW(), INTERVAL 3 HOUR), DATE_ADD(DATE_SUB(NOW(), INTERVAL 3 HOUR), INTERVAL 5 MINUTE)),
(17, 'order', 9.24, 'demo_pi_17', 'paid', DATE_SUB(NOW(), INTERVAL 3 HOUR), DATE_ADD(DATE_SUB(NOW(), INTERVAL 3 HOUR), INTERVAL 5 MINUTE)),
(18, 'order', 7.64, 'demo_pi_18', 'paid', DATE_SUB(NOW(), INTERVAL 3 HOUR), DATE_ADD(DATE_SUB(NOW(), INTERVAL 3 HOUR), INTERVAL 5 MINUTE)),
(19, 'order', 10.73, 'demo_pi_19', 'paid', DATE_SUB(NOW(), INTERVAL 3 HOUR), DATE_ADD(DATE_SUB(NOW(), INTERVAL 3 HOUR), INTERVAL 5 MINUTE)),
(20, 'order', 19.22, 'demo_pi_20', 'paid', DATE_SUB(NOW(), INTERVAL 3 HOUR), DATE_ADD(DATE_SUB(NOW(), INTERVAL 3 HOUR), INTERVAL 5 MINUTE)),
(21, 'order', 11.19, 'demo_pi_21', 'paid', DATE_SUB(NOW(), INTERVAL 3 HOUR), DATE_ADD(DATE_SUB(NOW(), INTERVAL 3 HOUR), INTERVAL 5 MINUTE));
