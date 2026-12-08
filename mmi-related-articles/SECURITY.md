# Security (MMI Related Articles)

## What is protected

- **AJAX search** — logged-in editors only (`wp_ajax_*`, no public `nopriv`), WordPress nonce, `edit_posts` + per-post `edit_post` where required.
- **Rate limit** — 40 requests per minute per user (blocks search spam / DoS).
- **Input** — search stripped/sized (max 80 chars, 8 words); SQL via `$wpdb->prepare` + `esc_like`; title-only queries scoped with `mmi_ra_title_query`.
- **Saved IDs** — max 30 posts; only `post` type; published on frontend; draft/private only if editor can edit that post.
- **Meta key** — `show_in_rest` off; `auth_callback` requires `edit_post`; CSRF nonce on save.
- **Directories** — `index.php` silence files in plugin folders.

## Recommendations

- Keep WordPress core, theme, and plugins updated.
- Use strong admin passwords and 2FA.
- Limit `manage_options` / `edit_posts` to trusted users.