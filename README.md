# Anywhere But Hollywood (custom code)

Private GitLab copy of site-specific WordPress code. This is **not** a full WordPress install.

Tracked paths:

- `wp-content/mu-plugins/abh-site.php`
- `wp-content/mu-plugins/abh/` (library, movie pages, JustWatch/TMDB providers, update guards)
- `wp-content/mu-plugins/abh/exports/` (Additional CSS, Formidable view 7325, WPCode dumps)
- `docs/` (ingestion and editorial architecture decision records — no code)
- `tests/` + `playwright.config.js` (Playwright end-to-end suite; `package.json` pins `@playwright/test`)

Do not commit `wp-config.php`, Kinsta mu-plugins, uploads, or third-party plugins/themes.

## Running the tests

The Playwright suite lives here and is **tracked**, not ignored. It drives the
DevKinsta site at `https://anywherebuthollywood.local`; the PHP helpers in
`tests/support/` are already inside the DevKinsta container (the suite sits in the
mounted site directory), so no helper-copy step is needed.

```bash
npm ci
npm test                 # chromium + mobile
npm run test:anonymous   # guest-only specs, safe to point at staging
```

The suite was briefly kept in a separate `anywherebuthollywood-playwright` repo
after a DevKinsta pull deleted it. That repo is retired — this is the one copy.

Additional CSS in the database is the live source; `exports/additional-css.css` is the last exported copy.
