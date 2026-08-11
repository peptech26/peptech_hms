# Aurora Hotel PMS

A modern **Hotel Property Management System** built with **PHP, MySQL, HTML, CSS and JavaScript** — no frameworks, no build step. Just drop it on any PHP + MySQL server.

It implements the full feature set from the module diagram: front desk, reservations, a centralized availability calendar, rooms, housekeeping, guest CRM, point of sale, billing & invoicing, a channel manager, automated messaging, and reporting/analytics.

---

## Features

**Front desk & reservations**
- Centralized calendar — real-time room availability, assignments, check-ins/outs across a 14-day grid.
- Reservations — create bookings, assign rooms, check in (auto-posts first night to the folio), cancel.
- Online booking engine (`book.php`) — public, commission-free direct bookings.

**Operations**
- Housekeeping board — update cleaning/inspection stages (dirty → in progress → clean → inspected) in real time.
- Point of Sale — route restaurant, bar, spa, room-service and minibar charges straight to guest folios.
- Billing & invoicing — folios, automatic tax calculation, payments, and a printable itemized invoice.

**Analytics & guest experience**
- Reporting dashboards — occupancy, ADR, RevPAR, revenue by category and by booking source, top guests.
- Guest CRM — profiles, stay history, loyalty tiers, VIP flags and preferences.
- Automated messaging — pre-arrival, mobile check-in, and post-stay templates with merge fields + a send log.

**Channel manager**
- Manage OTA / GDS / metasearch / direct channels, per-room-type rates, allotments, stop-sell and sync status.

---

## Requirements

- PHP 8.0+ (works on 7.4 too) with PDO MySQL and mbstring
- MySQL 5.7+ / MariaDB 10.3+
- Any web server (Apache, Nginx, or the built-in PHP server)

---

## Setup

### 1. Create the database
```bash
mysql -u root -p < database/schema.sql
```
This creates the `hotel_pms` database, all tables, and demo data.

### 2. Configure the connection
Edit `config/database.php` (or set environment variables `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`):
```php
define('DB_HOST', '127.0.0.1');
define('DB_NAME', 'hotel_pms');
define('DB_USER', 'root');
define('DB_PASS', 'your_password');
```

### 3. Run it

**Quick start with PHP's built-in server:**
```bash
cd hotel-pms
php -S localhost:8000
```
Then open http://localhost:8000/login.php

**Or** copy the folder into your Apache/Nginx web root (e.g. `htdocs/hotel-pms`) and browse to it.

---

## Demo accounts

All seed users share the password **`password123`**:

| Email                | Role          |
|----------------------|---------------|
| admin@hotel.test     | Admin         |
| frontdesk@hotel.test | Front desk    |
| house@hotel.test     | Housekeeping  |

The public booking page needs no login: **`book.php`**.

> Change these credentials before using in production. Add new staff by inserting into the `users` table with a hash from `password_hash('yourpass', PASSWORD_BCRYPT)`.

---

## Project structure

```
hotel-pms/
├── config/database.php      PDO connection
├── includes/                auth, helpers, header/footer layout
├── assets/css/style.css     design system
├── assets/js/app.js         modals, live search, helpers
├── database/schema.sql      schema + seed data
├── index.php                dashboard (KPIs)
├── reservations.php         bookings, assign, check-in
├── calendar.php             availability grid
├── rooms.php                room & room-type inventory
├── housekeeping.php         cleaning board
├── guests.php               CRM directory + profiles
├── pos.php                  point of sale
├── billing.php              folios, payments, checkout
├── invoice.php              printable invoice
├── channels.php             channel manager
├── messaging.php            automated messaging
├── reports.php              analytics
├── book.php                 public booking engine
└── login.php / logout.php   authentication
```

---

## Security notes

- All database access uses **PDO prepared statements**.
- **CSRF tokens** protect every state-changing form.
- Passwords are stored with **bcrypt** (`password_hash`).
- Output is escaped with `htmlspecialchars` to prevent XSS.
- `config/`, `includes/` and `database/` ship with `.htaccess` deny rules (Apache). On Nginx, block these paths in your server config.

For production also: enable HTTPS, set `session.cookie_secure`/`httponly`, move `config/database.php` outside the web root, and replace the demo credentials.

---

## How the KPIs are calculated

- **Occupancy** = occupied rooms ÷ sellable rooms (total − out of service)
- **ADR** (Average Daily Rate) = in-house room revenue ÷ rooms sold
- **RevPAR** (Revenue per Available Room) = in-house room revenue ÷ sellable rooms

---

Built as a clean, extensible starting point — every module is a single readable PHP file you can adapt to your property.
