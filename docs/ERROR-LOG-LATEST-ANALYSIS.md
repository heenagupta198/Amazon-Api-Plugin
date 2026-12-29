# latest-errors.txt analysis (29 Dec 2026)

Snapshot: ~1,000 lines, **~20 minutes** of logging (`08:30–08:50 UTC`). **No PHP Fatal errors** in this file.

## Summary table

| Count | Severity | Site | File / cause | Discover impact? |
|------:|----------|------|--------------|------------------|
| 631 | Notice | **/devices/** | WP Rocket `rocket` textdomain loaded before `init` | **No** (devices store, noise only) |
| 241+ | Warning | **/devices/** `wp-admin` | `Undefined array key 2` in `plugin.php` / `menu-header.php` | **No** (admin UI only) |
| 5 | Warning | **/devices/** | `rehub-child/functions.php` line 71 — undefined `$prefix` | **No** unless same code runs on front (usually admin/cron) |
| 8 | Warning | **News** (`public_html`) | TagDiv `td-cloud-library` … `tdb_functions.php:456` — **Array to string conversion** | **Maybe** — if `WP_DEBUG_DISPLAY` prints warnings into article HTML |
| 0 | Fatal | — | — | — |

## Is this the root cause of Discover dropping to zero?

**Probably not by itself.** This log does not show crawlers being blocked, fatal errors, or mass front-end failures on the **news** site. It is mostly:

1. **Devices subsite** traffic + **wp-admin** warnings  
2. **WP_DEBUG_LOG** enabled, so benign notices are duplicated hundreds of times per minute  

What **can** hurt Discover (indirectly):

- **`WP_DEBUG_DISPLAY` true** on production → PHP warnings injected into HTML → Google sees broken markup / quality signals. **Fix:** log only, never display (see below).  
- **TagDiv Cloud Library** warnings on real article requests → same if displayed; also update Newspaper + td-cloud-library to latest compatible versions.  
- **Sucuri / WAF / bot rules** — not visible in PHP error logs; keep investigating separately.

This log **does not replace** Search Console (Discover chart, crawl stats, URL inspection) or Sucuri audit logs.

## Fixes (in order)

### 1. `wp-config.php` on **both** news and devices (production)

```php
define( 'WP_DEBUG', true );          // optional: set false when stable
define( 'WP_DEBUG_LOG', true );     // write to wp-content/debug.log
define( 'WP_DEBUG_DISPLAY', false ); // MUST be false on live site
@ini_set( 'display_errors', 0 );
```

### 2. Install **MMI Site Guard** (this repo)

Zip: `mmi-site-guard.zip` — blocks display on front-end and strips broken admin menu entries.

### 3. Devices: `rehub-child/functions.php` line 71

Open the child theme file on the server and ensure `$prefix` is defined **before** use, e.g. at the start of the callback on that line:

```php
$prefix = isset( $prefix ) ? $prefix : '';
```

(Adjust to match the real function — the goal is no undefined variable on front/admin loads.)

### 4. News: TagDiv `td-cloud-library`

- Update **Newspaper** theme and **tagDiv Cloud Library** plugin to versions TagDiv documents for your WP version.  
- If warnings continue after update, open a TagDiv support ticket with the exact line `tdb_functions.php:456`.  
- Do **not** hack core TagDiv files on production without a backup.

### 5. Devices: WP Rocket notice

Harmless for SEO. Update WP Rocket when a release addresses WP 6.7+ JIT textdomain notices, or ignore while `WP_DEBUG_DISPLAY` is off.

### 6. Admin menu `Undefined array key 2`

Usually a plugin registers a menu/submenu without a valid slug (third argument). **MMI Site Guard** removes broken entries so wp-admin stops warning. Long-term: deactivate plugins one-by-one on devices admin to find the culprit (often a leftover or WooCommerce extension).

## Verify after changes

```bash
curl -sI -A "Googlebot" "https://www.mymobileindia.com/" | head -5
```

Response should be `200` with **no** `PHP Warning` text in body:

```bash
curl -s -A "Googlebot" "https://www.mymobileindia.com/" | head -c 500
```