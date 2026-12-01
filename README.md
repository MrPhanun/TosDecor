# Tos Decor: Khmer New Year Decoration Accessories Management System

**Tos Decor** (តោះ ដេគ័រ) is an online shop and shop management system for Khmer New Year decorations: lanterns,
five-colour flags, sand stupa kits, garlands, offerings and gifts. It has four roles: Administrator, Manager, Seller and Client.

| Folder / file | What it is |
|---|---|
| `backend/` | Laravel 12 API (PHP 8.2+, MySQL/MariaDB utf8mb4, PDO prepared statements, Sanctum tokens) |
| `frontend/public/` | The web root: storefront and staff workspace (HTML5, CSS, vanilla JS modules), plus `laravel.php` and `.htaccess` for Apache |
| `install.sql` | Full schema and sample data (20 products, 37 variants, ~280 orders over 3 New Year seasons, 9 demo accounts) |
| `docs/Tos-Decor-User-Guide.docx` / `.html` | User guide per role, with screenshots |
| `run-local.ps1` | One-click local run (PHP's built-in server + Node, no Apache needed) |

## Demo accounts

| Role | Email | Password |
|---|---|---|
| Administrator | admin@tosdecor.shop | Admin@12345 |
| Manager | manager@tosdecor.shop | Manager@12345 |
| Seller | seller1@tosdecor.shop (also seller2@) | Seller@12345 |
| Client | client1@example.com … client5@example.com | Client@12345 |

Change these passwords before putting the shop online.

## Setup A: XAMPP (Apache, no Node)

1. Start **Apache** and **MySQL** in the XAMPP Control Panel.
2. phpMyAdmin → **New** → database `tos_decor`, collation `utf8mb4_unicode_ci` → select it → **Import** → `install.sql`.
3. In `backend/`, copy `.env.example` to `.env` (if there is no `.env`) and set:
   ```ini
   APP_URL=http://localhost:8080
   DB_DATABASE=tos_decor
   DB_USERNAME=root
   DB_PASSWORD=
   ```
   Then run `php artisan key:generate` once, and `composer install` if the `vendor/` folder is missing.
4. Point Apache at `frontend/public`. Add this to `C:\xampp\apache\conf\extra\httpd-vhosts.conf` (change the path to where the project is):
   ```apache
   Listen 8080
   <VirtualHost *:8080>
       DocumentRoot "C:/Sites/Tos Decor/frontend/public"
       <Directory "C:/Sites/Tos Decor/frontend/public">
           AllowOverride All
           Require all granted
       </Directory>
   </VirtualHost>
   ```
   Restart Apache and open **http://localhost:8080**.
   The site must be at the root of a host or port. It doesn't work from a sub-folder such as `localhost/tos/`.
5. Optional: turn on PHP's GD extension (`C:\xampp\php\php.ini`: remove the `;` in front of `extension=gd`, then restart Apache).
   With GD on, the server also resizes uploaded photos to 1000 px. Browsers already shrink photos before upload either way.

`frontend/public/.htaccess` sends `/api/*` to `laravel.php`, which starts Laravel from `../../backend`.
Everything else (pages, scripts, images, `/uploads`) is served by Apache directly.

## Setup B: shared hosting (cPanel)

1. Upload the **contents** of `frontend/public/` into `public_html/`.
2. Upload the `backend/` folder **next to** `public_html` (not inside it), so `.env` and the code are not reachable from the web.
   `laravel.php` finds `../backend` automatically.
3. Create a MySQL database and user in cPanel, import `install.sql` with phpMyAdmin, and put the details in `backend/.env`.
   Also set `APP_ENV=production`, `APP_DEBUG=false` and `APP_URL=https://your-domain`.
4. Make `backend/storage/` and `public_html/uploads/` writable (755 or 775).
5. Turn on HTTPS (AutoSSL / Let's Encrypt in cPanel). In production the app forces https links.
6. Optional cron job for the nightly backup: `* * * * * php /home/USER/backend/artisan schedule:run >/dev/null 2>&1`.
   Without it, a backup is still made whenever an administrator opens **Backup & restore** and the last one is over a day old.

## Setup C: this PC, for development

```powershell
.\run-local.ps1          # API on :8100 + web on :3100, opens http://localhost:3100
```

To reset the demo data with fresh dates: `cd backend` then `php artisan migrate:fresh --seed`.
The API runs on port 8100 and the web client on port 3100.

## Roles (summary; see `docs/Tos-Decor-User-Guide.html` for details)

| Role | Main screens |
|---|---|
| Administrator | Users & accounts (create, edit, block, delete), Roles & permissions (view/add/edit/delete/export per page), System settings (shop name, logo, USD/KHR rate, tax, language), Season mode (13–16 April theme and banners), Security center (password rules, login attempts, session timeout, 2-step sign-in, force sign-out), Audit trail (old → new values), Backup & restore (download, restore, restore from file, **Backup to Google Sheet**), Master data, Content, Integrations, System health |
| Manager | Executive dashboard (day/week/month/year, profit, top products and sellers, vs last year), Approval center, Promotions and coupons, Inventory, stock counts and adjustments, Suppliers, purchase orders and receiving, Orders (assign, cancel, returns, refunds), Delivery board, Sales forecast, Commission and statements, Reports (PDF / Excel) |
| Seller | Products (photos, variants, SKU/barcode, cost/price, KNY Special tag), POS (barcode, discount, cash + QR split, receipt), Order processing (accept → pack → ship → deliver, packing slip), Stock requests, Customer chat, Returns, Daily cash closing, My dashboard |
| Client | Register and verify (email / phone), password reset, several addresses, search with suggestions, Specials page, product gallery, variants and reviews, wishlist, cart, checkout (coupon, delivery fee by province, KHQR / ABA / Wing / cash on delivery, points, gift wrap and greeting card), order tracking, invoice, reorder, cancel / return with photo, verified reviews, loyalty points, notifications |

## Security

- Passwords use bcrypt (`password_hash`). There are rules for length and character types, a lockout after too many failed sign-ins, and optional or required 2-step sign-in.
- All database access goes through PDO prepared statements (Laravel query builder).
- Output is escaped in the browser (XSS), and security headers are sent (nosniff, frame options, referrer policy).
- **CSRF:** the API is authenticated with a Bearer token sent in a header, never with cookies. A forged form on another site can't send that header, so classic CSRF doesn't apply. Sign-in routes are rate limited.
- Every request checks the role permission matrix on the server, not only in the menu.
- Uploads accept only real images (type, size and dimensions checked) and are stored under random names. Photos are resized to 1000 px, and scripts in `/uploads` are blocked.
- Sessions expire after the idle timeout set in the Security center. An administrator can end any session.

## Notes

- Money is stored in USD; riel is shown using the exchange rate in System settings.
- Invoices, receipts, purchase orders, delivery notes, packing slips, statements and reports are numbered printable pages.
  **Download PDF / Print** uses the browser's *Save as PDF*, which keeps Khmer script correct. Excel export is CSV with a UTF-8 BOM.
- KHQR codes follow the EMVCo/Bakong format. ABA PayWay and Wing work as a payment-confirmation step (the customer pays with the order number as reference, and staff confirm). Real gateway callbacks need the shop's merchant credentials under Integrations.
- **Backup to Google Sheet:** set it up once under Integrations. The Apps Script and its 5 setup steps are in `frontend/public/files/google-sheet-backup.gs.txt`.
  It sends orders, products, stock and customers only, never password hashes, tokens or payment details.
