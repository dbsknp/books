# Bookpub — update notes (reference-based upgrade)

Worked directly on the existing Bookpub code. The reference system (journal-system-updated_v3) was used for the header/menu/footer look, the mobile menu, the admin layout, the installer flow, the backup idea and the OAI-PMH design; everything was re-implemented for books/chapters.

## What changed
| Area | Change |
|---|---|
| Header / footer | Top bar + header band (logo, publication name, tagline, badges) + coloured menu bar + 4-column footer. Colours for all 4 bands are editable in Admin → Branding (with live preview, reset button). Badges, extra badges and footer HTML are editable. |
| Menu & mobile | Menu bar shows names as text; on phones it collapses to a **“Menu ☰ / Close ✕”** text button, vertical list, indented dark sub-menus (tap parent once to open). Menu editor unchanged (Admin → Menus). |
| Search | The duplicate search was removed (hero search gone). One search box lives in the menu bar (inside the mobile menu on phones). |
| Responsive | Rewritten header/footer/pager CSS, 2-column book grid on phones, stacked forms/tables, scrollable admin tables, checked at 390 px and 1280 px in a real browser (Firefox) — no horizontal overflow. |
| Admin UI | New `assets/admin.css`: dark grouped sidebar, mobile “☰ Menu” toggle, stat cards, alerts, quick actions, consistent buttons/tables/forms. New login page. |
| Installer | `install/` wizard: requirement check, DB, publisher/admin; writes `app/config.php` (DB login only) and `app/installed.lock`; seeds 13 book types, 3 categories, settings. Final schema is in `schema.sql`. |
| Backup & restore | Admin → Backup & restore: full ZIP (database + covers/logos/PDFs + manifest), SQL-only export, save copies on the server, restore from upload or from a saved copy. Restore validates first, takes a safety copy, runs in one transaction, keeps IDs/relations/AUTO_INCREMENT, restores files safely, logs you out. |
| Scholar / DC / OAI | Every book and chapter page emits `citation_*`, `DC.*` (schema.DC) and Schema.org data. OAI-PMH 2.0 at `/oai` (Identify, ListMetadataFormats, ListSets, ListIdentifiers, ListRecords, GetRecord, resumption tokens, from/until/set, all error codes). Records = published books + chapters; sets = categories and book types; format oai_dc. Admin → SEO, sitemap & OAI-PMH. |
| Paths / migration | No domain or server path is stored anywhere. Base folder and host are detected per request (also behind HTTPS proxies). All images are served as `index.php?media=…` (no .jpg/.png URL, no permission/.htaccess/hotlink dependency); missing thumbnails fall back to the cover, missing covers to a placeholder. DB holds file names only. Uploaded files are saved 0644. Hard-coded journal domains removed from code. |
| Pagination | `app/paginate.php`: LIMIT/OFFSET at database level, First/Prev/numbers/Next/Last, “Showing a–b of N”, records-per-page 10/20/50/100 (remembered per list in the session), default sizes set in Admin → Branding (public 5–60, admin 5–200). Applied to: catalogue, book chapters, account lists (submissions, reading, purchases), admin books (+sorting/status/search), messages (+search/unread), payments (+status), DOI table (+search), taxonomy (3 lists), pages, banners, journals, chapters, email log, backups. Filters/sort stay in the links. |
| PHP 8.5 | No deprecated constructs (curl_close removed, no null-to-string internals, no backticks/legacy casts); the whole suite ran with `error_reporting=-1` and produced an empty error log (tested on PHP 8.3.6 — 8.5 was not available in the test environment). Minimum PHP 8.1. |

## Publication charge payment pages (Razorpay / PayPal / UPI)
Admin → **Publication charges** (needs the gateway keys / UPI QR from Admin → Payments):
- Stand-alone pay pages without any book: payer enters name, email, phone, reference (manuscript/invoice no.), purpose and amount (or a fixed amount you set; minimum amount, currency and required-reference are configurable).
- **Layout option:** *one page for all methods* (`/pay-online`) or *a separate page per method* (`/pay-online/razorpay`, `/paypal`, `/upi`).
- **Put the link in your Publication Charges page:** write `[pay]` (buttons according to the layout), `[pay method="razorpay" label="Pay now"]` (one method) or `[pay_url]` (plain address) anywhere in a page, or choose a page in the settings and the buttons are added to it automatically. Buttons disappear while the pages are disabled.
- Razorpay (signature verified), PayPal (capture + amount verified) and UPI (QR + UTR + optional screenshot, admin confirms). Receipt page and email for the payer, notice to admin.
- **Table with delete:** every payer’s details, method, transaction ID and screenshot; filter/search/pagination; Confirm / Reject / Refund; **Delete** per record, **bulk delete** of ticked records, CSV export. Book-payment records in Admin → Book payments can now also be deleted in any status.

## Admin sidebar
Every group (Publishing, Identifiers & indexing, Sales, Website, Communication, System, Account) has a ▾/▸ triangle: click to hide its links, click again to show them. State is remembered in the browser, “Expand all / Collapse all” sit at the top, the group of the current page stays open, and each link has an icon.

## Empty categories / subjects / book types
Admin → Branding & settings → “Empty categories, subjects & book types”: three switches to show or hide each of them on the public site (default hidden). OAI sets always list only categories that contain records.

## Journal save 500 error (fixed)
Cause class: a database that was upgraded or moved only partly (e.g. missing `journals.slug` column or `slug_counters` table) made every save fail with an uncaught database error. Fixes:
- `schema_heal()` compares the live database with `schema.sql` and adds missing tables, columns and indexes. It runs automatically on upgrade (schema version 7), after an error that points to missing structure, and from Admin → Site repair → **Repair database structure**.
- Journals saving now shows the real message instead of a 500, and repairs the structure on the spot (“please save again”).
- Every uncaught error anywhere is logged to `storage/logs/error.log` and shown with details to logged-in admins (visitors get a plain message); Admin → Site repair lists the recent errors.

## Moving the site to another hosting account
1. Admin → Backup & restore → **Download full backup (.zip)**.
2. Upload the Bookpub files to the new host, open `/install/`, install with a new empty database.
3. Admin → Backup & restore → upload the ZIP → Restore. Log in with your old admin account.
(Or copy the database + the `uploads/` and `storage/` folders by hand and run Admin → Site repair.)
If the ZIP is bigger than the host’s upload limit, put it in `storage/backups/` by FTP and restore it from the list.

## Test results (real PHP 8.3 + MariaDB 10.11, fresh install)
201 checks passed, 0 failed (`docs/TEST_RESULTS.txt`): installer; public pages; single search; images; pagination (sizes, last page, clamping, search+paging); book/chapter metadata; OAI-PMH verbs and errors incl. resumption over 130+ records; admin pages (24 routes); chapters with full metadata; Crossref electronic/online media types; colours/branding; reader open/paid/protected; payment approval; backup export; rejection of damaged, truncated and tampered backups; restore into a fresh install in a **sub-folder** with covers and logo still displaying, IDs and chapter URLs unchanged, new records continuing the ID sequence; host-name/HTTPS-proxy independence.

## Honest limits
- Not run on PHP 8.5 itself (not installable in the test environment); code was written to the 8.5 deprecation list and ran clean with all warnings enabled on 8.3.
- Payment gateways (Stripe, Razorpay, PayPal) call external services and were not exercised live; manual/UPI approval flow was tested.
- Screenshot blocking in the protected reader is a deterrent only.
- Backup files contain password hashes and settings (including payment/SMTP keys): keep them private.
