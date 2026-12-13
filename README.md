# Motorcycle Repair Shop: Job Order, Inventory and Service Reminder System

A web-based system for a motorcycle repair shop, built with **Laravel 13** and **PostgreSQL**
(local PostgreSQL for development, **Supabase** for production).
It records customers, motorcycles and job orders, keeps the spare-parts inventory, and estimates
when each motorcycle is next due for service.

Made for **COMP 016 (Web Development)** and **COMP 018 (Database Administration)** final projects.

> The due date is a **rule-based estimate** (manufacturer interval + the rider's own average
> kilometers per day). It does not use AI or machine learning, and the odometer is typed in by
> the shop staff at every job order (no CAN bus reading).

---

## 1. What you need

| Software | Version | Notes |
|---|---|---|
| PHP | 8.3 or newer | The `pdo_pgsql` and `pgsql` extensions must be **enabled** (see Troubleshooting) |
| Composer | 2.x | |
| PostgreSQL | 14 or newer | Tested on 16. The `psql` command must work in your terminal |
| Git Bash | any | Windows only. The backup/restore scripts are `bash` scripts |
| Supabase account | free plan | Only for the production environment (section 7) |

## 2. Setup (about 5 minutes)

Open a terminal in this folder.

```bash
# 1. Install the PHP packages
composer install

# 2. Create the database roles and the databases (run as the PostgreSQL superuser)
#    IMPORTANT: use psql. The script uses psql commands (\gexec, \connect),
#    so it will NOT run in the pgAdmin query tool.
psql -U postgres -f database/sql/00_bootstrap.sql

# 3. Create your .env and the app key
cp .env.example .env            # Windows cmd: copy .env.example .env
php artisan key:generate

# 4. Build the tables and load the demo data (the COMP 016 "migrate:fresh --seed" check)
php artisan migrate:fresh --seed

# 5. Run it
php artisan serve               # open http://localhost:8000
```

### Demo accounts (password for all: `password`)

| Email | Role | Can do |
|---|---|---|
| `admin@motorshop.test` | admin | Everything: delete records, manage parts, stock and staff accounts |
| `mechanic1@motorshop.test` | mechanic | Add and edit customers, motorcycles and **their own** job orders |
| `mechanic2@motorshop.test` | mechanic | Same as above |

You can also create a new account at `/register`. Public registration always creates a **mechanic**.
Set `ALLOW_REGISTRATION=false` in `.env` to close it (then only an admin creates accounts, on the Staff page).

## 3. Run the tests

```bash
composer test
```

91 PHPUnit tests (feature and unit tests). They use the separate database `motorshop_test`
(created by step 2), so your demo data is never touched.

## 4. What the system does

**Job orders (two stages)**
- **Intake:** when a motorcycle arrives, only the motorcycle, date, odometer and complaint are recorded. It starts as **Pending**.
- If the motorcycle or the customer is new, the job order form links to **+ New customer / + Add a motorcycle** and comes back with it already selected. On the motorcycle form, the Owner and Model lists also have **+ New ...** options (a new model gets the standard service intervals of its type).
- **Work and billing (Edit):** status, labor, payment and the services done. A **live bill summary** shows the parts, labor, grand total and balance, with a **Paid in full** button. Work that is not in the list can be typed under **Other work done** and is added to the list for next time.
- **Parts** are added on the job order page. The total is calculated by a database view, never stored.
- **Payments:** Paid / Partial / Unpaid. A job order can only be **released** when fully paid.
- **Status timeline:** every status change is logged by a database trigger, with who and when.
- **Printable receipt** with the charges, balance and the customer's next service dates.

**Inventory**
- Stock goes down automatically when a part is added to a job order, and is returned when it is removed (database trigger).
- **Stock history:** every delivery, use, return and adjustment is logged (`stock_movements`). Deliveries use **Stock in** on the part's page, so a saved edit form can never overwrite the stock.
- Low-stock alert when a part reaches its reorder level.

**Service reminders**
- The dashboard shows which services are **Overdue**, **Due soon** (within 14 days) or **OK**. The summary cards are clickable and open the matching list.
- Staff can **mark a reminder as contacted** (call, SMS, Messenger, walk-in) and **copy a ready-made SMS**.
- The **Reports** page compares the estimated due date with the date the customer actually came back, and shows a 12-month sales chart.

**Roles:** admins can do everything; mechanics can only change their own job orders, and not after release (checked in the controller **and** again in PostgreSQL with row level security).

### How the next due date is computed

For each service type (for example Change Oil, every 3,000 km or 3 months):

```
mileage due      = odometer at last service + interval_km
time due         = date of last service + interval_months
average km/day   = (last odometer - first odometer) / days between first and last visit
mileage date     = date of latest visit + (km remaining / average km per day)
next due date    = the EARLIER of mileage date and time due
```

If a motorcycle has fewer than two visits, a default of 20 km/day is used and the page says so.
The code is in `app/Services/ServiceDueCalculator.php` (plain PHP, no database), with its own unit tests.

> The service intervals in `database/seeders/data/catalog.php` are sample values. Confirm them
> with the owner's manual of each model and with the shop's mechanic.

## 5. Project map

```
app/Models/                 Eloquent models ($fillable, relationships)
app/Http/Controllers/       One controller per resource (validation lives here)
app/Http/Middleware/        EnsureRole (admin check), SetDatabaseSession (tells PostgreSQL who is logged in)
app/Services/               ServiceDueCalculator (the rules), ServiceDueReport (connects them to the database)
routes/web.php              All routes, grouped by guest / auth / admin
resources/views/            Blade pages (layout, dashboard, customers, motorcycles, job orders, parts, users, reports)
database/migrations/        13 migrations for this project (schema, constraints)
database/sql/               Plain SQL for COMP 018 (see section 6)
database/seeders/           Roles, catalog (models, intervals, parts) and fictional demo data
scripts/                    backup.sh, restore.sh, restore_test.sh
docs/                       erd.png / erd.mmd, EXPLAIN and privilege demo outputs, DEFENSE_NOTES.md
tests/                      PHPUnit tests
```

ERD: [`docs/erd.png`](docs/erd.png) (zoomable version: [`docs/erd.svg`](docs/erd.svg)). Crow's foot notation, generated from the migrated database with Graphviz (orthogonal lines).
## 6. COMP 018: database administration

| Topic | Where | How to show it |
|---|---|---|
| Normalization, keys, relationships | `database/migrations/`, `docs/erd.png` | Open the ERD. Models are in a catalog table, not repeated text; many-to-many through `job_order_services`; composite PK; unique and CHECK constraints |
| Indexes and EXPLAIN | `database/sql/03_explain_demo.sql`, `docs/explain_output.txt` | `psql -U shop_owner -d motorshop -f database/sql/03_explain_demo.sql` |
| Function and trigger | `database/sql/01_db_objects.sql` | `fn_adjust_part_stock()` + trigger `trg_job_order_parts_stock` |
| View | `database/sql/01_db_objects.sql` | `v_job_order_totals` |
| Audit triggers | `database/sql/05_upgrades.sql` | Stock movements log + `trg_job_orders_status_log` (job order timeline) |
| Roles and privileges | `database/sql/00_bootstrap.sql`, `02_privileges.sql`, `04_privilege_demo.sql` | Four roles with different rights; `docs/privilege_demo_output.txt` |
| Row level security | `database/sql/01_db_objects.sql` | Policies on `job_orders`; the demo shows mechanic vs admin |
| Backup | `scripts/backup.sh` | `bash scripts/backup.sh` |
| Restore is proven | `scripts/restore_test.sh` | `bash scripts/restore_test.sh` (ends with `RESTORE PROVEN`) |
| Laravel connection | `.env`, `.env.production`, `config/database.php` | Local PostgreSQL and Supabase (section 7) |
| Separate environments | `.env` (local) / `.env.production` (Supabase) | `php artisan migrate:status` and `php artisan migrate:status --env=production` show the same 13 migrations |

The four database roles (local):

| Role | Purpose | Can |
|---|---|---|
| `shop_owner` | Owns the tables, runs migrations | Everything in `motorshop` |
| `shop_app` | The running web app (least privilege) | SELECT / INSERT / UPDATE / DELETE only, no DDL |
| `shop_readonly` | Reports | SELECT only; cannot read `users.password` |
| `shop_backup` | Backup and restore scripts only | Reads every row (bypasses RLS) |

To run the web app as the least-privilege user, set `DB_USERNAME=shop_app` and
`DB_PASSWORD=app_pass_123` in `.env` **after** running the migrations.

The passwords in `00_bootstrap.sql` and `.env.example` are for classroom use only. Change them for real use.

## 7. Production: Supabase

| | Local (development) | Production |
|---|---|---|
| Settings file | `.env` | `.env.production` (never committed, it is in `.gitignore`) |
| Database | Your own PostgreSQL | Supabase (hosted PostgreSQL) |
| Build the tables | `php artisan migrate:fresh --seed` | `php artisan migrate:fresh --seed --env=production` |
| Run the app | `php artisan serve` | PowerShell: `$env:APP_ENV="production"; php artisan serve` |
| Back to local | | PowerShell: `Remove-Item Env:APP_ENV` |

`.env.production` settings (Supabase dashboard → **Connect** → **Session pooler**):

```env
APP_ENV=production
APP_DEBUG=false
DB_CONNECTION=pgsql
DB_HOST=aws-0-<region>.pooler.supabase.com
DB_PORT=5432
DB_DATABASE=postgres
DB_USERNAME=postgres.<project-ref>
DB_PASSWORD=<your Supabase database password>
DB_SSLMODE=require
```

Why these choices:
- **Session pooler, not transaction pooler.** Row level security uses `set_config('app.user_id', ...)` for the whole session. A transaction pooler may give the next query a different connection, which would lose the setting.
- **`DB_SSLMODE=require`:** the connection to Supabase goes over the internet, so it is always encrypted.
- **`APP_DEBUG=false`:** users never see error details (file paths, SQL).
- **Data API closed.** Supabase exposes the `public` schema through its REST API to the `anon` and `authenticated` roles. This app does not use that API (everything goes through Laravel), so their access was revoked in the Supabase SQL Editor:

```sql
REVOKE ALL ON ALL TABLES    IN SCHEMA public FROM anon, authenticated;
REVOKE ALL ON ALL SEQUENCES IN SCHEMA public FROM anon, authenticated;
REVOKE ALL ON ALL FUNCTIONS IN SCHEMA public FROM anon, authenticated;
ALTER DEFAULT PRIVILEGES FOR ROLE postgres IN SCHEMA public REVOKE ALL ON TABLES    FROM anon, authenticated;
ALTER DEFAULT PRIVILEGES FOR ROLE postgres IN SCHEMA public REVOKE ALL ON SEQUENCES FROM anon, authenticated;
ALTER DEFAULT PRIVILEGES FOR ROLE postgres IN SCHEMA public REVOKE ALL ON FUNCTIONS FROM anon, authenticated;
```

On Supabase, `00_bootstrap.sql` is **not** used: Supabase creates the database, and its `postgres` user is not a superuser.
The triggers, the view, the RLS policies and the constraints still come from the migrations, so they are the same on both.

## 8. Security (COMP 016)

| Threat | Protection |
|---|---|
| CSRF | `@csrf` token in every form; a missing or wrong token gives error 419 |
| XSS | Blade `{{ }}` escapes output (`htmlspecialchars`); no `{!! !!}` on user input |
| SQL injection | Eloquent and the query builder use parameter binding; raw SQL uses `?` placeholders |
| Mass assignment | `$fillable` on every model; a mechanic's `mechanic_id` is removed in `update()` |
| Access control | `auth` and `role:admin` middleware, `canBeEditedBy()`, and RLS in PostgreSQL |
| Passwords and sessions | Hashed passwords (`'hashed'` cast); `session()->regenerate()` on login |

## 9. Troubleshooting

- **`could not find driver`**: open `php.ini` and remove the `;` before `extension=pdo_pgsql` and `extension=pgsql`, then restart the terminal.
- **`psql` is not recognized** (Windows): add PostgreSQL's `bin` folder (for example `C:\Program Files\PostgreSQL\16\bin`) to PATH.
- **`password authentication failed for user "shop_owner"`**: you skipped step 2, or `.env` has a different password than `00_bootstrap.sql`.
- **`password authentication failed for user "postgres"`** (Supabase): the password in `.env.production` is not the database password. Reset it in Supabase (Project Settings → Database) using letters and numbers only.
- **`permission denied` after switching to `shop_app`**: run `psql -U shop_owner -d motorshop -f database/sql/02_privileges.sql` again (needed whenever a table is added).
- **Tests say the database does not exist**: step 2 creates `motorshop_test`; run it again (it is safe to repeat).
- **Backup script says `pg_dump: command not found`**: PostgreSQL's `bin` folder is not in PATH (see above).
- **Production is slower than local**: normal. Every query travels to the Supabase server and back.