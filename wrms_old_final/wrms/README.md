# WRMS - Wholesale & Retailer Management System (PHP + MySQL + Docker)

## Run it

```
docker compose up --build
```

First start takes a minute because MySQL has to load `db/init.sql`.

| What          | Address                  |
|---------------|--------------------------|
| Website       | http://localhost:8080    |
| phpMyAdmin    | http://localhost:8082 (user `root`, password `root_pass`) |

Demo accounts (password for a fresh install is `demo123`; an existing database keeps its own passwords):

| Role       | Email                |
|------------|----------------------|
| Wholesaler (the only one) | hardikshrestha10@gmail.com |
| Retailer   | retailer@demo.com    |

Stop it with `docker compose down`.
To wipe the database and start fresh: `docker compose down -v` (init.sql only runs on an empty database).

## Folder layout

```
docker-compose.yml     web (PHP+Apache), db (MySQL 8), phpmyadmin
docker/                Dockerfile + php.ini
db/init.sql            tables and sample data
uploads (docker volume) product photos, saved in public/uploads/products
public/                everything Apache serves
  index.html, login.html, register.html, index.css, script.js
  Products/            products.html, design.css
  wholesaler/          dashboard.html, dashboard.css
  retailer/            dashboard.html
  api/                 the PHP backend
```

## API files (public/api)

| File          | What it does |
|---------------|--------------|
| db.php        | database connection, session start, small helper functions |
| auth.php      | `?action=login`, `register`, `logout`, `me` |
| products.php  | GET list/search (public), POST (with image upload)/PUT/DELETE for wholesalers. A product can be deleted unless it is in a *pending* order |
| orders.php    | GET own orders, POST place order (retailer), PATCH approve/reject (wholesaler) |
| wishlist.php  | GET list, POST toggle |
| recent.php    | GET / POST recently viewed |
| users.php     | list users, approve/reject accounts (wholesalers only, used by the wholesaler dashboard) |
| invoice.php   | printable invoice page, `?order=ORD-2001` |

## How it works

- Passwords are stored with `password_hash`, login uses PHP sessions.
- When a retailer checks out, the cart is split into one order per wholesaler.
  Prices are read from the database, not from the browser.
- Stock is only taken out when the wholesaler approves the order, and the invoice
  is created at the same moment. Rejecting an approved order puts the stock back.
- There is exactly one wholesaler, `hardikshrestha10@gmail.com`. Only retailers can register.
- New retailer registrations are saved as `pending` and cannot log in until the wholesaler approves them on
  the wholesaler dashboard (Retailer Account Approvals). A retailer who is rejected or set back to pending
  is logged out on their next request.

## Changes made to your original files

- `script.js`: login, register, orders, products, wishlist and recently viewed now call the API
  (localStorage is only used as a copy). Pages wait for `WRMS.ready` before drawing.
- `login.html`: async login.
- `register.html`: new page (your login page already linked to it).
- `Products/products.html`: product list comes from the database, checkout needs a retailer login.
- `wholesaler/dashboard.html`: now does all the admin work too: approve/reject orders, approve/reject wholesaler and retailer accounts, add/delete own products, invoice links.
- `retailer/dashboard.html`: invoice column added.

## Latest fixes

- **Home page**: the three big hero buttons (Wholesaler Login, Retailer Login, Register) were removed.
  The Login / Register buttons in the top bar are still there.
- **Deleting a product after its invoice was issued** now works.
  Cause: `order_items.product_id` had a plain foreign key to `products`, so MySQL refused to delete any
  product that appeared on any order (an approved order has its invoice, so it could never be deleted).
  Now:
  - `order_items.product_id` is `ON DELETE SET NULL`. The order line keeps its own copy of the name, price
    and quantity, so old orders and invoices still show correctly.
  - A product that is in a **pending** order is still protected, approve or reject that order first.
  - Approving an order whose product was deleted is refused with a clear message (reject it instead).
  - New installs get the new schema from `db/init.sql`. An existing database is upgraded automatically the
    first time a wholesaler deletes a product (no need to wipe the data). If you prefer to do it by hand:

    ```sql
    -- find the old constraint name first:  SHOW CREATE TABLE order_items;   (usually order_items_ibfk_2)
    ALTER TABLE order_items DROP FOREIGN KEY order_items_ibfk_2;
    ALTER TABLE order_items MODIFY product_id INT UNSIGNED NULL;
    ALTER TABLE order_items ADD CONSTRAINT fk_order_items_product
      FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL;
    ```
- `docs/use-case-diagram.svg` / `.png`: use case diagram of the system.
- **Register**: the phone number is now required and must be exactly 10 digits (checked in the browser and again in `api/auth.php`).
- **Wholesaler dashboard**: each product in "My Products" has an editable Stock box and a Save Stock button (`PUT products.php` with just `id` and `stock`).
- **Wishlist** fixed:
  - Only a logged-in retailer can use it. Others get a "please login as a retailer" message instead of a heart that silently saves nothing (those hearts were wiped when the server list loaded).
  - The heart now waits for the server before changing, and `wishlist.php` accepts an explicit `wished: true|false`, so the browser and database can no longer get out of step.
  - The "Wishlist" filter on the products page stays on during the 10-second refresh, and un-hearting a product there removes it from the view.
  - The retailer dashboard wishlist has a Remove button, and the count only includes products that still exist.


## Single wholesaler + approval-only login

- `register.html` has no role choice any more, it creates retailer accounts only (`auth.php` refuses `role=wholesaler`).
- `db/init.sql` now creates only the wholesaler `hardikshrestha10@gmail.com` (all sample products belong to him).
- **Existing database?** Run `db/migrate-single-wholesaler.sql` once (phpMyAdmin -> SQL). It keeps
  `hardikshrestha10@gmail.com` with his current password, moves the other wholesalers' products and orders to him,
  and deletes the other wholesaler accounts.
- `REQUIRE_APPROVAL` is gone from docker-compose.yml, approval is always required for retailers.
- **Wishlist**: `wishlist.php` checks the product exists and always returns the full saved list; the browser copies
  that list, ignores double clicks, hearts (cards, quick-view popup) stay in sync, and the products page refresh
  also reloads the wishlist so deleted products disappear.

**Old retailer accounts:** accounts that registered before this change may still be `pending`, so they get logged out
and can't use the wishlist. Approve them on the wholesaler dashboard (Retailer Account Approvals), or in phpMyAdmin:
`UPDATE users SET status='approved' WHERE role='retailer' AND email='their@email.com';`


## Discounts and price deducted

- Each product has a **Discount %** (0 - 100) next to its price. The wholesaler sets it when adding a product, or edits
  price and discount together in *My Products* (a live preview shows the final price and the amount deducted).
- `products.php` returns `price` (original), `discount`, `finalPrice` and `saved` (amount deducted per unit).
  `PUT products.php` accepts `price`, `discount`, or both.
- **Products page / quick view / cart**: final price, struck-through original price, `% OFF` badge, "You save" line;
  the cart shows Subtotal, Discount deducted and Total.
- **Checkout** charges the discounted price, calculated on the server. Each order line stores the unit price charged,
  the original price and the discount percent, so later price changes never alter old orders or invoices.
- **Orders** (both dashboards) show the amount before discount, the discount deducted and the total.
- **Invoice** shows original price, discount, price after discount, subtotal, discount deducted and total to pay.
- Existing database: the new columns (`products.discount`, `order_items.original_price`, `order_items.discount`) are added
  automatically on the first request, nothing needs to be wiped. New installs get them from `db/init.sql`, which also
  gives a few sample products a discount.

## Change password and new categories

- Logged in users (wholesaler and retailers) have a **Change password** link in the top bar.
- In **Add a Product**, pick **+ Add new category** and type its name. It appears in the dropdown and on the products page.
- No database reset is needed for either.
