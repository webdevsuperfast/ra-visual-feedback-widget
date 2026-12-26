# Repository Guidelines

## Project Overview

WordPress plugin (PHP 7.4+, WP 6.4+). Turns any page into a collaborative visual-feedback workspace: viewers click DOM elements to leave anchored threaded comments with screenshots/attachments, replies, and resolve workflow, plus optional ClickUp sync.

## Architecture & Data Flow

- Backend: static PHP utility classes + one `REST_Controller` doing all reads/writes against two custom `$wpdb` tables. No namespaces, no framework, no autoloader.
- Frontend: single vanilla-DOM TS widget (`src/main.ts`) bootstrapped from `window.RAVisualFeedbackWidgetData`. No framework; plain mutable `state` + `refs`, string-template rendering in `src/ui.ts`.
- Uploads delegated to pluggable storage-provider interface (`includes/storage/`).
- Flow:
  1. Boot: `ra-visual-feedback-widget.php` → `Plugin::init()` on `plugins_loaded` → migrations, REST routes, shortcode/footer root, asset enqueue.
  2. Config injection: `Frontend::get_frontend_data_static()` JSON-encoded via `wp_add_inline_script(..., 'before')` (nonces, `pageUrl`, theme, `permissions.canComment`, upload limits, ~50 `strings.*`).
  3. Read: `GET /threads?url=` → `normalize_page_url()` → `md5(page_hash)` → `SELECT ... WHERE page_hash=%s` + batched replies → `format_thread_payload()` (snake→camelCase, adds `contentIsHtml`, `canResolve`) → `state.threads` → `renderToolbar/renderPanel/renderMarkers`.
  4. Annotate: comment-mode hover/click → `captureAnchor()` (`selector`, `anchorX/Y`, `offsetX/Y`) → popover; optional `html2canvas` screenshot (base64 data URI) + `POST /upload` first for attachments.
  5. Write: `POST /threads` → nonce + `viewer_can_access()` → `Plugin::sanitize_*` → `$wpdb->insert` → `Notifier` + `push_feedback_to_clickup()` → 201 full thread → `upsertThread` + re-render.
  6. Reply (`POST /threads/{id}/replies`, 409 if resolved) bumps `updated_at`; Resolve (`POST /threads/{id}/resolve`, gated by `viewer_can_resolve()`: author or `edit_posts`) sets `status='resolved'` and hides thread unless `showResolved`.
- Permission model is dual: view/comment gate (`viewer_can_access()`: `authenticated` vs `guests` + configured guest URL parameter, e.g. `?ravfw=testing`; a bare token keeps the legacy `rafvw` key) mirrored by `permissions.canComment`; resolve gate (`viewer_can_resolve()`) mirrored by `thread.canResolve`.
- Markers reposition on scroll/resize via `getAnchorPosition()` (selector rect × offset first, stored page coords fallback).

## Key Directories

- `includes/` — all PHP classes, flat, `RA_Visual_Feedback_Widget_*` prefix.
- `includes/storage/` — `interface-...-storage-provider.php` + `WP_Media` (default), `S3` (custom SigV4). Extend via `ra_visual_feedback_widget_storage_providers` filter.
- `src/` — TS widget: `main.ts` (controller, 1253 lines), `api.ts`, `state.ts`, `types.ts`, `ui.ts` (~1097 lines templates), `editor.ts` (lazy Lexical adapter), `lexical-editor.ts` (Lexical runtime chunk), `screenshot.ts` (lazy html2canvas), `utils.ts`, `style.css` (BEM-ish `ra-visual-feedback-*`, `[data-theme]` vars, root `z-index:999999; pointer-events:none`).
- `assets/dist/` — committed Vite output: `widget.js` (entry), `widget.css`, `lexical-editor.js` + `html2canvas.js` (dynamic-import chunks). `assets/lib/` are unused legacy copies, excluded from zips.
- `assets/js/admin-clickup.js` + `assets/css/admin-clickup.css` — hand-written IIFE 5-step ClickUp wizard (not Vite-built), reads `raVisualFeedbackWidgetClickUpData`.

## Development Commands

```sh
npm run dev      # bare Vite server (no WP proxy; verify via rebuilt dist)
npm run build    # tsc && vite build → regenerates all of assets/dist/ (emptyOutDir:true)
npm run preview  # serve built bundle
composer install # no-op (empty require); CI parity: composer install --no-dev --optimize-autoloader
```

Rebuild `assets/dist/` and commit before tagging — CI never runs npm.

## Code Conventions & Common Patterns

- PHP: every file starts `if ( ! defined( 'ABSPATH' ) ) { exit(); }`. New classes MUST be added to `require_once` list in `ra-visual-feedback-widget.php:35-57` (storage files also require own deps). Classes `RA_Visual_Feedback_Widget_<Thing>` in `includes/class-ra-visual-feedback-widget-<thing>.php`; hooks as `array( $this, 'method' )`.
- PHP style: long-form `array()`, tabs, trailing commas, full docblocks (`@package RAVisualFeedbackWidget`, `@param`/`@return`), typed signatures (`: void`, `: array`, `?array`).
- Errors: return `new WP_Error( 'ra_visual_feedback_widget_<slug>', esc_html__( ... ), array( 'status' => 4xx|5xx ) )`; never `wp_die`/throw. i18n uses literal `'ra-visual-feedback-widget'` domain + `esc_html__/esc_html/esc_url/wp_kses_post/sanitize_text_field/sanitize_email/(int)` casts.
- DB: `global $wpdb;`, table names via `Activator::get_feedback_table_name()/get_replies_table_name()`, `%i` identifier placeholders; integer-only `IN ({$ids_sql})` needs `// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- ... integers`. Migrations are additive-only: add `migrate_<x>_column()` guarded by `SHOW COLUMNS`, bump `Plugin::DB_VERSION`.
- TS: factories `createInitialState(config)/createInitialRefs()` (no store), pure `render*(config, state, refs)` in `ui.ts`, event delegation via `closest('[data-action]')`, all markup through `escapeHtml/escapeAttribute`, raw HTML only when `contentIsHtml`. All network via `apiRequest()` in `src/api.ts` (`credentials:'same-origin'`, `X-WP-Nonce` + `X-RA-Visual-Feedback-Widget-Nonce`, FormData or JSON). Heavy libs via `await import('./lexical-editor')` (through `loadLexical()` in `editor.ts`) / `await import('html2canvas')`. Never hard-code REST/nonce/URL — read `window.RAVisualFeedbackWidgetData`.
- Settings: single option `ra_visual_feedback_widget_settings` merged with defaults on read; enums whitelisted twice (`auth_rule ∈ {authenticated,guests}`, `theme ∈ {light,dark,system}`, `max_upload_size` clamped 1–64). Provider creds nested under `storage_providers[<key>]`.

## Important Files

- `ra-visual-feedback-widget.php` — constants (`RA_VISUAL_FEEDBACK_WIDGET_VERSION=1.1.1`, `REST_NAMESPACE='ra-visual-feedback-widget/v1'`, `OPTION_NAME`, `DB_VERSION='1.4.1'`), manual requires, `plugins_loaded` boot.
- `includes/class-ra-visual-feedback-widget-plugin.php` — `get_default_settings/get_settings`, `viewer_can_access/viewer_can_resolve`, `normalize_page_url/get_page_hash`, `verify_request_nonce`, `sanitize_selector/comment_content/screenshot_uri`.
- `includes/class-ra-visual-feedback-widget-rest-controller.php` — routes `/threads`, `/threads/{id}/replies`, `/threads/{id}/resolve`, `/upload`, `/clickup/*`; `format_thread_payload`.
- `includes/class-ra-visual-feedback-widget-frontend.php:97` — `get_frontend_data_static()` (JS contract).
- `includes/class-ra-visual-feedback-widget-asset-loader.php:51` — `enqueue_local_assets()` (`filemtime` cache-bust, inline data; icons bundled via Vite from `@lucide/icons`).
- `includes/class-ra-visual-feedback-widget-admin.php` — Settings API page (Settings > Visual Feedback Widget), `sanitize_settings`, ClickUp wizard assets.
- `includes/class-ra-visual-feedback-widget-threads-admin.php` — Feedback menu (`admin.php?page=ra-visual-feedback-widget-threads`, `edit_posts`): list page, thread detail (`&thread={id}`), nonce-checked resolve/reopen/delete via `admin-post.php` (`ra_visual_feedback_widget_thread_action`), bulk delete via `admin_init`; `delete_posts` gates deletion. Styles in `assets/css/admin-threads.css`.
- `includes/class-ra-visual-feedback-widget-threads-list-table.php` — `WP_List_Table` for threads (20/page): search across content/page/author, `open`/`resolved` views, allowlisted `orderby`/`order`, batched reply counts; requires `class-wp-list-table.php` when `WP_List_Table` is absent.
- `includes/class-ra-visual-feedback-widget-activator.php` — `create_tables` + `migrate_*`, `plugins_loaded` upgrade check. `uninstall.php` drops tables + 2 options.
- Configs: `vite.config.ts` (`outDir:'assets/dist'`, `format:'es'`, `target:'es2020'`, alias `@→src/`), `tsconfig.json` (`strict:true`, `noEmit`, `module:ESNext`), `package.json`, `composer.json` (empty), `.github/workflows/deploy.yml`.

## Runtime/Tooling Preferences

- Runtime: PHP 7.4+ (CI packages on PHP 8.3 + `mbstring,openssl,json,dom,curl`), WP 6.4+ (tested to 7.1), Node 18/20+ implied (Vite 5, no `engines`/`.nvmrc`), browser `es2020`.
- Package manager: npm only (`package-lock.json` v3 committed; `yarn/pnpm` locks ignored). Composer manifest is empty; `vendor/autoload.php` loaded only if present.
- Build: `tsc` is typecheck-only; Vite emits fixed names (`[name].js/[name].[ext]`, `sourcemap:false`). Admin ClickUp JS/CSS stay hand-written outside Vite.
- Deploy: push `main`/tag → `composer install --no-dev` → zip (excludes `src/*`, `assets/lib/*`, `node_modules/*`, configs, and dev-only files `.github/`, `.gitignore`, `AGENTS.md`, `.pcpignore`) → GH release on tags. Keep version strings in sync (WP header/const/readme Stable tag synced at `1.1.1`; `package.json` version `1.0.5` is pre-existing drift, untouched).
- Plugin Check (local checkout): `wp plugin check ra-visual-feedback-widget --use-pcpignore` — `.pcpignore` excludes the dev-only files above from the scan; the release zip already omits them. Run dynamic filter queries through per-fragment `$wpdb->prepare()` (and `sanitize_sql_orderby()` for ORDER BY) so `PluginCheck.Security.DirectDB` passes without suppression.

## Testing & QA

- No test suite, no PHPUnit, no JS runner, no PHPCS/ESLint/Prettier config, no `tests/` or `*.test.*`. `npm run build` (strict `tsc`) is the only automated gate; CI runs zero checks (does not build JS, lint PHP, or verify PHP 7.4 compat).
- Verify manually: `php -l` per changed file + activation on WP 6.4+/PHP 7.4; in-browser: comment mode, anchored markers surviving scroll/resize, threads/replies/resolve, device presets, screenshot capture, upload via each provider, guest `?ravfw=testing` token (or legacy `?rafvw=`), ClickUp wizard (`manage_options` routes).
- WPCS escapes are manual but required: inline `phpcs:disable/ignore <Sniff> -- justification` (e.g. direct `$wpdb` queries, `NonceVerification` for read-only token, `OffloadedContent` in S3).
