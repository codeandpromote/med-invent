# Med Invent Devices — Complete cPanel PHP 8 & MySQL Deployment Guide

This package is a **100% self-contained PHP 8 + MySQL application** ready for **cPanel shared hosting** (Apache / LiteSpeed, PHP 8.0+, MySQL 5.7+ / 8.0+ / MariaDB 10.4+) and drops cleanly into a folder alongside your existing corporate website (`https://www.medinventdevices.com/corporate/index2.php`).

---

## Included Folder Structure (`order-calculator/`)

```text
order-calculator/
├── .htaccess                     # Apache/LiteSpeed security rules (blocks config/, database/, includes/)
├── install.php                   # 1-Click Guided cPanel Database & Admin Installer (auto-locks after setup)
├── index.php                     # Complete Mobile-Friendly Customer Pricing & WhatsApp Calculator
├── assets/                       # All real Med Invent Devices photos, guides & brochure PDF bundled
│   ├── pupil-expander-kit.jpg
│   ├── b-hex.jpg
│   ├── b-hex-2.jpg
│   ├── b-octa.jpg
│   ├── b-hex-forceps.jpg
│   ├── rate-card.jpg
│   ├── ready-reckoner.jpg
│   ├── stocking-guide.jpg
│   └── catalogue.pdf
├── config/
│   ├── config.php                # PDO MySQL connection, CSRF protection, HTTPS-aware sessions
│   └── db.local.sample.php       # Sample credentials file (auto-created as db.local.php by install.php)
├── database/
│   └── schema.sql                # Complete 9-table MySQL InnoDB schema + latest seeded rates (5% GST on Forceps)
├── includes/
│   ├── pricing_engine.php        # Server-side tier pricing, combo & WhatsApp formatter
│   └── validation.php            # Indian mobile, PIN, GSTIN, compulsory fields & email enquiry validation
├── api/
│   ├── submit_order.php          # Transactional PDO order saver + row-locked stock deduction + WhatsApp URL
│   └── send_enquiry.php          # Direct Email Composer endpoint (logs to MySQL + sends email via PHP mail())
└── admin/
    └── index.php                 # Full Admin Console (Dashboard & Reports, Orders + CSV, Products & Tier Pricing,
                                  # Combo Packs, Atomic Inventory & Audit Log, Email Enquiries, Site Content & Security)
```

---

## Fast cPanel Installation (3 Minutes)

1. **Create a MySQL Database & User in cPanel**
   - Open cPanel → **MySQL® Databases**.
   - Create a new database (e.g. `cpaneluser_medinvent`) and a database user with a strong password.
   - Add the user to the database and grant **ALL PRIVILEGES**.

2. **Upload & Extract via cPanel File Manager**
   - Open cPanel → **File Manager** → navigate to `public_html/`.
   - Upload `medinvent-php-mysql-calculator.zip` and click **Extract**.
   - This creates `public_html/order-calculator/` with all PHP scripts, SQL schema, and images/PDF in `assets/`.

3. **Run the Guided Browser Installer**
   - Visit `https://www.medinventdevices.com/order-calculator/install.php`.
   - Enter your cPanel MySQL Host (`localhost`), Database Name, Username, Password, and choose your **Admin Email & Password**.
   - Click **Install Database & Create Admin Account**.
   - The installer automatically imports `database/schema.sql`, seeds all current rates (including 5% GST on Forceps), securely hashes your admin password, and writes `config/db.local.php`.
   - **Security Step:** Delete `install.php` from cPanel File Manager immediately after setup succeeds.

*(Prefer manual phpMyAdmin setup? Import `database/schema.sql` in phpMyAdmin, copy `config/db.local.sample.php` to `config/db.local.php` with your DB details, then open `/order-calculator/admin/` to create your initial Admin account.)*

---

## Security Safeguards Built In
- **PDO Prepared Statements** on every query (`ATTR_EMULATE_PREPARES => false`).
- **One-way Password Hashing**: Admin passwords use PHP `password_hash()` / `password_verify()` with zero hardcoded passwords.
- **Authoritative Server-Side Pricing**: `api/submit_order.php` always recalculates every tier and combo rate from MySQL before saving.
- **Transactional Stock Integrity**: Row-level locks (`FOR UPDATE`) and full inventory audit logs in `medinvent_inventory_logs`.
- **CSRF & Header-Injection Protection**: Every customer & admin form validates session-bound CSRF tokens, and `api/send_enquiry.php` strips CR/LF characters from email headers.
- **Directory Protection**: `.htaccess` blocks direct web access to `config/`, `database/`, `includes/`, and `.sql` files.
