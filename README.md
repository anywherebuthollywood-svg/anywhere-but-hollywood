# Anywhere But Hollywood (custom code)

Private GitLab copy of site-specific WordPress code. This is **not** a full WordPress install.

Tracked paths:

- `wp-content/mu-plugins/abh-site.php`
- `wp-content/mu-plugins/abh/` (library, movie pages, JustWatch/TMDB providers, update guards)
- `wp-content/mu-plugins/abh/exports/` (Additional CSS, Formidable view 7325, WPCode dumps)
- `docs/` (ingestion and editorial architecture decision records — no code)

Do not commit `wp-config.php`, Kinsta mu-plugins, uploads, or third-party plugins/themes.

Additional CSS in the database is the live source; `exports/additional-css.css` is the last exported copy.
