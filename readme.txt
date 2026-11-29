=== TidyRox Forms to Sheets ===
Contributors: danieldorunga
Tags: forms, webhook, google sheets, contact form 7, wpforms
Requires at least: 6.2
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Send Contact Form 7, WPForms, Fluent Forms, and Gravity Forms submissions to a webhook (for example Google Apps Script → Google Sheets) with retries and a delivery log.

== Description ==

TidyRox Forms to Sheets is a small WordPress plugin that listens for submissions from popular form plugins, signs a JSON payload with HMAC-SHA256, and POSTs it to a webhook you control. A companion Google Apps Script (in the GitHub repository) validates the signature, appends a row to a Google Sheet, and skips duplicate hashes.

This is a public portfolio demonstration by Daniel Dorunga / TIDYROX S.R.L. Review the code before using it on a production site.

= Features =

* Hooks: Contact Form 7 (`wpcf7_submit`), WPForms (`wpforms_process_complete`), Fluent Forms (`fluentform/submission_inserted`), Gravity Forms (`gform_after_submission`)
* Settings API page with capability checks, nonces, sanitization, and escaping
* Per-form field mapping or pass-through JSON
* Retry queue via WP-Cron with exponential backoff
* Duplicate protection via a SHA-256 submission hash
* Delivery log (custom table + WP_List_Table)
* Uninstall cleanup
* Translation-ready
* Gutenberg status widget and `[ftsw_status]` shortcode (aggregate counts only)

== Installation ==

1. Install the plugin from the GitHub repository (or upload the zip).
2. Activate it, then go to Settings → Forms to Sheets.
3. Deploy the companion Apps Script and paste the web app URL plus the shared secret.
4. Send a test payload, or submit a form.

== Frequently Asked Questions ==

= Is this listed on WordPress.org? =

Not at the moment. The source of truth is the GitHub repository.

= Does it send data to TidyRox? =

No. Submissions go only to the webhook URL you configure.

== Changelog ==

= 1.0.0 =
* Initial public release.
