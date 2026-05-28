=== Club Records Snap ===
Contributors: brentwoodbeagles
Tags: athletics, records, power of 10, club, sports, claude, ocr
Requires at least: 6.0
Tested up to: 6.6
Requires PHP: 7.4
Stable tag: 1.0.3
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Maintain a UK athletics club's age-group records by importing your existing Ninja Tables records, then dropping in Power of 10 screenshots — Claude OCR extracts the new performances, you review, and the records update.

== Description ==

Three-step workflow:

1. **Seed once** from the legacy Ninja Tables records on your site (one click).
2. **Drop screenshots** of Po10 rankings into the Upload page. The plugin sends each to the Claude API (vision) which extracts every result row.
3. **Review and accept** — see CREATE/UPDATE/SKIP suggestions vs your current records, tick the ones you want to commit, save.

No CAPTCHAs, no queue management, no agent loop. You manually capture screenshots from Po10 when you spot new performances, plugin handles the rest.

UKA Competition Rules (TR3 S2 / TR3 S4) are built in — disallowed (event, age_group) combinations (U14 Marathon, U14 Triple Jump, U16 race over 3000m, etc.) are never shown.

The public table is rendered via `[crs_records]` with built-in W/M/All radio filter and hide-empty toggle.

== Installation ==

1. Upload `club-records-snap.zip` via Plugins → Add New → Upload.
2. Activate.
3. Open "Club Records" in wp-admin.
4. Click "Run seed now" on the dashboard to import your existing Ninja Tables records.
5. In Settings, paste your Claude API key (get one at console.anthropic.com).
6. Use the Upload Screenshot page to start adding new records from Po10 screenshots.

== Frequently Asked Questions ==

= Where do I get a Claude API key? =

console.anthropic.com → Settings → API keys. Starts with `sk-ant-`. Costs roughly $0.001 per screenshot with Claude Haiku 4.5.

= Can it work without Po10 / without screenshots? =

Yes. Use the Records page to add or edit any cell manually.

= What about wind-assisted performances? =

If Claude sees a wind value with a "w" prefix (e.g. "w2.4"), the upload review marks that row as SKIP (wind) so it doesn't become a record.

== Changelog ==

= 1.0.3 =
* Fix (critical): the legacy Ninja Tables seeder mis-bucketed every Senior, u20, u23 and Masters record into the U14 cell. The mapper read the age column from ninja_column_3 only, which is empty on those rows, and then cast the empty ninja_column_4 to integer 0 which falls inside the U14 range. The mapper now reads column_3, then column_2, then column_4, treats empty cells as missing, and recognises v-tags (v35–v80) when they appear in column_4. After installing, click "Run seed now" on the Dashboard — the seed is now idempotent and wipes previous source=ninja_seed rows first, so a re-run rewrites every legacy record into its correct age group. Manually-entered records are untouched.

= 1.0.2 =
* Fix: screenshot review table never appeared even when Claude returned candidates, because user_meta was also being flushed between requests on hosts with aggressive object caches. The upload form now POSTs to the upload page itself and the review renders inline in the same request; the commit form serialises candidates as hidden JSON inputs so no cross-request storage is needed.

= 1.0.1 =
* Fix: admin notices and screenshot-review state were silently lost on hosts whose object cache flushes transients between requests (every action looked like it had done nothing). Notices now travel via URL query params and the review payload is stored in user meta.
* Add: error_log() output for screenshot extraction failures so server logs show exactly what Claude returned.

= 1.0.0 =
* Initial release.
