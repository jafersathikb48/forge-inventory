# Forge Inventory

[![CI](https://img.shields.io/github/actions/workflow/status/jafersathikb48/forge-inventory/ci.yml?branch=main&style=flat-square&label=CI)](https://github.com/jafersathikb48/forge-inventory/actions/workflows/ci.yml) [![License: MIT](https://img.shields.io/badge/License-MIT-yellow?style=flat-square)](LICENSE) ![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?style=flat-square&logo=php&logoColor=white) ![Laravel](https://img.shields.io/badge/Laravel-12-FF2D20?style=flat-square&logo=laravel&logoColor=white) ![Tailwind CSS](https://img.shields.io/badge/Tailwind%20CSS-3-06B6D4?style=flat-square&logo=tailwindcss&logoColor=white) ![PHPUnit](https://img.shields.io/badge/Tests-PHPUnit-3C9CD7?style=flat-square)

A Laravel inventory and order app for small manufacturing setups. When an order comes in, it expands the product's Bill of Materials (BOM) into the raw materials needed, checks them against stock, and deducts everything in one transaction.

The point is to know whether an order can actually be fulfilled before you accept it. Stock checks and deductions run inside a database transaction with row locks, so two orders arriving at once can't oversell the same material, and every stock movement is logged.

The screenshots are from a local run with the demo data (`DemoDataSeeder`). The dashboard shows today's orders by status and the raw materials at or below their low-stock threshold:

<img src="docs/images/dashboard.png" alt="Dashboard with today's order counts, order status chart and low-stock materials chart">

And this is a product BOM with a composite PCB assembly broken down into its components:

<img src="docs/images/bom.png" alt="BOM page for a 2-Channel Wi-Fi Relay Controller showing the relay controller PCB assembly broken down into components">

## What it does

You manage units of measure and materials, each with an image, current stock and a low-stock threshold. A unit can be restricted to whole numbers, and that's enforced for stock, BOM and component quantities.

A composite material (a tray, say) is made of raw materials with a quantity per unit. Components are always raw materials, and a composite's own stock isn't used or counted as low stock. Each product has a BOM listing the materials (raw or composite) it needs per unit, and the BOM screen previews the fully expanded raw-material requirements.

When an order is placed, the BOM is expanded and stock is checked. If any material is short, the order is blocked. If something would end up at or below its threshold, the order goes through with a warning. Otherwise it's placed normally. Orders are also refused if a composite in the BOM has no components, or if the order would need a fraction of a whole-number material.

Stock is read with `lockForUpdate` and deducted in the same transaction as the order, so if anything fails it all rolls back. Manual stock edits use the same lock, are refused if the stock changed after you opened the form, and are logged as adjustments. Every change goes into a stock log.

Orders move through `Received`, `In Progress`, `Completed` and `Dispatched` and can be filtered by status and date. Each order item keeps a snapshot of the BOM requirements used at the time.

Other bits:

- A dashboard with today's orders by status, low-stock materials and the latest orders (Chart.js, bundled with Vite)
- In-app notifications to Admins and Super Admins for blocked orders and low-stock warnings, optionally also sent on Telegram
- A nightly PDF report (or on demand), stored privately and downloadable from the Reports page, optionally sent to Admin and Super Admin Telegram chats. Old reports are purged after a configurable retention period.
- Three roles (Operator, Admin, Super Admin) with granular permissions through Spatie Laravel Permission
- User management for Super Admins. The earliest Super Admin is the owner: they can't be deleted or demoted, only they can edit their own account, and they can hand ownership to another Super Admin. Changing your own email or password needs your current password.

Built with PHP 8.2+ and Laravel 12, spatie/laravel-permission, barryvdh/laravel-dompdf, and Blade with Tailwind CSS 3, Alpine.js, Vite and Chart.js. It uses MySQL by default; SQLite works for local development, and the tests use in-memory SQLite.

## How it works

A BOM line points at a material. A raw material is used as is; a composite is replaced by its components, multiplied by the line quantity. `OrderStockService::computeRequirements()` returns the total raw material needed per material, and that one method drives the BOM preview, the stock check and the order snapshot.

In the demo data, a 2-Channel Wi-Fi Relay Controller needs one Relay controller PCB assembly, one enclosure, 4 screws and 0.5 m of wire. The PCB assembly is a composite of a bare PCB, an ESP32-WROOM-32E module, a voltage regulator, 2 relays, 3 screw terminals, capacitors, resistors and a USB-C receptacle. So an order for 10 controllers is checked and deducted as 20 relays, 30 screw terminals, 10 ESP32 modules, 40 screws, 5 m of wire and so on, never as "10 PCB assemblies".

The tables go `units` → `materials` (with `material_components` for composites) → `product_materials` ← `products` → `order_items` → `orders`, plus `stock_logs`, `reports`, `app_notifications` and the Spatie permission tables.

It's a standard Laravel MVC layout with the business rules in service classes:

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

## Running it

You'll need PHP 8.2 or newer with the extensions Laravel needs (plus `pdo_sqlite` for the tests), Composer, Node.js 18+ with npm, and MySQL or SQLite.

```bash
git clone https://github.com/jafersathikb48/forge-inventory.git
cd forge-inventory

composer install
cp .env.example .env
php artisan key:generate
```

Create an empty MySQL database (e.g. `forge_inventory`) and fill in the `DB_*` values in `.env`. For a quick local setup without MySQL, set `DB_CONNECTION=sqlite`, delete the other `DB_*` lines and create an empty `database/database.sqlite`.

Set `SEEDER_PASSWORD` in `.env`, then create the schema, seed the roles and demo users, link public storage and build the frontend:

```bash
php artisan migrate --seed
php artisan storage:link
npm install
npm run build
```

If you want demo data, there's a seeder for an electronics assembly line: components like ESP32 modules, BME280 sensors and relays, two PCB assemblies, two finished products and five orders for today. It only runs on a database with no products, so it never mixes with real data.

```bash
php artisan db:seed --class=DemoDataSeeder
```

Then `php artisan serve` (and `npm run dev` in a second terminal if you want hot reload) and sign in. The usual flow is: create units and materials with stock and thresholds, mark composites and add their components, create products and set up their BOMs, then place orders and watch stock get checked and deducted. The dashboard, notifications and reports pick it up from there.

### Configuration

Settings are read from `.env` (see `.env.example`):

| Variable | What it does |
|---|---|
| `APP_URL`, `APP_TIMEZONE` | App URL and timezone (the timezone affects daily reports and the scheduler) |
| `DB_*` | Database connection |
| `MAIL_*` | Mail settings for password reset emails |
| `TELEGRAM_BOT_TOKEN` | Optional. Turns on Telegram alerts and report delivery for users with a Telegram chat ID |
| `REPORTS_DISK` | Disk for report PDFs (default `local`, which is private) |
| `REPORTS_RETENTION_MONTHS` | How many months to keep reports (default `6`) |
| `SEEDER_PASSWORD` | Password for the demo accounts. Required in every environment before running the user seeder |

The seeder creates `owner@forge-inventory.local` (Super Admin), `admin@forge-inventory.local` (Admin) and `operator@forge-inventory.local` (Operator). Change these credentials before you put real data in.

### Roles

| Role | Access |
|---|---|
| Operator | View materials, products and the dashboard; place orders and update order status; view reports |
| Admin | Everything an Operator can do, plus manage units, materials, stock, composites, products, BOMs, and generate/download reports |
| Super Admin | Everything an Admin can do, plus user management and ownership transfer |

### Scheduled tasks

The daily report (23:55) and report purge (23:58) are registered in `routes/console.php`, so the server needs to run the Laravel scheduler every minute:

```cron
* * * * * cd /path/to/project && php artisan schedule:run >> /dev/null 2>&1
```

You can also run them by hand:

```bash
php artisan reports:generate-daily 2026-01-31
php artisan reports:purge-old
```

Reports made by older versions on the public disk can still be downloaded. New ones go to the private disk.

## Tests

```bash
php artisan test
vendor/bin/pint --test
```

The tests run on in-memory SQLite (see `phpunit.xml`) and cover authentication, profile updates, BOM expansion and stock deduction, placing orders over HTTP, stock edits and additions, role checks on protected routes, owner protection and ownership transfer. GitHub Actions runs Pint, the tests on PHP 8.2 and 8.4, `composer audit`, `npm audit` and the frontend build on every push and pull request.

## Deploying

Point the web server's document root at `public/`. Set `APP_ENV=production` and `APP_DEBUG=false`, then run `php artisan migrate --force`, `npm run build` and `php artisan storage:link` (so uploaded material images are served), and add the scheduler cron entry above.

## Limitations

- Composites only go one level deep: a composite's components have to be raw materials.
- An order covers a single product.
- PDF report generation and Telegram delivery don't have automated tests.
- The user seeder needs `SEEDER_PASSWORD` to be set explicitly.

## License

[MIT](LICENSE). Made by [Jafer Sathik B](https://github.com/jafersathikb48).
