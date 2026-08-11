-- ============================================================
--  MODERN HOTEL PMS  —  DATABASE SCHEMA
--  MySQL 5.7+ / MariaDB 10.3+   (utf8mb4)
-- ============================================================

CREATE DATABASE IF NOT EXISTS hotel_pms
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE hotel_pms;

SET FOREIGN_KEY_CHECKS = 0;

-- ---------- STAFF / USERS -----------------------------------
DROP TABLE IF EXISTS users;
CREATE TABLE users (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  full_name     VARCHAR(120) NOT NULL,
  email         VARCHAR(160) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role          ENUM('admin','manager','front_desk','housekeeping','pos') NOT NULL DEFAULT 'front_desk',
  is_active     TINYINT(1) NOT NULL DEFAULT 1,
  created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ---------- HOTEL SETTINGS ----------------------------------
DROP TABLE IF EXISTS settings;
CREATE TABLE settings (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  hotel_name   VARCHAR(160) NOT NULL DEFAULT 'Aurora Grand Hotel',
  currency     VARCHAR(8)   NOT NULL DEFAULT 'USD',
  currency_sym VARCHAR(4)   NOT NULL DEFAULT '$',
  tax_rate     DECIMAL(5,2) NOT NULL DEFAULT 12.50,   -- percent
  address      VARCHAR(255) DEFAULT '',
  phone        VARCHAR(60)  DEFAULT '',
  email        VARCHAR(160) DEFAULT ''
) ENGINE=InnoDB;

-- ---------- ROOM TYPES --------------------------------------
DROP TABLE IF EXISTS room_types;
CREATE TABLE room_types (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  name        VARCHAR(80) NOT NULL,
  base_rate   DECIMAL(10,2) NOT NULL DEFAULT 0,
  max_occupancy INT NOT NULL DEFAULT 2,
  description VARCHAR(255) DEFAULT ''
) ENGINE=InnoDB;

-- ---------- ROOMS -------------------------------------------
DROP TABLE IF EXISTS rooms;
CREATE TABLE rooms (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  room_number   VARCHAR(20) NOT NULL UNIQUE,
  room_type_id  INT NOT NULL,
  floor         INT NOT NULL DEFAULT 1,
  status        ENUM('available','occupied','out_of_service') NOT NULL DEFAULT 'available',
  housekeeping  ENUM('clean','dirty','inspected','in_progress') NOT NULL DEFAULT 'clean',
  notes         VARCHAR(255) DEFAULT '',
  FOREIGN KEY (room_type_id) REFERENCES room_types(id)
) ENGINE=InnoDB;

-- ---------- GUESTS (CRM) ------------------------------------
DROP TABLE IF EXISTS guests;
CREATE TABLE guests (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  first_name    VARCHAR(80) NOT NULL,
  last_name     VARCHAR(80) NOT NULL,
  email         VARCHAR(160) DEFAULT '',
  phone         VARCHAR(60)  DEFAULT '',
  country       VARCHAR(80)  DEFAULT '',
  id_document   VARCHAR(80)  DEFAULT '',
  loyalty_tier  ENUM('none','silver','gold','platinum') NOT NULL DEFAULT 'none',
  preferences   TEXT,                 -- special requests / notes
  vip           TINYINT(1) NOT NULL DEFAULT 0,
  created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ---------- RESERVATIONS ------------------------------------
DROP TABLE IF EXISTS reservations;
CREATE TABLE reservations (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  code          VARCHAR(16) NOT NULL UNIQUE,       -- e.g. RSV-2026-0007
  guest_id      INT NOT NULL,
  room_id       INT,                                -- assigned room (nullable until assigned)
  room_type_id  INT NOT NULL,
  check_in      DATE NOT NULL,
  check_out     DATE NOT NULL,
  adults        INT NOT NULL DEFAULT 1,
  children      INT NOT NULL DEFAULT 0,
  nightly_rate  DECIMAL(10,2) NOT NULL DEFAULT 0,
  status        ENUM('confirmed','checked_in','checked_out','cancelled','no_show') NOT NULL DEFAULT 'confirmed',
  source        ENUM('direct','booking_com','expedia','airbnb','gds','metasearch','walk_in') NOT NULL DEFAULT 'direct',
  special_requests VARCHAR(255) DEFAULT '',
  created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (guest_id) REFERENCES guests(id),
  FOREIGN KEY (room_id)  REFERENCES rooms(id),
  FOREIGN KEY (room_type_id) REFERENCES room_types(id)
) ENGINE=InnoDB;

-- ---------- POS OUTLETS & ITEMS -----------------------------
DROP TABLE IF EXISTS pos_outlets;
CREATE TABLE pos_outlets (
  id    INT AUTO_INCREMENT PRIMARY KEY,
  name  VARCHAR(80) NOT NULL,
  kind  ENUM('restaurant','bar','spa','room_service','minibar','other') NOT NULL DEFAULT 'restaurant'
) ENGINE=InnoDB;

DROP TABLE IF EXISTS pos_items;
CREATE TABLE pos_items (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  outlet_id  INT NOT NULL,
  name       VARCHAR(120) NOT NULL,
  price      DECIMAL(10,2) NOT NULL DEFAULT 0,
  FOREIGN KEY (outlet_id) REFERENCES pos_outlets(id)
) ENGINE=InnoDB;

-- ---------- FOLIO CHARGES (posted to a reservation) ---------
DROP TABLE IF EXISTS folio_charges;
CREATE TABLE folio_charges (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  reservation_id INT NOT NULL,
  description    VARCHAR(160) NOT NULL,
  category       ENUM('room','restaurant','bar','spa','room_service','minibar','tax','other') NOT NULL DEFAULT 'other',
  qty            INT NOT NULL DEFAULT 1,
  unit_price     DECIMAL(10,2) NOT NULL DEFAULT 0,
  amount         DECIMAL(10,2) NOT NULL DEFAULT 0,   -- qty * unit_price
  posted_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  posted_by      INT,
  FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------- INVOICES & PAYMENTS -----------------------------
DROP TABLE IF EXISTS invoices;
CREATE TABLE invoices (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  reservation_id INT NOT NULL,
  invoice_no     VARCHAR(20) NOT NULL UNIQUE,
  subtotal       DECIMAL(10,2) NOT NULL DEFAULT 0,
  tax_amount     DECIMAL(10,2) NOT NULL DEFAULT 0,
  total          DECIMAL(10,2) NOT NULL DEFAULT 0,
  status         ENUM('unpaid','partial','paid') NOT NULL DEFAULT 'unpaid',
  created_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (reservation_id) REFERENCES reservations(id)
) ENGINE=InnoDB;

DROP TABLE IF EXISTS payments;
CREATE TABLE payments (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  invoice_id  INT NOT NULL,
  amount      DECIMAL(10,2) NOT NULL DEFAULT 0,
  method      ENUM('cash','card','bank_transfer','online') NOT NULL DEFAULT 'card',
  reference   VARCHAR(80) DEFAULT '',
  paid_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------- CHANNELS (OTA / GDS / etc.) ---------------------
DROP TABLE IF EXISTS channels;
CREATE TABLE channels (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  name        VARCHAR(80) NOT NULL,
  kind        ENUM('ota','gds','metasearch','direct') NOT NULL DEFAULT 'ota',
  connected   TINYINT(1) NOT NULL DEFAULT 1,
  commission  DECIMAL(5,2) NOT NULL DEFAULT 0,
  last_sync   TIMESTAMP NULL
) ENGINE=InnoDB;

-- ---------- CHANNEL RATE / AVAILABILITY PUSH ----------------
DROP TABLE IF EXISTS channel_inventory;
CREATE TABLE channel_inventory (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  channel_id    INT NOT NULL,
  room_type_id  INT NOT NULL,
  rate          DECIMAL(10,2) NOT NULL DEFAULT 0,
  allotment     INT NOT NULL DEFAULT 0,
  stop_sell     TINYINT(1) NOT NULL DEFAULT 0,
  updated_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (channel_id)   REFERENCES channels(id) ON DELETE CASCADE,
  FOREIGN KEY (room_type_id) REFERENCES room_types(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------- AUTOMATED MESSAGING -----------------------------
DROP TABLE IF EXISTS message_templates;
CREATE TABLE message_templates (
  id       INT AUTO_INCREMENT PRIMARY KEY,
  name     VARCHAR(120) NOT NULL,
  trigger_event ENUM('pre_arrival','check_in','post_stay','custom') NOT NULL DEFAULT 'custom',
  channel  ENUM('sms','email') NOT NULL DEFAULT 'email',
  body     TEXT NOT NULL
) ENGINE=InnoDB;

DROP TABLE IF EXISTS messages_log;
CREATE TABLE messages_log (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  reservation_id INT,
  guest_id       INT,
  channel        ENUM('sms','email') NOT NULL DEFAULT 'email',
  subject        VARCHAR(160) DEFAULT '',
  body           TEXT,
  status         ENUM('queued','sent','failed') NOT NULL DEFAULT 'sent',
  sent_at        TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE SET NULL,
  FOREIGN KEY (guest_id)       REFERENCES guests(id) ON DELETE SET NULL
) ENGINE=InnoDB;

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================
--  SEED DATA
-- ============================================================

INSERT INTO settings (hotel_name, currency, currency_sym, tax_rate, address, phone, email)
VALUES ('Aurora Grand Hotel','USD','$',12.50,'12 Harbour View Blvd, Accra','+233 30 123 4567','front.desk@auroragrand.example');

-- default password for ALL seed users is:  password123
-- hash below is bcrypt of "password123"
INSERT INTO users (full_name,email,password_hash,role) VALUES
('Ama Mensah','admin@hotel.test','$2b$10$fbXXGapqYSWAD4WVx5ifPey5rV8J36TylALFdKIuDg7sa706d.B3q','admin'),
('David Owusu','frontdesk@hotel.test','$2b$10$fbXXGapqYSWAD4WVx5ifPey5rV8J36TylALFdKIuDg7sa706d.B3q','front_desk'),
('Grace Adjei','house@hotel.test','$2b$10$fbXXGapqYSWAD4WVx5ifPey5rV8J36TylALFdKIuDg7sa706d.B3q','housekeeping');

INSERT INTO room_types (name,base_rate,max_occupancy,description) VALUES
('Standard King', 120.00, 2, 'King bed, city view, 28m²'),
('Deluxe Double', 165.00, 3, 'Two double beds, balcony, 34m²'),
('Executive Suite', 280.00, 4, 'Separate living area, lounge access'),
('Presidential Suite', 550.00, 4, 'Top floor, panoramic view, butler service');

INSERT INTO rooms (room_number,room_type_id,floor,status,housekeeping) VALUES
('101',1,1,'available','clean'),('102',1,1,'occupied','dirty'),
('103',1,1,'available','inspected'),('104',2,1,'available','clean'),
('201',2,2,'occupied','dirty'),('202',2,2,'available','clean'),
('203',3,2,'available','clean'),('204',3,2,'out_of_service','dirty'),
('301',3,3,'available','inspected'),('302',4,3,'available','clean'),
('303',1,3,'occupied','in_progress'),('304',2,3,'available','clean');

INSERT INTO guests (first_name,last_name,email,phone,country,loyalty_tier,vip,preferences) VALUES
('John','Carter','john.carter@example.com','+1 202 555 0142','USA','gold',1,'High floor, feather-free pillows'),
('Mariam','Diallo','mariam.d@example.com','+221 77 123 4567','Senegal','silver',0,'Late check-out when possible'),
('Kwesi','Boateng','kwesi.b@example.com','+233 24 555 9090','Ghana','platinum',1,'Prefers still water, quiet room'),
('Elena','Rossi','elena.rossi@example.com','+39 06 555 2211','Italy','none',0,'Vegetarian breakfast');

INSERT INTO reservations (code,guest_id,room_id,room_type_id,check_in,check_out,adults,children,nightly_rate,status,source,special_requests) VALUES
('RSV-2026-0001',1,2,1, CURDATE(), DATE_ADD(CURDATE(),INTERVAL 3 DAY),2,0,120.00,'checked_in','direct','Early check-in'),
('RSV-2026-0002',2,5,2, CURDATE(), DATE_ADD(CURDATE(),INTERVAL 2 DAY),2,1,165.00,'checked_in','booking_com',''),
('RSV-2026-0003',3,11,1, DATE_ADD(CURDATE(),INTERVAL 1 DAY), DATE_ADD(CURDATE(),INTERVAL 4 DAY),1,0,120.00,'confirmed','direct','Airport pickup'),
('RSV-2026-0004',4,NULL,3, DATE_ADD(CURDATE(),INTERVAL 2 DAY), DATE_ADD(CURDATE(),INTERVAL 5 DAY),2,0,280.00,'confirmed','expedia','');

INSERT INTO pos_outlets (name,kind) VALUES
('Harbour Restaurant','restaurant'),('Sky Bar','bar'),('Serenity Spa','spa'),('Room Service','room_service');

INSERT INTO pos_items (outlet_id,name,price) VALUES
(1,'Breakfast Buffet',18.00),(1,'Grilled Sea Bass',32.00),(1,'House Salad',12.00),
(2,'Signature Cocktail',14.00),(2,'Craft Beer',8.00),(2,'Glass of Wine',11.00),
(3,'60-min Massage',85.00),(3,'Facial Treatment',70.00),
(4,'Club Sandwich',16.00),(4,'Pot of Coffee',7.00);

INSERT INTO folio_charges (reservation_id,description,category,qty,unit_price,amount) VALUES
(1,'Room charge — Standard King','room',1,120.00,120.00),
(1,'Signature Cocktail','bar',2,14.00,28.00),
(2,'Room charge — Deluxe Double','room',1,165.00,165.00),
(2,'Breakfast Buffet','restaurant',3,18.00,54.00);

INSERT INTO channels (name,kind,connected,commission,last_sync) VALUES
('Booking.com','ota',1,15.00,NOW()),
('Expedia','ota',1,18.00,NOW()),
('Airbnb','ota',1,3.00,NOW()),
('Amadeus GDS','gds',1,10.00,NOW()),
('Google Hotels','metasearch',1,0.00,NOW()),
('Direct Website','direct',1,0.00,NOW());

INSERT INTO channel_inventory (channel_id,room_type_id,rate,allotment,stop_sell) VALUES
(1,1,132.00,5,0),(1,2,178.00,4,0),(1,3,299.00,2,0),
(2,1,135.00,4,0),(2,2,180.00,3,0),
(3,1,130.00,3,0),
(4,3,310.00,2,0),(4,4,590.00,1,0);

INSERT INTO message_templates (name,trigger_event,channel,body) VALUES
('Pre-arrival welcome','pre_arrival','email','Dear {guest}, we look forward to welcoming you on {check_in}. Your confirmation is {code}.'),
('Mobile check-in link','check_in','sms','Hi {guest}! Skip the front desk — check in online here: https://auroragrand.example/checkin/{code}'),
('Post-stay feedback','post_stay','email','Thank you for staying with us, {guest}. We would love your feedback: https://auroragrand.example/feedback/{code}');
