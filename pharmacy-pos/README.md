# Pharmacy POS

A point-of-sale system for a pharmacy or drug store. Plain HTML, CSS, JavaScript, PHP and MySQL: no framework, no build step, and nothing loaded from the internet, so it runs on a shop PC that is offline.

## Install with XAMPP

1. Copy the `pharmacy-pos` folder into `C:\xampp\htdocs\`.
2. Start Apache and MySQL in the XAMPP control panel.
3. Open <http://localhost/phpmyadmin>, click Import, and import `database/pharmacy_pos.sql`. It creates the `pharmacy_pos` database.
4. To try it with sample medicines, also import `database/demo_data.sql`. Skip this on a real shop's database.
5. Open <http://localhost/pharmacy-pos/>.

XAMPP's default MySQL login (`root`, no password) works as is. For anything else, copy `config.local.example.php` to `config.local.php` and edit it. Set `timezone` there too: it decides which day a sale falls on and when a batch expires.

Needs PHP 8.0 or newer with `pdo_mysql` and `mbstring`, and MySQL 8 or MariaDB 10.4+.

| Login | Password | Role | Comes from |
|---|---|---|---|
| `admin` | `admin123` | Administrator, must change password at first login | `pharmacy_pos.sql` |
| `pharmacist` | `pharma123` | Pharmacist | `demo_data.sql` |
| `cashier` | `cashier123` | Cashier | `demo_data.sql` |

## Upgrading

If you imported `pharmacy_pos.sql` before pictures and transaction IDs existed, export a backup and then import `database/upgrade_2.sql` once. It keeps your data and gives old sales their IDs.

## Pictures

Add a photo on a medicine's page (JPG, PNG or WebP). Until then the system draws a labelled box, bottle, tube or sachet from the medicine's name and form. Photos go in `uploads/`, so back that folder up with the database, and make sure the web server can write to it. With PHP's `gd` extension on, photos are shrunk to 600 px and phone photos turned upright; in XAMPP, remove the `;` before `extension=gd` in `php.ini`.

## Transaction IDs

`TXN-20261222-000017-42` is a sale: date, running number, two check digits. Refunds use `RFD-`. The check digits catch a mistyped ID. Every receipt has the ID as a barcode; scan it into the search box on the Sales page to open that sale.

Receipts are laid out for 80 mm paper. Set the logo, address, tax ID and return policy in Settings.

## First day

Fill in Settings, add suppliers and medicines, then use Purchases > Receive stock. Stock only exists as batches with an expiry date, so a new medicine shows 0 until a delivery is recorded. Open your cash drawer, and sell.

At the till: F2 search, F4 take payment, F8 hold. A USB barcode scanner that types the code and presses Enter works without setup.

## Rules it enforces

- The batch that expires soonest is sold first. Expired batches can't be sold.
- Prescription medicines need a patient and prescriber. When a cashier sells one, a pharmacist signs with their own password (can be turned off in Settings).
- Cashiers have a discount limit, 10% by default, and can't refund.
- A refund puts each item back into the batch it came from and takes the money off the drawer, the day's sales and the profit report. Untick "Back to stock" for opened or damaged items. Refunds are recorded beside the original sale, which is never deleted, and a cash refund can't exceed the cash in the drawer.
- The server works out every total from database prices. Two tills can't sell the same last unit, and a repeated click can't charge twice.
- Every stock change is written to a ledger, shown on the medicine's page.

| | Cashier | Pharmacist | Administrator |
|---|---|---|---|
| Sell, own sales, customers, own drawer | yes | yes | yes |
| Medicines, stock, purchases, suppliers, refunds, reports | view medicines only | yes | yes |
| Users, settings, audit log | | | yes |

## What it does not do

It shows a customer's recorded allergies at the till but does not compare them with the medicines in the cart, and it does not check drug interactions. Card and mobile payments are recorded, not processed: take them on your own terminal. It has no insurance claims and no controlled-drug register. Check your local rules on prescription records and tax receipts before relying on it.

## Before real use

Use HTTPS if it is reachable from outside the shop, give MySQL a password, and export the database from phpMyAdmin every day. `includes/`, `database/` and `tests/` are blocked by `.htaccess`, which only Apache reads; on nginx, deny those folders yourself, and serve only jpg, png and webp from `uploads/`.

## Tests

`php tests/run.php` builds a separate `<db_name>_test` database, checks the money and stock rules, and drops it.
