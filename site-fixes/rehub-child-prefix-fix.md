# rehub-child `functions.php` — undefined `$prefix` (line 71)

Error log:

```text
PHP Warning: Undefined variable $prefix in .../devices/wp-content/themes/rehub-child/functions.php on line 71
```

## Fix on server

1. Edit `wp-content/themes/rehub-child/functions.php` on the **devices** install.  
2. Go to **line 71** (inside the function that uses `$prefix`).  
3. At the **top of that function**, add:

```php
if ( ! isset( $prefix ) ) {
	$prefix = '';
}
```

If `$prefix` should come from a filter or theme option, set it explicitly instead of an empty string.

4. Save, clear WP Rocket cache on devices, reload wp-admin once and confirm the warning is gone from `debug.log`.

This warning is **devices-only** and is **not** the main cause of news Discover traffic loss.