# Tetrem Health Centre duty roster

A web system for planning, publishing and printing the monthly nurses' duty roster at Tetrem Health Centre, Ashanti Region. It replaces the paper sheet (Name, Rank, days 1–31, M / A / N / X) with a grid the in-charge fills in on screen, checks against basic rest rules, and prints on the same layout.

Built with PHP 8, MySQL/MariaDB (managed through phpMyAdmin), HTML, CSS and plain JavaScript. No frameworks, no Composer, nothing to download at run time, so it works on a clinic laptop with XAMPP and no internet.

![Roster grid](docs/roster.png)

## Download

The complete system, ready to unzip into XAMPP's `htdocs` folder, is in [downloads/tetrem-duty-roster-v1.0.zip](../downloads/tetrem-duty-roster-v1.0.zip). It includes the database file and the PDF user manual.

## What it does

**For the in-charge (admin)**
- Month grid like the paper roster. Click a cell and type `M`, `A`, `N`, `X` or `L` (or use the buttons); the cursor moves to the next day so a row can be typed straight across. Shift-click picks a run of days, Ctrl-click adds single cells, Delete clears. Each change saves immediately.
- Totals per person (mornings, afternoons, nights, offs, leave, hours) and a coverage row per shift under the grid. Days below the minimum turn red.
- **Auto-fill**: drafts the month for you. It respects approved leave, gives nights in blocks of 3 followed by 2 rest days, keeps every shift at its minimum, caps people at 6 days in a row and 5 in any 7, and spreads the remaining duty days evenly. Cells you have already typed are left alone; *Regenerate all* starts over.
- **Copy last month** repeats the previous month's pattern into empty days.
- **Checks** list anything that breaks a rule: short shifts, night followed by a day shift, too many days in a row, duty on a leave day.
- **Publish** with the HOD's name. Staff only see a month once it is published.
- Print view on A4 landscape with the legend and HOD signature line, and CSV download that opens in Excel.
- Staff records (name, rank, staff number, unit, phone), leave approval, workload report with hours per person, activity log, user logins, and settings for shift times, minimum staff per shift, units and the rest rules.

**For staff**
- Their own month as a calendar with shift times, the full published roster, today's and tomorrow's duty list on the dashboard, and leave requests.

## Installing on XAMPP (Windows)

1. Install [XAMPP](https://www.apachefriends.org/) and start **Apache** and **MySQL** from the XAMPP Control Panel.
2. Copy the `tetrem-duty-roster` folder into `C:\xampp\htdocs\`.
3. Open http://localhost/phpmyadmin, click **Import**, choose `database/tetrem_duty_roster.sql`, and press **Import**. This creates the `tetrem_roster` database with the staff and the November 2026 roster.
4. If your MySQL root user has a password, put it in `config/config.php` (`DB_PASS`).
5. Open http://localhost/tetrem-duty-roster and sign in.

| Username | Password | Role |
|---|---|---|
| `admin` | `Tetrem@2026` | In-charge (full access) |
| `nancy` | `staff123` | Staff (linked to Nancy Adomaa) |

Both accounts must choose a new password at first sign-in. Create logins for the other staff under **Users**.

On Linux the same works with Apache or Nginx + PHP-FPM; the database settings can also come from the environment variables `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`. For a quick test without Apache: `php -S localhost:8000` inside the folder.

The full user manual (PDF, with screenshots) is in [docs/Tetrem_Health_Centre_Duty_Roster_MIS_User_Manual.pdf](docs/Tetrem_Health_Centre_Duty_Roster_MIS_User_Manual.pdf).

## Monthly routine

1. **Roster → next month → Auto-fill empty days.**
2. Adjust by hand: click cells and type codes. Read the *Checks* box and fix anything under *Must fix*.
3. Type the HOD's name and press **Publish**.
4. **Print view → Print**, sign it, and pin it on the notice board.
5. During the month, approve leave under **Leave**. Approval writes `L` on those days; look at the roster afterwards in case a shift is now short.

## Shift codes

| Code | Shift | Default time | Hours |
|---|---|---|---|
| M | Morning | 7:30 am – 2:00 pm | 6.5 |
| A | Afternoon | 2:00 pm – 8:00 pm | 6 |
| N | Night | 8:00 pm – 7:30 am | 11.5 |
| X | Off duty | | |
| L | On leave | | |

Times, hours, colours and the minimum number of staff per shift are set under **Settings**, and extra codes can be added there (for example `D` for a straight day shift).

## About the seed data

The twelve names and the November 2026 roster were typed from a photo of the handwritten sheet. Some surnames were hard to read (Offin, Ababio, Hedzah, Ampofo, Ofosu, Agyeiwaa, Amponsah, Boadi in particular) and a few overwritten cells were a judgement call. Check them under **Staff** and on the November roster, and fill in the ranks, which the paper sheet left blank.

## Files

```
tetrem-duty-roster/
├── index.php            redirects to dashboard or login
├── login.php, logout.php, account.php
├── dashboard.php        today / tomorrow on duty, alerts
├── roster.php           month grid, auto-fill, publish, checks
├── roster_print.php     printable A4 sheet
├── export.php           CSV download
├── my_roster.php        one person's month as a calendar
├── staff.php, leave.php, reports.php, settings.php, users.php
├── api/roster_cell.php  saves grid edits (JSON)
├── includes/            database, login, helpers, roster rules and generator
├── config/config.php    database settings
├── assets/css, assets/js
└── database/tetrem_duty_roster.sql   import this in phpMyAdmin
```

## Security notes

Passwords are stored with `password_hash` (bcrypt). Every form and the grid API carry a CSRF token, all SQL uses prepared statements, output is escaped, sign-in is throttled after five failures, and the `config`, `includes` and `database` folders are blocked by `.htaccess` on Apache. Change the default passwords before putting it on a network other people can reach.
