# Companion Google Apps Script

This folder is the receiving end of the WordPress plugin.

1. Create a Google Sheet.
2. **Extensions → Apps Script** and copy `Code.gs` plus `appsscript.json`.
3. Set script properties `SHARED_SECRET` and `SHEET_ID` (see comments in `Code.gs`).
4. Deploy as a web app (Execute as: Me, Who has access: Anyone).
5. Paste the web app URL into **Settings → Forms to Sheets** in WordPress, together with the same secret.
6. Click **Send test payload**.

The script validates an HMAC-SHA256 signature, rejects stale timestamps, appends a row, and skips hashes it has already stored.
