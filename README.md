<div align="center">

# Forge Inventory

**A Laravel inventory and order-management app that expands each product's Bill of Materials into raw materials and deducts stock transactionally when orders are placed.**

[![License: MIT](https://img.shields.io/badge/License-MIT-yellow?style=flat-square)](LICENSE) ![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?style=flat-square&logo=php&logoColor=white) ![Laravel](https://img.shields.io/badge/Laravel-12-FF2D20?style=flat-square&logo=laravel&logoColor=white) ![Tailwind CSS](https://img.shields.io/badge/Tailwind%20CSS-3-06B6D4?style=flat-square&logo=tailwindcss&logoColor=white) ![PHPUnit](https://img.shields.io/badge/Tests-PHPUnit-3C9CD7?style=flat-square)

[Overview](#overview) · [Features](#features) · [Architecture](#architecture) · [Getting Started](#getting-started) · [Usage](#usage) · [Roles](#roles) · [Deployment](#deployment-notes)

</div>

---

## Overview

Manufacturing-style businesses need to know whether an order can be fulfilled before it is accepted. Forge Inventory expands a product's Bill of Materials (BOM) into the raw materials it needs, checks that stock against what is available, and records every stock movement.

Stock checks and deductions run inside a database transaction with row locks, so concurrent orders cannot oversell the same material.

## Features

| Area | Capability |
|---|---|
| **Materials and units** | Manage units of measure and materials with an image, current stock and a low-stock threshold. |
| **Composite materials** | A composite material (for example a tray) is built from raw materials with a quantity per unit. Components are always raw materials. |
| **Product BOM** | Each product lists the materials (raw or composite) and the quantity needed per unit. The BOM screen previews the fully expanded raw-material requirements. |
| **Order placement** | Expands the BOM and checks stock, then blocks the order if any material is short, places it with a warning if any material ends at or below its threshold, or places it normally. |
| **Transactional stock control** | Stock is read with `lockForUpdate` and deducted in the same transaction as the order, so a failure rolls everything back. Every change is written to a stock log. |
| **Order tracking** | Orders move through `Received`, `In Progress`, `Completed` and `Dispatched`, and can be filtered by status and date. Each order item keeps a snapshot of the BOM requirements used at the time. |
| **Dashboard** | Today's orders by status, low-stock materials and latest orders, with charts rendered by Chart.js. |
| **Notifications** | Blocked orders and low-stock warnings create in-app notifications for Admin and Super Admin users, with optional Telegram delivery. |
| **Daily reports** | A PDF report is generated every night (or on demand), stored privately and downloadable from the Reports page. Optionally the PDF is sent to Admin and Super Admin Telegram chats. Old reports are purged after a configurable retention period. |
| **Role-based access** | Three roles (Operator, Admin, Super Admin) backed by granular permissions via Spatie Laravel Permission. |
| **Users and ownership** | Super Admins manage users. The earliest Super Admin is the owner, cannot be deleted or demoted, and can transfer ownership to another Super Admin. |

<!--
SCREENSHOTS: add your own images to docs/images/, then remove the comment markers
around this block. Log in with a seeded demo account and use sample data only.

## Screenshots

| Dashboard | Product BOM preview |
|---|---|
| <img src="docs/images/dashboard.png" alt="Dashboard with today's orders, low-stock materials and charts"> | <img src="docs/images/product-bom.png" alt="BOM screen showing expanded raw-material requirements"> |

| Order blocked for insufficient stock | Daily PDF report |
|---|---|
| <img src="docs/images/order-blocked.png" alt="Order placement blocked because a material is short"> | <img src="docs/images/daily-report.png" alt="Generated daily report PDF"> |
-->

## Tech Stack

| Area | Tools |
|---|---|
| Language and framework | PHP 8.2+, Laravel 12 |
| Authorization | spatie/laravel-permission |
| PDF generation | barryvdh/laravel-dompdf |
| Frontend | Blade, Tailwind CSS 3, Alpine.js, Vite, Chart.js (CDN) |
| Database | Any database supported by Laravel (SQLite by default; MySQL, MariaDB, PostgreSQL and SQL Server are configured in `config/database.php`) |
| Testing | PHPUnit |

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
database/                  Migrations, factories and seeders (roles, permissions, demo users)
resources/views/           Blade templates
routes/                    web.php, auth.php, console.php (scheduler)
tests/                     Feature and unit tests
```

### BOM Expansion

A product BOM line points at a material. A raw material is used as-is; a composite material is replaced by its components multiplied by the line quantity. `OrderStockService::computeRequirements()` returns the total raw material needed per material, and the same method drives the BOM preview, the stock check and the order snapshot.

### Data Model

`units` → `materials` (with `material_components` for composites) → `product_materials` ← `products` → `order_items` → `orders`, plus `stock_logs`, `reports`, `app_notifications` and the Spatie permission tables.

## Getting Started

### Prerequisites

- PHP 8.2 or newer with the extensions required by Laravel
- Composer
- Node.js and npm
- A database supported by Laravel

### Installation

```bash
git clone https://github.com/jafersathikb48/forge-inventory.git
cd forge-inventory

composer install
cp .env.example .env
php artisan key:generate
```

Configure the database in `.env`. For the default SQLite setup, create the database file first:

```bash
touch database/database.sqlite
```

Then create the schema, seed the roles and demo users, link public storage and build the frontend:

```bash
php artisan migrate --seed
php artisan storage:link
npm install
npm run build
```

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
| `SEEDER_PASSWORD` | Password for the demo accounts. Required when seeding in production; if unset in other environments the seeder uses `password` |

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

The tests use an in-memory SQLite database (see `phpunit.xml`) and cover authentication, profile updates and the BOM expansion and stock deduction logic in `OrderStockService`.

## Deployment Notes

- Point the web server document root at the `public/` directory.
- Set `APP_ENV=production` and `APP_DEBUG=false`, run `php artisan migrate --force` and `npm run build`.
- Run `php artisan storage:link` so uploaded material images are served.
- Add the scheduler cron entry shown above.

## Limitations

- Dashboard charts load Chart.js from a CDN, so they need internet access.
- Automated tests cover authentication, profile updates and the BOM and stock logic; reports, notifications and Telegram delivery have no automated tests.
- The seeded demo accounts use a shared demo password unless `SEEDER_PASSWORD` is set.

## License

Released under the [MIT License](LICENSE).

## Author

**Jafer Sathik B** · [@jafersathikb48](https://github.com/jafersathikb48)
