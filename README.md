# Villa Stankovic website

A bilingual PHP website for Villa Stankovic, with a responsive public site and a separately styled admin workspace. Public routes retain their existing filenames, while shared content, translations, and admin code are grouped in dedicated folders.

## Run locally

Place the project in an Apache document root such as `C:\xampp\htdocs\villa-stankovic-ai` and open it through XAMPP, or run PHP's local server from the project directory:

```sh
php -S 127.0.0.1:8000
```

Then visit `http://127.0.0.1:8000`.

## Project layout

- Root PHP files are stable public entry points for home, stays, facilities, about, and contact.
- `admin/` contains the dedicated sign-in, booking and invoice management, availability and reporting, and facility editor.
- `includes/` contains shared page data, translations, session helpers, and local configuration examples.
- `assets/css/` and `assets/js/` hold public and admin styles and behavior.
- `assets/images/brand/`, `hero/`, `stays/gallery/`, and `facilities/` keep image groups separate.

## Public site

English is the default language. Visitors can choose Montenegrin (Latin script) with the EN/ME switch in the header; the choice is remembered in a one-year cookie. A language can also be selected directly with `?lang=en` or `?lang=cnr`. The previous `?lang=sr` URL is accepted as an alias. English source text and Montenegrin translations are maintained in `includes/translations/`.

The public pages use Bootstrap 5.3.9 from jsDelivr. The home hero adapts three existing homepage photos into an accessible carousel with pause controls and reduced-motion support. Accommodation data and galleries are maintained in `includes/stays.php`; published facility content is loaded from the `facilities` table.

The public website uses the legacy root `favicon.ico`; admin and sign-in pages use the distinct legacy `login/favicon.ico` copied to `admin/favicon.ico`.

Local database, SMTP, Google Maps, reCAPTCHA, and PHPMailer settings are loaded from `C:\xampp\htdocs\villa_stankovic_config.php`. Keep real credentials in that local file only; it is denied by the XAMPP document-root `.htaccess` rule and is not part of this repository. Requests to `localhost`, `127.0.0.1`, or `::1` from a loopback client skip reCAPTCHA; public requests require valid reCAPTCHA site and secret keys.

## Admin setup

Admin accounts are stored in the `admin_users` table in the configured database and do not reuse legacy customer accounts. Apply `database/migrations/001_admin_users.sql`, then visit `/admin/setup.php` from `localhost` to create the first administrator. Setup is disabled after the first account exists; enter the password directly in the local browser form and never send it in chat or commit it.

The admin booking list at `/admin/bookings.php` supports creating, editing, and deleting booking records. `/admin/create-booking.php` supports private reservations and date blocks, with a room photo preview and a mobile-friendly date-range calendar. Availability is read from active rows in the configured `bookings` table. A separate calendar-feed import job should save imported reservations to that table with the correct `apartment_id`, dates, and active state; the admin page does not fetch calendar URLs itself. Admin changes affect only the `villa_stankovic` database and do not update Booking.com, Airbnb, or calendar feeds. Admin edits mark the row as manually overridden. The one-time `database/migrations/002_import_legacy_bookings.sql` copies the legacy `booking` and `apartmani` tables from `u500084561_kontakti` into the English-named `bookings` and `apartments` tables in `villa_stankovic`; it preserves the source database and all source columns. It renames `apartmani_id` to `apartment_id`, `reservation_date` to `created_at`, `last_updated` to `updated_at`, `spava` to `capacity`, and `vreme_promene` to `updated_at`, and adds an apartment/date index. Migration `003` removes ONE BEDROOM CONDO from active apartments while preserving its historical bookings with an apartment-name snapshot, and assigns the requested apartment IDs. Database access uses the `database` section of the shared local configuration, with the older ignored `includes/database-secrets.php` retained as a fallback only when the shared file is absent. Do not commit local credentials.

Invoices are created and saved at `/admin/invoices.php`. Apply the one-time `database/migrations/008_manage_invoices.sql`, `009_invoice_content_settings.sql`, `010_invoice_payment_plans.sql`, and `011_invoice_policy_toggles.sql` migrations first. Default transfer information, payment timing, full-payment and deposit terms, cancellation credits, and contact details are editable at `/admin/invoice-settings.php` and stored in the configured database, not source files. New invoices include payment information, reservation terms, and the cancellation/credit policy by default, each with a per-invoice checkbox to omit it. Full payment upfront is the default plan; a 50% deposit plan can be selected when needed. The amount already received is separate from the amount due next, which is calculated for the chosen plan. Saved invoices are immutable snapshots. Use Print / Save PDF or Share PDF. On supported phones, Share PDF opens the system share sheet so the user can choose Viber; it does not automatically send an email. If file sharing is unavailable, the PDF downloads for manual attachment.

The one-time `database/migrations/004_import_contact_inquiries.sql` copies the legacy `musterije` contact-form submissions into `contact_inquiries`, using English column names and preserving the source `option` value as `legacy_option` because its original meaning is unknown. The source table remains unchanged; do not rerun this migration after it has been applied.

The one-time `database/migrations/005_import_room_calendars.sql` copies legacy calendar links into `villa_stankovic.room_calendars` and remaps original apartment IDs to the resequenced apartment IDs. It preserves each original ID in `legacy_apartment_id`; the inactive link for removed apartment 5 has a `NULL` `apartment_id` and must not be assigned to new apartment 5 (Room #5). The source table remains unchanged; do not rerun this migration after it has been applied.

The facility manager is at `/admin/facilities.php`. Apply `database/migrations/006_manage_facilities.sql` to seed editable English and Montenegrin facility text. Admins can add facilities, edit their titles and descriptions in both languages, replace photos, and remove facilities. Photos are center-cropped in the browser to 620 × 400 JPEGs and validated by the server; the web server needs write access to `assets/images/facilities/`.

Room prices are managed from each room’s detail calendar at `/admin/availability.php`. Apply the one-time `database/migrations/007_manage_room_pricing.sql` to create date-range nightly rates and seed the current year from the existing monthly apartment prices. The original apartment fields and legacy database remain unchanged. Rate periods use inclusive dates, may not overlap for a room, and must cover a full year before that room’s starting nightly price is shown on the public accommodation pages.

For a local XAMPP password hash, run `C:\xampp\php\php.exe -r '$password = rtrim(fgets(STDIN), "\r\n"); echo password_hash($password, PASSWORD_DEFAULT), PHP_EOL;'`, type the password in the terminal, then copy only the resulting hash into the local admin config. Do not send the password or hash in chat.

Calendar-feed synchronization remains external to this application; imported feed rows become available to the admin date picker after the import job saves them to `bookings`.
