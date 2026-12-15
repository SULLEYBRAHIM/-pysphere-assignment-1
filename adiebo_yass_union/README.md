# Adiebo Yass Union management system

Version 2.1.0. A web application for running the union's membership, contributions, welfare, expenses, bank reconciliation, meetings and records. It runs on a stock XAMPP install: PHP 8.1 or newer and MySQL or MariaDB. There is no Composer step and no build step.

## Installing on XAMPP

1. Copy the `adiebo_yass_union` folder into `C:\xampp\htdocs\` (or `/opt/lampp/htdocs/` on Linux).
2. Copy `config.example.php` to `config.php` in the same folder. On a fresh XAMPP the defaults (user `root`, blank password, database `adiebo_yass_union`) work as they are.
3. Start Apache and MySQL from the XAMPP control panel.
4. Open `http://localhost/adiebo_yass_union/` in a browser on the same computer.

The first visit opens the setup wizard. It creates the database if it does not exist, builds the tables and asks for the first administrator account. The wizard only answers requests from the computer itself (127.0.0.1) and only while no user accounts exist. After setup, set `'allow_web_setup' => false` in `config.php`.

If you prefer the command line, from the `adiebo_yass_union` folder:

```
php bin/console.php migrate
php bin/console.php create-admin
```

On Windows XAMPP the PHP binary is `C:\xampp\php\php.exe`.

### Using a dedicated database user

The XAMPP `root` account with no password is fine on a laptop that nobody else touches. On a shared machine, create a MySQL user for the app with a long password and give it rights on the `adiebo_yass_union` database only, then put that user in `config.php`.

## Console commands

| Command | What it does |
|---|---|
| `migrate` | Creates the database if needed and applies new files from `database/migrations/` |
| `status` | Lists applied and pending migrations |
| `create-admin` | Creates an administrator account (asks for name, username and password) |
| `reset-password <username>` | Issues a temporary password that must be changed at next sign-in |
| `unlock <username>` | Clears a lockout after repeated failed sign-ins |
| `seed-demo --yes` | Loads demo officers, members and transactions. Never run this on real data |

## Roles

Each user has one role. The full matrix is in `src/Core/Permissions.php`; that file is the only place permissions are defined.

The administrator manages users and settings and can do everything else. The president confirms payments, approves expenses and reversals, and waives obligations. The treasurer records payments, pays approved expenses, requests reversals and runs bank reconciliation. The secretary keeps the member register, households, meetings, welfare cases, assets, documents and elections, and can raise expense requests. The PRO publishes announcements and can view the register. The auditor reads everything financial, including the ledger and audit log, and changes nothing.

Members can be given a self-service login. A member account sees its own obligations, payments, receipts and the union's announcements, and nothing else. A member can never open another member's receipt.

### Two people for every movement of money

The system enforces these splits; a user holding both permissions still cannot do both halves of one transaction.

- The officer who records a payment cannot confirm it. A receipt number is issued only on confirmation.
- The officer who requests an expense cannot approve it, and an approver cannot also disburse it. Settings can require one, two or three approvals per expense.
- The officer who requests a payment reversal cannot review it.

Because of this, a working installation needs at least two officer accounts with finance rights. A union with only one active officer can use the administrator account as the second person.

## Contributions

Contributions are run as campaigns. Creating a campaign charges every member or household it applies to, and each charge is an obligation with its own balance.

| Type | Who is charged | Amount |
|---|---|---|
| Monthly savings | Each active, eligible member | The savings rate in force for that month (Settings) |
| Project levy | Each active household | GH₵1,000 by default (Settings) |
| Wedding, naming, funeral | Each active, eligible member | GH₵100 by default (Settings) |
| Other | Members or households, chosen per campaign | Entered per campaign |

Only one monthly savings campaign can exist per month. Savings rates are dated, so a rate change applies from its effective month and cannot be back-dated over months that already have a campaign. Members who join later are charged with "Charge new payers" on the campaign page. An obligation with no payments can be waived by the president with a written reason.

Payments are checked against the outstanding balance, pending payments included, so the same debt cannot be paid twice while one payment waits for confirmation. Each payment reference (MoMo transaction ID, bank slip or cash book number) can be used once.

## Accounting model

Every confirmed payment, paid expense and approved reversal posts a balanced double-entry journal entry. Journal entries are never edited or deleted; a mistake is fixed by a reversal, which posts the mirror entry and keeps the original receipt number out of use.

Chart of accounts:

| Code | Account | Type |
|---|---|---|
| 1000 | Cash on hand | Asset |
| 1100 | Mobile money wallet | Asset |
| 1200 | Bank account | Asset |
| 2100 | Member savings held | Liability |
| 3000 | Accumulated fund | Equity |
| 4100 | Project levies | Income |
| 4200 | Welfare contributions | Income |
| 4900 | Other contributions | Income |
| 5100 | Project expenditure | Expense |
| 5200 | Welfare support paid | Expense |
| 5300 | Savings withdrawals and refunds | Expense |
| 5900 | General administration | Expense |

Monthly savings credit 2100, a liability, because the money belongs to the members who saved it. It does not appear as union income. The payment method decides the debit side: cash to 1000, MoMo to 1100, bank to 1200.

Expenses cannot be paid from an account whose ledger balance is lower than the amount.

## Banking

Each bank or MoMo account registered under Banking takes statement lines, typed in or imported as CSV with four columns: date, reference, description, amount (negative for money out). Re-importing the same file is safe because lines whose reference is already on file are skipped. Each statement line is then matched to the payment or expense it records. A matched payment cannot be reversed until it is unmatched.

## Printing

Receipts, payment vouchers, member statements and every report have a print view with the union letterhead. Use the browser's print dialog and choose "Save as PDF" to produce a file. Amounts on receipts and vouchers are also written in words.

## Security

- Passwords need at least 10 characters with upper case, lower case and a digit, and cannot contain the username. They are stored with PHP's `password_hash`.
- Five wrong passwords lock an account for 15 minutes. More than 25 failures from one IP address in 15 minutes blocks that address for the same period.
- Sessions end after 30 minutes without activity (configurable), and the session ID changes at sign-in.
- Every form carries a CSRF token. Pages send a Content Security Policy that allows only the app's own scripts and styles.
- Uploaded documents are stored in `storage/uploads/`, outside the public folder, checked by content type, and served only to signed-in officers.
- CSV exports neutralise text cells that start with `=`, `+`, `-` or `@`, so a spreadsheet will not run them as formulas.
- Every change to money, members or users is written to the audit log with the user, time and IP address.
- Apache `.htaccess` files block direct access to everything except `public/`. If your server ignores `.htaccess` files (`AllowOverride None`), point the document root at `public/` instead.

## Backups

Back up two things: the database and the `storage/uploads/` folder. From the XAMPP shell:

```
mysqldump -u root adiebo_yass_union > backup-2026-12-15.sql
```

Keep copies off the computer that runs the system. Test a restore on another machine at least once.

## Upgrading from version 1

Version 2 is a new system with a new database structure. It does not import data from the old `adiebo_yass_union` tables. Install it into a new database name, then re-enter members and opening balances, or ask for a one-off import script written against your actual old data.

## Tests

```
php tests/run.php
```

The suite creates a separate database named after the configured one with `_test` appended, runs 44 checks against it (money arithmetic, campaign rules, payment and receipt flow, reversals, expense approvals, bank import and matching, lockout, password rules, role limits, ledger balance) and drops it afterwards. The MySQL user in `config.php` needs rights to create and drop that database.

## Project layout

```
public/            web root: index.php front controller, CSS, JS, logo
src/Core/          framework: routing, database, sessions, auth, validation, permissions
src/Services/      business rules: campaigns, payments, reversals, expenses, ledger, banking
src/Controllers/   one controller per module
src/routes.php     every URL with its controller and required permission
views/             PHP templates
database/          SQL migrations
storage/           uploads and logs (not web-accessible)
bin/console.php    command-line tools
tests/run.php      integration tests
```

## Known limits

- The ledger has one bank account (1200). With several bank accounts registered under Banking, each reconciles on its own, but the ledger balance shown is the total of all of them.
- There is no email or SMS. Password resets go through an administrator.
- There is no two-factor sign-in.
- MoMo payments are entered by hand. There is no connection to a mobile money provider's API.
