/**
 * TidyRox Forms to Sheets — companion Google Apps Script web app.
 *
 * Setup:
 *   1. Create (or open) a Google Sheet. Note its ID from the URL:
 *      https://docs.google.com/spreadsheets/d/<SHEET_ID>/edit
 *   2. Extensions → Apps Script, paste this file (and appsscript.json).
 *   3. Project Settings → Script properties:
 *        SHARED_SECRET  = the same secret saved in the WordPress plugin
 *        SHEET_ID       = the spreadsheet ID (optional if this script is
 *                         bound to the spreadsheet)
 *        SHEET_NAME     = tab name, default "Submissions"
 *        MAX_SKEW_SEC   = optional, default 300 (5 minutes)
 *   4. Deploy → New deployment → Type: Web app
 *        Execute as: Me
 *        Who has access: Anyone
 *   5. Copy the web app URL into the plugin's Webhook URL field.
 *
 * The WordPress plugin signs the raw JSON body with HMAC-SHA256:
 *   signature = "sha256=" + HMAC_SHA256(timestamp + "." + body, secret)
 * and sends timestamp + signature both as headers (X-FTSW-Timestamp,
 * X-FTSW-Signature) and as query arguments (ts, sig), because Apps
 * Script web apps do not expose custom request headers.
 *
 * Duplicates: if a row with the same Hash already exists, the request
 * is acknowledged but no new row is appended.
 *
 * This is a portfolio companion for https://github.com/sharck77/wp-forms-to-sheets
 * by Daniel Dorunga / TIDYROX S.R.L. No warranty; review before production use.
 */

/**
 * Handle POST from the WordPress plugin.
 *
 * @param {GoogleAppsScript.Events.DoPost} e Event.
 * @return {GoogleAppsScript.Content.TextOutput}
 */
function doPost(e) {
  try {
    var props = PropertiesService.getScriptProperties();
    var secret = props.getProperty('SHARED_SECRET') || '';
    if (!secret) {
      return json_(401, { ok: false, error: 'SHARED_SECRET is not set in script properties.' });
    }

    var raw = (e && e.postData && e.postData.contents) ? e.postData.contents : '';
    if (!raw) {
      return json_(400, { ok: false, error: 'Empty body.' });
    }

    var params = (e && e.parameter) ? e.parameter : {};
    var timestamp = String(params.ts || '');
    var signature = String(params.sig || '');

    if (!timestamp || !signature) {
      return json_(401, { ok: false, error: 'Missing ts or sig query arguments.' });
    }

    var skew = parseInt(props.getProperty('MAX_SKEW_SEC') || '300', 10);
    if (!isFinite(skew) || skew <= 0) {
      skew = 300;
    }
    var tsNum = parseInt(timestamp, 10);
    var nowSec = Math.floor(Date.now() / 1000);
    if (!isFinite(tsNum) || Math.abs(nowSec - tsNum) > skew) {
      return json_(401, { ok: false, error: 'Timestamp is too old or too far in the future.' });
    }

    if (!signatureEquals_(signature, computeSignature_(timestamp, raw, secret))) {
      return json_(401, { ok: false, error: 'Invalid signature.' });
    }

    var payload = JSON.parse(raw);
    if (!payload || typeof payload !== 'object') {
      return json_(400, { ok: false, error: 'Body is not a JSON object.' });
    }

    var sheet = openSheet_(props);
    ensureHeader_(sheet);

    var hash = String(payload.hash || '');
    if (hash && findHashRow_(sheet, hash) > 0) {
      return json_(200, { ok: true, duplicate: true, hash: hash });
    }

    var site = payload.site || {};
    var fields = payload.fields || {};
    var row = [
      new Date(),
      hash,
      payload.source || '',
      payload.form_id || '',
      payload.form_title || '',
      payload.entry_id || '',
      payload.submitted_at || '',
      site.name || '',
      site.url || '',
      firstOf_(fields, ['Email', 'email', 'your-email', 'E-mail']),
      firstOf_(fields, ['Name', 'name', 'your-name', 'Full name']),
      firstOf_(fields, ['Message', 'message', 'your-message', 'Comments']),
      JSON.stringify(fields)
    ];

    sheet.appendRow(row);
    return json_(200, { ok: true, duplicate: false, hash: hash });
  } catch (err) {
    return json_(500, { ok: false, error: String(err && err.message ? err.message : err) });
  }
}

/**
 * Health check for a GET in the browser.
 *
 * @return {GoogleAppsScript.Content.TextOutput}
 */
function doGet() {
  return json_(200, {
    ok: true,
    service: 'tidyrox-forms-to-sheets',
    hint: 'POST a signed JSON payload from the WordPress plugin.'
  });
}

/**
 * Compute sha256=<hex> HMAC.
 *
 * @param {string} timestamp Unix timestamp.
 * @param {string} body Raw body.
 * @param {string} secret Shared secret.
 * @return {string}
 */
function computeSignature_(timestamp, body, secret) {
  var raw = Utilities.computeHmacSha256Signature(String(timestamp) + '.' + String(body), secret);
  var hex = raw.map(function (b) {
    var v = (b < 0 ? b + 256 : b).toString(16);
    return v.length === 1 ? '0' + v : v;
  }).join('');
  return 'sha256=' + hex;
}

/**
 * Timing-aware-enough comparison (Apps Script has no hash_equals).
 *
 * @param {string} provided Provided signature.
 * @param {string} expected Expected signature.
 * @return {boolean}
 */
function signatureEquals_(provided, expected) {
  if (typeof provided !== 'string' || typeof expected !== 'string') {
    return false;
  }
  if (provided.length !== expected.length) {
    return false;
  }
  var diff = 0;
  for (var i = 0; i < provided.length; i++) {
    diff |= provided.charCodeAt(i) ^ expected.charCodeAt(i);
  }
  return diff === 0;
}

/**
 * Open the destination sheet.
 *
 * @param {GoogleAppsScript.Properties.Properties} props Script properties.
 * @return {GoogleAppsScript.Spreadsheet.Sheet}
 */
function openSheet_(props) {
  var id = props.getProperty('SHEET_ID');
  var name = props.getProperty('SHEET_NAME') || 'Submissions';
  var ss;

  if (id) {
    ss = SpreadsheetApp.openById(id);
  } else {
    try {
      ss = SpreadsheetApp.getActiveSpreadsheet();
    } catch (ignore) {
      ss = null;
    }
  }

  if (!ss) {
    throw new Error('Set SHEET_ID in script properties, or bind this script to a spreadsheet.');
  }

  var sheet = ss.getSheetByName(name);
  if (!sheet) {
    sheet = ss.insertSheet(name);
  }
  return sheet;
}

/**
 * Write a header row if the sheet is empty.
 *
 * @param {GoogleAppsScript.Spreadsheet.Sheet} sheet Sheet.
 */
function ensureHeader_(sheet) {
  if (sheet.getLastRow() > 0) {
    return;
  }
  sheet.appendRow([
    'Received At',
    'Hash',
    'Source',
    'Form ID',
    'Form Title',
    'Entry ID',
    'Submitted At',
    'Site Name',
    'Site URL',
    'Email',
    'Name',
    'Message',
    'Fields (JSON)'
  ]);
  sheet.getRange(1, 1, 1, 13).setFontWeight('bold');
  sheet.setFrozenRows(1);
}

/**
 * 1-based row index of a hash, or 0.
 *
 * @param {GoogleAppsScript.Spreadsheet.Sheet} sheet Sheet.
 * @param {string} hash Hash.
 * @return {number}
 */
function findHashRow_(sheet, hash) {
  if (!hash) {
    return 0;
  }
  var last = sheet.getLastRow();
  if (last < 2) {
    return 0;
  }
  var values = sheet.getRange(2, 2, last - 1, 1).getValues();
  for (var i = 0; i < values.length; i++) {
    if (String(values[i][0]) === hash) {
      return i + 2;
    }
  }
  return 0;
}

/**
 * First present field among candidate names.
 *
 * @param {Object} fields Fields.
 * @param {string[]} names Candidate keys.
 * @return {string}
 */
function firstOf_(fields, names) {
  if (!fields || typeof fields !== 'object') {
    return '';
  }
  for (var i = 0; i < names.length; i++) {
    if (Object.prototype.hasOwnProperty.call(fields, names[i]) && fields[names[i]] != null && fields[names[i]] !== '') {
      return String(fields[names[i]]);
    }
  }
  return '';
}

/**
 * JSON response. Apps Script web apps always return HTTP 200 to the
 * client; the `status` field in the body is informational. The plugin
 * treats any 2xx with a parsed body as success.
 *
 * @param {number} status Informational status.
 * @param {Object} body Body.
 * @return {GoogleAppsScript.Content.TextOutput}
 */
function json_(status, body) {
  body.status = status;
  return ContentService
    .createTextOutput(JSON.stringify(body))
    .setMimeType(ContentService.MimeType.JSON);
}
