<div align="center">

# Forge Inventory

**A Laravel inventory and order-management app that expands each product's Bill of Materials into raw materials and deducts stock transactionally when orders are placed.**

[![CI](https://github.com/jafersathikb48/forge-inventory/actions/workflows/ci.yml/badge.svg)](https://github.com/jafersathikb48/forge-inventory/actions/workflows/ci.yml) [![License: MIT](https://img.shields.io/badge/License-MIT-yellow?style=flat-square)](LICENSE) ![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?style=flat-square&logo=php&logoColor=white) ![Laravel](https://img.shields.io/badge/Laravel-12-FF2D20?style=flat-square&logo=laravel&logoColor=white) ![Tailwind CSS](https://img.shields.io/badge/Tailwind%20CSS-3-06B6D4?style=flat-square&logo=tailwindcss&logoColor=white) ![PHPUnit](https://img.shields.io/badge/Tests-PHPUnit-3C9CD7?style=flat-square)

[Overview](#overview) · [Features](#features) · [Architecture](#architecture) · [Getting Started](#getting-started) · [Usage](#usage) · [Roles](#roles) · [Deployment](#deployment-notes)

</div>

---

## Overview

Manufacturing-style businesses need to know whether an order can be fulfilled before it is accepted. Forge Inventory expands a product's Bill of Materials (BOM) into the raw materials it needs, checks that stock against what is available, and records every stock movement.

Stock checks and deductions run inside a database transaction with row locks, so concurrent orders cannot oversell the same material.

## Features

| Area | Capability |
|---|---|
| **Materials and units** | Manage units of measure and materials with an image, current stock and a low-stock threshold. Units can be limited to whole numbers, which is enforced for stock, BOM and component quantities. |
| **Composite materials** | A composite material (for example a tray) is built from raw materials with a quantity per unit. Components are always raw materials, and a composite's own stock is not used or counted as low stock. |
| **Product BOM** | Each product lists the materials (raw or composite) and the quantity needed per unit. The BOM screen previews the fully expanded raw-material requirements. |
| **Order placement** | Expands the BOM and checks stock, then blocks the order if any material is short, places it with a warning if any material ends at or below its threshold, or places it normally. Orders are refused if a composite in the BOM has no components or if the order would need a fraction of a whole-number material. |
| **Transactional stock control** | Stock is read with `lockForUpdate` and deducted in the same transaction as the order, so a failure rolls everything back. Manual stock edits run under the same lock, are refused if the stock changed after the form was opened, and are logged as adjustments. Every change is written to a stock log. |
| **Order tracking** | Orders move through `Received`, `In Progress`, `Completed` and `Dispatched`, and can be filtered by status and date. Each order item keeps a snapshot of the BOM requirements used at the time. |
| **Dashboard** | Today's orders by status, low-stock materials and latest orders, with charts rendered by Chart.js (bundled with Vite). |
| **Notifications** | Blocked orders and low-stock warnings create in-app notifications for Admin and Super Admin users, with optional Telegram delivery. |
| **Daily reports** | A PDF report is generated every night (or on demand), stored privately and downloadable from the Reports page. Optionally the PDF is sent to Admin and Super Admin Telegram chats. Old reports are purged after a configurable retention period. |
| **Role-based access** | Three roles (Operator, Admin, Super Admin) backed by granular permissions via Spatie Laravel Permission. |
| **Users and ownership** | Super Admins manage users. The earliest Super Admin is the owner, cannot be deleted or demoted, can only be edited by themselves, and can transfer ownership to another Super Admin. Changing your own email or password requires the current password. |

## Screenshots

Screenshots from a local run with the demo data (`DemoDataSeeder`).

**Dashboard:** today's orders by status and the raw materials at or below their low-stock threshold.

<img src="docs/images/dashboard.png" alt="Dashboard with today's order counts, order status chart and low-stock materials chart">

**Bill of Materials:** a product BOM with a composite PCB assembly and its component breakdown.

<img src="docs/images/bom.png" alt="BOM page for a 2-Channel Wi-Fi Relay Controller showing the relay controller PCB assembly broken down into components">

## Tech Stack

| Area | Tools |
|---|---|
| Language and framework | PHP 8.2+, Laravel 12 |
| Authorization | spatie/laravel-permission |
| PDF generation | barryvdh/laravel-dompdf |
| Frontend | Blade, Tailwind CSS 3, Alpine.js, Vite, Chart.js |
| Database | MySQL by default; SQLite works for local development, and the automated tests use in-memory SQLite |
| Testing and CI | PHPUnit, Laravel Pint, GitHub Actions |

## Architecture

The application follows the standard Laravel MVC layout, with business rules kept in service classes.

### Project Structure

```text
app/
├── Console/Commands/      reports:generate-daily, reports:purge-old
├── Exceptions/            InsufficientStockException
├── Http/
│   ├── Controllers/       Web controllers (materials, products, orders, reports, users, ...)
│   └── Requests/          Form requests (login)
├── Models/                Eloquent models
├── Providers/             AppServiceProvider (password policy)
├── Services/
│   ├── OrderStockService  BOM expansion, stock checks, locked stock deduction
│   ├── ReportService      PDF report generation, storage and purging
│   ├── TelegramService    Telegram Bot API messages and documents
│   └── OwnershipService   Owner lookup and ownership transfer
└── View/Components/       Blade layout components
config/inventory.php       Report storage/retention and seeder password settings
database/                  Migrations, factories and seeders (roles, permissions, demo users, demo data)
resources/views/           Blade templates
routes/                    web.php, auth.php, console.php (scheduler)
tests/                     Feature and unit tests
```

### BOM Expansion

A product BOM line points at a material. A raw material is used as-is; a composite material is replaced by its components multiplied by the line quantity. `OrderStockService::computeRequirements()` returns the total raw material needed per material, and the same method drives the BOM preview, the stock check and the order snapshot.

For example, in the demo data a 2-Channel Wi-Fi Relay Controller needs one Relay controller PCB assembly, one enclosure, 4 screws and 0.5 m of wire. The PCB assembly is a composite of a bare PCB, an ESP32-WROOM-32E module, a voltage regulator, 2 relays, 3 screw terminals, capacitors, resistors and a USB-C receptacle. An order for 10 controllers is therefore checked and deducted as 20 relays, 30 screw terminals, 10 ESP32 modules, 40 screws, 5 m of wire and so on, never as "10 PCB assemblies".

### Data Model

`units` → `materials` (with `material_components` for composites) → `product_materials` ← `products` → `order_items` → `orders`, plus `stock_logs`, `reports`, `app_notifications` and the Spatie permission tables.

## Getting Started

### Prerequisites

- PHP 8.2 or newer with the extensions required by Laravel (plus `pdo_sqlite` for the tests)
- Composer
- Node.js 18 or newer and npm
- A MySQL database, or SQLite for local development

### Installation

```bash
git clone https://github.com/jafersathikb48/forge-inventory.git
cd forge-inventory

composer install
cp .env.example .env
php artisan key:generate
```

Create an empty MySQL database (for example `forge_inventory`) and set the `DB_*` values in `.env`. For a quick local setup without MySQL, set `DB_CONNECTION=sqlite`, remove the other `DB_*` lines and create an empty `database/database.sqlite` file.

Set `SEEDER_PASSWORD` in `.env`, then create the schema, seed the roles and demo users, link public storage and build the frontend:

```bash
php artisan migrate --seed
php artisan storage:link
npm install
npm run build
```

To try the app with demo data for an electronics assembly line (real-world components such as ESP32 modules, BME280 sensors and relays, two PCB assemblies, two finished products and five of today's orders), also run:

```bash
php artisan db:seed --class=DemoDataSeeder
```

The demo seeder only runs on a database without products, so it never mixes with real data.

### Configuration

Settings are read from `.env` (see `.env.example`).

| Variable | Description |
|---|---|
| `APP_URL`, `APP_TIMEZONE` | Application URL and timezone (the timezone affects daily reports and the scheduler) |
| `DB_*` | Database connection |
| `MAIL_*` | Mail settings used for password reset emails |
| `TELEGRAM_BOT_TOKEN` | Optional. Enables Telegram alerts and report delivery for users with a Telegram chat ID |
| `REPORTS_DISK` | Disk used to store report PDFs (default `local`, which is private) |
| `REPORTS_RETENTION_MONTHS` | Months to keep reports before they are purged (default `6`) |
| `SEEDER_PASSWORD` | Password for the demo accounts. Required in every environment before running the user seeder |

The seeder creates `owner@forge-inventory.local` (Super Admin), `admin@forge-inventory.local` (Admin) and `operator@forge-inventory.local` (Operator). **Change these credentials before using the system for real data.**

## Usage

Start the development server:

```bash
php artisan serve
```

For frontend development with hot reloading, run `npm run dev` in a second terminal.

Open the application and sign in. Typical workflow:

1. Create **Units** and **Materials** (set stock and a low-stock threshold).
2. For composite materials, mark the material as composite and add its **Components**.
3. Create **Products** and configure each product's **BOM**.
4. Place **Orders**; stock is checked and deducted automatically.
5. Review the **Dashboard**, **Notifications** and **Reports**.

### Roles

| Role | Access |
|---|---|
| Operator | View materials, products and the dashboard; place orders and update order status; view reports |
| Admin | Everything an Operator can do, plus manage units, materials, stock, composites, products, BOMs, and generate/download reports |
| Super Admin | Everything an Admin can do, plus user management and ownership transfer |

### Scheduled Tasks

Daily report generation (23:55) and report purging (23:58) are registered in `routes/console.php`. The server must run the Laravel scheduler every minute:

```cron
* * * * * cd /path/to/project && php artisan schedule:run >> /dev/null 2>&1
```

Reports can also be generated manually:

```bash
php artisan reports:generate-daily 2026-01-31
php artisan reports:purge-old
```

Reports created by earlier versions of the application on the public disk can still be downloaded; new reports are written to the private disk.

## Testing

```bash
php artisan test
```

The tests use an in-memory SQLite database (see `phpunit.xml`) and cover authentication, profile updates, BOM expansion and stock deduction, order placement over HTTP, stock edits and additions, role checks on protected routes, owner protection and ownership transfer.

Code style is checked with Laravel Pint:

```bash
vendor/bin/pint --test
```

GitHub Actions runs Pint, the test suite (PHP 8.2 and 8.4), `composer audit`, `npm audit` and the frontend build on every push and pull request.

## Deployment Notes

- Point the web server document root at the `public/` directory.
- Set `APP_ENV=production` and `APP_DEBUG=false`, run `php artisan migrate --force` and `npm run build`.
- Run `php artisan storage:link` so uploaded material images are served.
- Add the scheduler cron entry shown above.

## Limitations

- Composite materials expand one level: a composite's components must be raw materials.
- An order covers a single product.
- Report PDF generation and Telegram delivery have no automated tests.
- The user seeder requires an explicitly configured `SEEDER_PASSWORD`.

## License

Released under the [MIT License](LICENSE).

## Author

**Jafer Sathik B** · [@jafersathikb48](https://github.com/jafersathikb48)
