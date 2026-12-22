# SproutDesk

A web app for running a preschool or daycare: admissions, the attendance register, safe pickup, daily updates for parents, and monthly fees.

**Stack:** PHP 8.3 and MySQL (REST API), Next.js 16 and React 19 (frontend), Node.js (session layer between the two), Docker, GitHub Actions.

![Teacher's register with the pickup check open](docs/screenshots/register.png)

## What it does

| Role | Can do |
| --- | --- |
| Family (no login) | Send an enquiry from the public page |
| Admin | Move enquiries across a board, enrol children, see staffing and fees for the day, create invoices, record payments |
| Teacher | Check children in and out, post meal, nap and activity updates, for their own classrooms only |
| Parent | Read updates, attendance and fees, and control who may collect their child |

| Today | Admissions |
| --- | --- |
| ![Dashboard](docs/screenshots/dashboard.png) | ![Admissions board](docs/screenshots/admissions.png) |

## Run it

With Docker:

```bash
docker compose up --build -d
docker compose exec api php bin/seed.php --yes   # creates the tables and demo data
```

Open http://localhost:3000 and press one of the demo buttons on the sign-in page. All demo names and numbers are invented.

<details>
<summary>Without Docker (PHP 8.3 with pdo_mysql, MySQL 8 or MariaDB 10.11, Node 22)</summary>

```sql
CREATE DATABASE sproutdesk;
CREATE DATABASE sproutdesk_test;
CREATE USER 'sproutdesk'@'localhost' IDENTIFIED BY 'sproutdesk';
GRANT ALL ON sproutdesk.* TO 'sproutdesk'@'localhost';
GRANT ALL ON sproutdesk_test.* TO 'sproutdesk'@'localhost';
```

```bash
cd api
php bin/seed.php --yes
php -S 127.0.0.1:8080 -t public public/index.php

cd web            # in a second terminal
npm install
DEMO_LOGINS=true npm run dev
```

Settings are environment variables: `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD` for the API, and `API_URL`, `DEMO_LOGINS` for the website.
</details>

## How it fits together

```mermaid
flowchart LR
  B[Browser] -- "HTTP-only cookie" --> N[Next.js on Node.js]
  N -- "Bearer token" --> P[PHP API]
  P -- "prepared statements" --> M[(MySQL)]
```

```
api/
  src/routes.php    every endpoint: who may call it and what it accepts
  src/Http/         request, response, router, input validation
  src/Services/     the rules: Admissions, Attendance, Billing, Children, Auth
  database/         schema.sql
  tests/
web/
  src/app/          pages (server components) and the two Node.js route handlers
  src/components/   forms and lists (client components)
  src/lib/          API access, formatting, same-origin check
```

The API uses no framework on purpose. The router, validator and autoloader are small enough to read in a few minutes, and they show what a framework would be doing.

## Problems worth a look

**Two admins enrol a child into the last seat at the same moment.** A plain "count, then insert" lets both through. `Admissions::enrol()` locks the classroom row with `SELECT ... FOR UPDATE`, then counts. The test starts six processes against one seat and expects exactly one to succeed. With the lock removed, all six got in.

**The payment button is pressed twice, or the connection drops halfway.** Each payment form carries one idempotency key. The API returns the first result for a repeated key, so money is counted once.

**A child must leave only with the right person.** The pickup check runs in the API, not only on screen. It reads the current list inside the check-out transaction, so someone a parent has just removed is refused.

**Billing is run twice for a month.** Invoices have a unique key on child and month, and children already billed are skipped. Late fees come from the previous, finished month, so none are missed or charged twice.

**Rupees and floating point.** Amounts are stored as whole paise from the form to the database.

**Someone guesses another child's URL.** One function, `Children::visibleTo()`, decides whose records a user can reach. Anything outside it answers 404, the same as a child that does not exist.

## Security

- Passwords use `password_hash`. Session tokens are random, stored only as SHA-256 hashes, and expire after 12 hours.
- The token lives in an HTTP-only cookie, so page scripts cannot read it.
- Requests that change data must come from the same origin.
- Five failed sign-ins lock an email for 15 minutes.
- Every query with input is a prepared statement. Errors are logged on the server and never shown to the client.
- Enrolments, check-outs, pickup changes and payments are written to an audit log.

## Tests

```bash
php api/tests/run.php     # 24 tests: routing, roles, validation and SQL together, on a real database
cd web && npm test        # 6 tests: money, dates, same-origin check
```

GitHub Actions runs both on every push, using MySQL 8.4, then starts the Docker stack and signs in through it.

## Known limits

- Payments are recorded by staff. There is no payment gateway.
- The sign-in lock is per email, so a stranger could lock someone out for 15 minutes. A limit by IP address would need the website to pass on the visitor's address.
- `schema.sql` builds the database from scratch. A live deployment would need step-by-step migrations.
- Lists are not paginated, which is fine for one centre but not for a chain.

## Author

[@manu9-hm](https://github.com/manu9-hm). Built with help from Claude. Released under the [MIT License](LICENSE).
