# Fresh cPanel installation — no terminal or Git

Use `twin-pos-cpanel-new-install.zip`, prepared by the release builder. It includes
production PHP dependencies, compiled CSS/JavaScript and an empty storage layout.
It excludes the developer's `.env`, database, uploads, passwords and installation
state. Use an empty website directory and a new empty database for this procedure.

## 1. Prepare the website

In cPanel, create or select the domain/subdomain where the new POS will run. Use
HTTPS and select PHP 8.3 for that website. The application requires PHP 8.2 or
later, Laravel's standard extensions and the extensions required by the included
PDF libraries: PDO MySQL, mbstring, fileinfo, OpenSSL, XML/DOM, ctype, curl, GD,
iconv, tokenizer and zlib. Ask the host to enable missing extensions. PDF work can
need more than 128 MB of PHP memory; use at least 256 MB for this installation.
MySQL/MariaDB must support InnoDB and FULLTEXT indexes.

Keep access private until setup is finished, using your hosting panel's directory
privacy or access restrictions. Do not put a fresh installation over an existing
shop's directory.

## 2. Upload and extract the ZIP

1. Open cPanel **File Manager** and enable **Show Hidden Files (dotfiles)**.
2. Open the new domain's document-root directory. It may be `public_html` for a
   main domain or another directory for a subdomain; use the directory shown for
   your domain in cPanel.
3. Upload `twin-pos-cpanel-new-install.zip`, select it and choose **Extract** into
   that directory. Its application folders are directly inside the ZIP, with no
   extra enclosing folder.
4. Confirm that `app`, `bootstrap`, `config`, `database`, `public`, `resources`,
   `routes`, `storage` and `vendor` are together in that directory.
5. Keep the included root `.htaccess` and `public/.htaccess`. The packaged root
   rules forward domain requests into `public/`; they contain no XAMPP path or
   hardcoded cPanel PHP handler. Preserve any handler cPanel generates for your
   chosen PHP version. Do not upload the development project's root `.htaccess`.
6. Remove the ZIP from the server after extraction. Do not create `.env` or copy
   `.env.example` to `.env` before setup: the installer creates `.env` itself.

If your host allows a document root ending in `/public`, an alternative is to
extract the application outside the public website directory and point the domain
at that application's `public/` directory. Keep the same folder structure.

The website's PHP user must be able to create `.env` in the application directory
and write to `storage/` and `bootstrap/cache/`. Directories normally use 755 and
files 644 when PHP runs as your account. If this is insufficient, ask the host to
correct ownership or grant write access only where needed; do not use 777.

## 3. Create the database in cPanel

Open **Database Wizard** (some hosts label it **MySQL Database Wizard**). Create a
new database, create a database user with a strong password, and grant that user
**ALL PRIVILEGES for this database**. If using Manage My Databases instead, use
**Add User To Database** to link them. Leave the database empty; no SQL import is
needed. Use phpMyAdmin only to confirm it is empty or inspect it after setup.

Keep these details for the installer; the examples are placeholders:

| Installer field | What to enter |
| --- | --- |
| Host | Usually `localhost`; use the address supplied by the host |
| Port | Usually `3306` |
| Database name | Full cPanel name, for example `account_pos` |
| Database username | Full cPanel user, for example `account_posuser` |
| Database password | Password created for that database user |

The account prefix matters. The database password and the POS administrator
password are separate. Do not send passwords in chat or put them in a URL.

## 4. Run browser setup

1. Visit `https://YOUR-DOMAIN/twininstall`. This ZIP is configured for a domain or
   subdomain root. If you instead extract it into `/pos`, change `RewriteBase /`
   to `RewriteBase /pos/` in the packaged root `.htaccess`, then visit
   `https://YOUR-DOMAIN/pos/twininstall`.
2. Enter the shop name and choose its shop type. Keep the recommended modules or
   select **Customize modules**.
3. Set **POS website URL** to the real HTTPS app address. In the domain-root
   layout above, this is `https://YOUR-DOMAIN`, without `/public` or `/twininstall`.
4. Leave **Add sample products and stock** unchecked for an empty real shop.
5. Enter the five database details from cPanel.
6. Enter the administrator name, sign-in username, email, and a new password of at
   least 10 characters. Confirm the password.
7. Click **Install Twin POS** once and wait for **Twin POS is installed**.

Setup checks the database connection and InnoDB support, creates the tables and
starter settings, saves your shop/module choices, creates the administrator,
generates the application key and writes the production `.env`. An occupied
database is rejected. After success the installer locks against a new install.

If setup stops after creating some tables, read its error first. Fix the stated
cause, then retry with another new empty database. Do not delete tables in a shop
that contains real data. If setup appears locked on a supposedly new upload,
check that you used the fresh-install ZIP and an empty directory; do not delete
an established shop's `.env` or installer state to force a reinstall.

## 5. Finish and verify

1. Click **Go to POS sign-in** and use the administrator login you just created.
2. Open Settings and review the business name, currency, timezone and receipts.
3. Open `/migration` as that administrator. Confirm the correct database and
   **Pending = 0**. Click **Storage Link** to enable public uploaded pictures;
   click **Clear All Cache** after configuration changes. If the host disables
   symlinks, ask it to configure the public upload mapping.
4. In File Manager, edit the generated `.env` to set your own nonempty
   `TWIN_INSTALL_PIN` and `MIGRATION_PIN` (simple long alphanumeric secrets work).
   Clear caches again, and keep these values private. The installer PIN is used
   together with administrator sign-in to change modules later.
5. Check desktop and mobile layouts, navigation, product/customer forms, POS
   search/cart and receipt print preview. Upload a logo and confirm it displays.
6. Add real opening inventory and confirm quantities and prices. Test financial
   transactions on a separate test installation to keep the real shop's accounts
   clean. Open a register before selling if you enable the register workflow.
7. Download a private backup of `.env` and export the installed database with
   phpMyAdmin. Restore normal staff access once these checks pass.

SMS reminders and automatic demo resets additionally need cPanel Cron Jobs. They
are optional; normal setup and ordinary POS use do not require a terminal. Keep
demo mode off for a real shop. Configure a scheduler only if using those features,
with the PHP executable path supplied by the host.

If pages show 500, inspect `storage/logs/laravel.log` privately and confirm PHP
extensions, write permissions and memory. For 404 at `/twininstall`, check the
document root and both `.htaccess` files. For database login errors, recheck the
full prefixed names, password and user-to-database assignment. For missing styles,
confirm `public/build/manifest.json` and its assets extracted correctly.

References: [cPanel Database Wizard](https://docs.cpanel.net/cpanel/databases/database-wizard/),
[cPanel File Manager](https://docs.cpanel.net/cpanel/files/file-manager/).

## Building a new ZIP on the development computer

The developer can run `python3 scripts/build-cpanel-release.py`. It builds assets,
installs the locked production dependencies in a temporary directory and creates
`output/releases/twin-pos-cpanel-new-install.zip`. The hosting operator does not
run this command. Local installation files and data are preserved.
