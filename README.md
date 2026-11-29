# TidyRox Forms to Sheets

A small WordPress plugin that sends [Contact Form 7](https://wordpress.org/plugins/contact-form-7/), [WPForms](https://wordpress.org/plugins/wpforms-lite/), [Fluent Forms](https://wordpress.org/plugins/fluentform/), and [Gravity Forms](https://www.gravityforms.com/) submissions to a webhook you control — typically a [Google Apps Script](apps-script/README.md) web app that appends a row to a Google Sheet.

The plugin is a public portfolio piece by [Daniel Dorunga](https://danieldorunga.ro) / TIDYROX S.R.L. It demonstrates production WordPress plugin patterns (Settings API, custom tables, WP-Cron retries, a Gutenberg block) and a signed webhook integration. Review the code before you use it on a live site. It is **not** a WordPress.org plugin (yet) and it does **not** send data to TidyRox — only to the URL you configure.


**Try it in WordPress Playground (no install):**
[Launch the demo](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/sharck77/wp-forms-to-sheets/main/blueprint.json)

You will land on **Settings → Forms to Sheets**, already logged in as admin. Contact Form 7 and a demo contact page (`/contact-demo/`) are included. Add your own webhook URL and shared secret to deliver submissions.

## Features

- Hooks into CF7, WPForms, Fluent Forms, and Gravity Forms when those plugins are present (and only if you enable them).
- Admin settings page built on the Settings API: nonces, `manage_options` capability checks, sanitization, and late escaping.
- Per-form field mapping (JSON) or pass-through of every field.
- HMAC-SHA256 signed POST (`X-FTSW-Signature` / `X-FTSW-Timestamp`, plus `ts` and `sig` query arguments for Apps Script, which cannot read custom headers).
- Retry queue via WP-Cron with exponential backoff (5 minutes, 15, 45, … capped at 24 hours).
- Duplicate protection with a SHA-256 submission hash (entry ID when the form plugin provides one; otherwise a hash of the field payload).
- Delivery log: custom table, WP_List_Table, payload viewer, retry and delete (including bulk).
- Uninstall routine drops the table, deletes options, and unschedules cron events.
- Translation-ready (`forms-to-sheets-webhook` text domain, `/languages`).
- Gutenberg block **Forms to Sheets Status** and `[ftsw_status]` shortcode — aggregate counts only, no personal data.
- Companion Apps Script that validates the signature, appends a row, and skips hashes it has already stored.

## Screenshots

Settings, delivery log, and the status widget (captured from a local WordPress session):

| Settings | Delivery log | Status widget |
| --- | --- | --- |
| ![Settings screen](screenshots/settings.png) | ![Delivery log](screenshots/delivery-log.png) | ![Status widget](screenshots/status-widget.png) |

## How a submission is delivered

```
Form plugin hook
        │
        ▼
  Normalize fields ──► optional per-form map
        │
        ▼
  SHA-256 hash (dedupe) ──► insert log row (unique hash)
        │
        ▼
  POST signed JSON to webhook
        │
        ├── 2xx → status = success
        └── error → pending / failed, retry with backoff
```

A custom integration can push a submission without a supported form plugin:

```php
do_action( 'ftsw_ingest', 'my-source', 'form-id', 'Form title', array( 'Email' => 'ada@example.com' ), 'entry-1' );
```

## Installation

1. Download the repository or clone it into `wp-content/plugins/wp-forms-to-sheets`.
2. Activate **TidyRox Forms to Sheets** in WordPress.
3. Go to **Settings → Forms to Sheets**.
4. Deploy the companion script (next section) and paste the web app URL plus the shared secret. The webhook URL must be HTTPS, except `http://localhost` and `http://127.0.0.1` for local testing.
5. Click **Send test payload**, then check the delivery log and your Sheet.

## Companion Google Apps Script

The receiving end lives in [`apps-script/`](apps-script/). Short version:

1. Create a Google Sheet and copy its ID from the URL.
2. **Extensions → Apps Script**, paste [`apps-script/Code.gs`](apps-script/Code.gs) and [`apps-script/appsscript.json`](apps-script/appsscript.json).
3. Set script properties:
   - `SHARED_SECRET` — the same value as in the plugin
   - `SHEET_ID` — the spreadsheet ID (optional if the script is bound to the Sheet)
   - `SHEET_NAME` — optional, default `Submissions`
4. **Deploy → New deployment → Web app**. Execute as: **Me**. Who has access: **Anyone**.
5. Paste the web app URL into the plugin and send a test payload.

The script rejects missing or invalid signatures, rejects timestamps older than five minutes, writes a header row if needed, and will not append a second row for the same hash.

## Field mapping

Leave the mapping field as `[]` to send every field as-is. To rename fields for one form:

```json
[
  {
    "source": "contact-form-7",
    "form_id": "5",
    "map": {
      "your-name": "Name",
      "your-email": "Email",
      "your-message": "Message"
    }
  }
]
```

`source` is one of `contact-form-7`, `wpforms`, `fluent-forms`, `gravity-forms`. `form_id` is the ID assigned by that form plugin.

## Security notes

- The shared secret is stored in the WordPress options table and is never re-displayed in full. Generating a new secret shows it once.
- Payloads may contain personal data. Only administrators can view the log. You can shorten retention or disable payload storage (retries need a stored payload).
- Requests use HTTPS, `sslverify` is on, and the body is signed with HMAC-SHA256 of `{timestamp}.{raw_body}`.
- Uninstalling the plugin from the Plugins screen removes the log table and settings.

## Development

```bash
# Syntax check, crypto unit tests, and a signed POST against a local mock webhook
bash tests/run.sh

# Optional: WordPress coding standard (after composer install)
composer install
composer phpcs
```

`includes/class-ftsw-crypto.php` has no WordPress dependency so the hash, signature, and backoff helpers can be tested with plain `php`.

A sample GitHub Actions workflow lives at [`docs/github-actions-ci.yml`](docs/github-actions-ci.yml). The token used to publish this repository could not push files under `.github/workflows/` (missing `workflow` scope); copy that file there if you want CI on GitHub.

A Playground-compatible `blueprint.json` is in the repository root. After you push to `main`, this URL boots a disposable site:

```
https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/sharck77/wp-forms-to-sheets/main/blueprint.json
```

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
