# MyMobileIndia Content Intelligence — Installation and Operations

## Requirements

- WordPress 6.0+ on the main MyMobileIndia.com installation (not the `/devices/` site)
- PHP 8.0+ with OpenSSL
- Yoast SEO (post-level robots meta supported)
- Outbound HTTPS to `googleapis.com` and `accounts.google.com`
- Server cron recommended to drive `wp-cron.php` on a fixed schedule

## Installation

1. Copy the `mmi-content-intelligence` folder to `wp-content/plugins/`.
2. Activate **MyMobileIndia Content Intelligence** in Plugins.
3. Confirm custom tables were created (`wp_mmi_ci_*`).
4. Leave **Report-only mode** enabled for the first production deployment.

## Google Cloud setup

1. Create a Google Cloud project and enable:
   - Google Search Console API
   - Google Analytics Data API
2. Configure OAuth consent (internal or production, as appropriate).
3. Create OAuth 2.0 **Web application** credentials.
4. Add authorized redirect URI:
   - `https://www.mymobileindia.com/wp-admin/admin.php?page=mmi-ci-api-settings&mmi_ci_oauth=1`
5. In **Content Intelligence → API Settings**, enter Client ID, Client Secret, GSC property URL, and GA4 property ID.
6. Click **Connect Google account** and complete OAuth with a user that has GSC + GA4 access.

## Cron (recommended)

Add server cron (example every 15 minutes):

```bash
*/15 * * * * cd /path/to/wordpress && php wp-cron.php >/dev/null 2>&1
```

Scheduled hooks:

- `mmi_ci_daily` — GSC sync, GA4 sync, incremental article scan
- `mmi_ci_weekly` — API health checks
- `mmi_ci_monthly` — full audit, rescoring, monthly CSV (report-only)

## Monthly workflow (report-only)

1. Review **Overview** and **Content Quality Reports** after the monthly job.
2. Download CSV and validate scores on a 100–200 article pilot set.
3. Use **Review and Approval** for candidates only after editorial sign-off.
4. Disable report-only mode only when you are ready to allow manual noindex application.
5. Apply noindex per URL with reason and double confirmation; verify in **Noindex History**.

## Yoast integration

- Only post-level `_yoast_wpseo_meta-robots-noindex` is changed for approved articles.
- Global Yoast settings, other post types, and taxonomies are not modified.
- Rollback restores the stored original robots value (not blindly forced to index).

## Staging checklist (before production)

1. Install on staging.
2. Connect real GSC and GA4 accounts.
3. Run pilot audit on 100–200 articles and manually verify scores.
4. Confirm monthly report contents.
5. Apply noindex only after explicit approval on selected URLs.

## Troubleshooting

- **GSC/GA4 status error**: re-connect OAuth, verify property URL/ID, check weekly logs.
- **Empty dashboard metrics**: queue **daily scan** and wait for jobs (dashboard does not call Google on load).
- **Job stuck**: clear pause in Automation Settings; check **System Logs**; deactivate/reactivate plugin only if needed to reset cron.

## Uninstall

Uninstall removes plugin tables and uploaded reports. **Published posts and Yoast meta are never deleted.**

## Unit tests (developer)

From the plugin directory:

```bash
php tests/UnitTest.php
```

Run the full PHPUnit/WP integration suite on staging before production deployment.