# Villa Stankovic website

A lightweight PHP website refresh for Villa Stankovic, built with PHP, semantic HTML, CSS, and a small amount of vanilla JavaScript. The refreshed public pages share a responsive layout and retain the original logo and navy-and-gold palette.

## Run locally

Place the project in an Apache document root such as `C:\xampp\htdocs\villa-stankovic-ai` and open it through XAMPP, or run PHP's local server from the project directory:

```sh
php -S 127.0.0.1:8000
```

Then visit `http://127.0.0.1:8000`.

## Languages

English is the default language. Visitors can choose Serbian (Latin script) with the EN/SR switch in the header; the choice is remembered in a one-year cookie. A language can also be selected directly with `?lang=en` or `?lang=sr`. English source text and Serbian translations are maintained in `includes/translations/`.

## Current scope

- Public home, accommodation list and detail, about, facilities, and contact pages.
- Accommodation content and the imported static photo galleries live in `includes/stays.php`; the public pages do not connect to the legacy database.
- The contact form uses the local `C:\xampp\htdocs\smtpConfig.php` settings and PHPMailer from the legacy site's `vendor` directory. reCAPTCHA credentials are kept in the ignored `includes/local-secrets.php` file and must not be committed; add the development hostname to the reCAPTCHA allowlist to test locally.
- The contact map uses the `google_api_key` and `google_place_id` values in `smtpConfig.php`.
- Booking, database, and management-console behavior has not been migrated.
