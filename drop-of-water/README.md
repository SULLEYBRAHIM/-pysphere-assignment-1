# DROP OF WATER

*Every Drop Counts, Every Saving Matters.*

A daily susu savings system for Ghana: members, daily and advance contributions, expiry dates,
withdrawals, receipts, statements, reminders and reports. PHP 8.0+, MySQL 8 or MariaDB 10.4+,
no framework. Everything it needs is in this folder; you do not need Composer or Node.

## Install on XAMPP (Windows)

1. Install XAMPP with PHP 8.0 or newer. Start **Apache** and **MySQL** in its control panel.
2. Copy this whole folder to `C:\xampp\htdocs\drop-of-water`.
3. Open <http://localhost/phpmyadmin>, choose **Import**, pick
   `database/drop_of_water_db.sql` and press **Import**. It creates `drop_of_water_db` itself.
4. Open <http://localhost/drop-of-water>. The setup page appears.
5. The page asks for a setup code. Open `storage/setup-code.txt` in the project folder and copy it.
   This proves you control the computer, so nobody else on the network can claim the system first.
6. Fill in your details. You are now the Super Administrator, and the setup page is closed for good.

Then, in this order: **Settings** (name, logo, daily amount, working days, withdrawal rules),
**Staff** (add collectors), **Members** (register your first member).

If MySQL has a password, copy `config/config.local.example.php` to `config/config.local.php` and
put it there.

### Look around first with demonstration data

Import `database/drop_of_water_demo.sql` instead of the file in step 3 and skip setup, or tick
*Load demonstration data* on the setup page. The setup page is better: it builds the five months
of payments up to today, while the SQL file ends on the day it was made (22 December 2026), so
members in it fall overdue as time passes.

| Sign in as | Username | Password |
| --- | --- | --- |
| Super Administrator (SQL file only) | `superadmin` | `DropDemo2026` |
| Administrator | `a.mensah` | `DropDemo2026` |
| Collector | `k.boateng`, `f.abdulai`, `e.addo` | `DropDemo2026` |
| Member | `DOW-2026-0001` to `DOW-2026-0024` | `DropDemo2026` |

These passwords are public. Before real use, drop the database and import the clean file.

## Linux or a web host

Give the web server write access to `storage/`. Best is a virtual host whose document root is
`public/`. In a subfolder, Apache needs `mod_rewrite` and `AllowOverride All`; the `.htaccess`
files then keep every other folder private. On Nginx, use `public/` as the root and send requests
for files that do not exist to `index.php`.

For anything beyond one office computer, use HTTPS and a database user of its own instead of
`root`. It needs these rights on `drop_of_water_db`: SELECT, INSERT, UPDATE, DELETE, CREATE, DROP,
ALTER, INDEX, REFERENCES, TRIGGER.

## How contributions are worked out

The code is in `app/Services/CoverageEngine.php`; it has no database or web code in it.

- Days covered = whole days the money buys at the member's daily amount. GH₵10 a day and GH₵100
  paid is 10 days. Paid from 2 February 2027, that expires on 11 February and the next payment is
  due on 12 February.
- Money left over is kept as credit and joins the next payment.
- A payment always fills the oldest unpaid day first, then continues forward. An advance payment
  starts the day after the current expiry, so no day is ever paid twice.
- A new daily amount applies from its start date. Days already paid keep the amount they were paid at.
- Months are calendar months: from 31 January, one month ends in February. Leap years are covered.
- There are no penalties for late days.
- Withdrawing does not remove days already covered.
- Working days and holidays set under Settings are skipped, if you turn that on.

An approved transaction cannot be deleted, even in phpMyAdmin: a database trigger refuses it.
Corrections are reversals, which free the days again and stay in the history with their reason.

## Automatic reminders

One small program queues the day's reminders, sends waiting messages and makes the daily backup.
Let Windows run it every 15 minutes:

1. Open **Task Scheduler** and choose **Create Task**. Name it `Drop of Water`, and select
   *Run whether user is logged on or not*.
2. **Triggers > New**: *Daily*, *Repeat task every 15 minutes*, *for a duration of 1 day*.
3. **Actions > New > Start a program**: `C:\xampp\htdocs\drop-of-water\cron\run.bat`.

If XAMPP is not in `C:\xampp`, change the path inside `cron/run.bat`. On Linux:

    */15 * * * * php /var/www/drop-of-water/cron/run.php >> /var/www/drop-of-water/storage/logs/cron.log 2>&1

The Reminders page shows when it last ran, and *Run now* does the same by hand. Running it twice
never sends the same reminder twice. Wording, days and channels are set on that page.

## SMS, WhatsApp and email

In-app notifications work at once. The other channels are off until you add an account of your own
under **Settings > Messaging**, then press *Send test*:

| Channel | Choices |
| --- | --- |
| SMS | Arkesel (Ghana), Twilio, or any HTTPS gateway that accepts JSON |
| WhatsApp | WhatsApp Cloud API (Meta), Twilio |
| Email | Any SMTP server |

*Test log* writes messages to `storage/logs/messages.log` and sends nothing. API keys are stored
encrypted. WhatsApp only delivers free text to people who wrote to you in the last 24 hours;
outside that window Meta wants an approved template.

Password reset by email needs the email channel. Without it, an administrator resets a password
from the Staff or Member page.

## Backups

The Super Administrator makes, downloads and restores backups on the **Backups** page. A restore
asks for the password and saves a safety copy first. Copy two things to another device regularly:

- the backup files, from `storage/backups`
- `storage/app.key`. Without it a backup cannot be restored on another installation, and saved API
  keys cannot be read.

Member photos and the logo are in `storage/uploads` and are not inside the database backup.

## Member handbook

`public/assets/docs/member-handbook.pdf` is a 28-page book for members, ready to print. Signed-in
members open it from **Handbook (PDF)** in their menu. To use your own version, replace the file and
keep the name.

## Roles

A Super Administrator can do everything. An Administrator runs daily work, approvals and
withdrawals. A Collector sees only their own members. A Member sees only their own account.
**Roles and access** changes what administrators and collectors may do.

## Tests

    php tests/engine.php
    php tests/integration.php

The first covers the date arithmetic: month ends, year ends, leap years, partial payments,
advances, arrears. The second runs every service against a database called `drop_of_water_test`,
which it creates and drops; it refuses any database without `test` in its name.
On Windows use `C:\xampp\php\php.exe` in place of `php`.

## Folders

    app/Core          router, database, sign-in, CSRF, validation, money and dates
    app/Models        members and users
    app/Services      the rules: contributions, withdrawals, reminders, reports, backups
    app/Controllers   one class per area; app/routes.php lists every address and its permission
    app/Views         pages
    config            settings for the database connection
    cron              the scheduled task
    database          installation and demonstration SQL
    public            the only folder the browser can reach
    storage           uploads, backups, logs, keys (must be writable)
    vendor            PHPMailer, tFPDF, php-qrcode

## When something is wrong

- **"Access denied" or a database error page**: MySQL is stopped, or the password in
  `config/config.local.php` is wrong.
- **404 on every page but the first**: `mod_rewrite` is off, or `AllowOverride` is not `All`.
- **Locked out after wrong passwords**: wait 15 minutes. If the password is forgotten,
  have an administrator reset it meanwhile.
- **QR codes open the wrong address**: set *System address* in Settings to the one members use.
- **Anything else**: read `storage/logs/php-error.log`.
