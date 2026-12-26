# RA Visual Feedback Widget

Turn WordPress pages into collaborative visual feedback workspaces. Users can switch into comment mode, click DOM elements, leave anchored comments, reply in threads, and resolve discussions. Combines device-width preview presets, CSV/JSON import/export of threads, optional S3-compatible attachment storage, and optional ClickUp sync.

## Features

- Click-to-comment UI on frontend
- Navigate mode and Comment mode
- Anchored feedback via selector path and click coordinates
- Threaded replies
- Resolve workflow
- Built-in light, dark, and system themes
- Custom database tables via `$wpdb`
- Custom REST API endpoints
- Settings page in WordPress admin
- Admin listing page for feedback threads (Feedback menu: search, status filter, resolve/reopen, delete, thread detail)
- Auto-inject or manual shortcode mode
- Localized frontend strings via `wp_localize_script()`
- Akismet spam protection for new threads and replies, with an optional admin-defined banned-phrase list

## File structure

- `ra-visual-feedback-widget.php` — plugin bootstrap kept for WordPress compatibility
- `includes/class-ra-visual-feedback-widget-plugin.php` — shared helpers and settings
- `includes/class-ra-visual-feedback-widget-activator.php` — activation and database schema
- `includes/class-ra-visual-feedback-widget-rest-controller.php` — REST routes and CRUD logic
- `includes/class-ra-visual-feedback-widget-admin.php` — settings page and Settings API
- `includes/class-ra-visual-feedback-widget-frontend.php` — asset loading and root renderer
- `includes/class-ra-visual-feedback-widget-spam-guard.php` — Akismet and banned-phrase spam checks for submissions
- `assets/dist/widget.js` — built frontend interaction bundle
- `assets/dist/widget.css` — built frontend theme and UI styles
- `uninstall.php` — uninstall cleanup

## Installation

1. Copy plugin folder to `wp-content/plugins/ra-visual-feedback-widget`.
2. Activate plugin in WordPress admin.
3. Visit `Settings > RA Visual Feedback Widget` and save configuration.

## Settings

### Auto-injection control
If enabled, plugin injects UI automatically on frontend pages via `wp_footer`.

If disabled, place shortcode manually:

```text
[ra_visual_feedback_widget]
```

### Authentication rules
- `Authenticated Users Only` — guests cannot view or comment
- `Allow Guests` — guests can view and comment
- `Allow Guests (View Only)` — guests can view threads, only logged-in users can comment

### Guest access
- `Guest URL parameter` restricts guest modes to visitors opening a link with the configured parameter (e.g. `?ravfw=testing`).
- `Guest cookie duration (days)` (default `30`) keeps a validated guest validated for that many days without the parameter. Set `0` to disable the persistent cookie.

### Theme selection
- `Light`
- `Dark`
- `System / Auto`

### Spam protection
- `Spam protection (Akismet)` sends new threads and replies to Akismet when the Akismet plugin is active and an API key is configured; spam submissions are rejected with `Your comment was blocked as spam.`
- `Banned phrases` blocks submissions containing any listed phrase (one per line or comma-separated, case-insensitive). Leave empty to disable.
- Users with `edit_posts` bypass both checks, and submissions fail open when Akismet is unavailable.

## Database tables

Plugin creates two tables on activation:

- `{$wpdb->prefix}visual_feedbacks`
- `{$wpdb->prefix}visual_feedback_replies`

## REST API

Primary namespace: `ra-visual-feedback-widget/v1`

- `GET /wp-json/ra-visual-feedback-widget/v1/threads?url={page_url}`
- `POST /wp-json/ra-visual-feedback-widget/v1/threads`
- `POST /wp-json/ra-visual-feedback-widget/v1/threads/{id}/replies`
- `POST /wp-json/ra-visual-feedback-widget/v1/threads/{id}/resolve`

Write requests support standard WordPress REST nonces and plugin nonce headers.

## Uninstall behavior

Plugin removes:

- custom feedback tables
- current plugin settings option
- current plugin DB version option

## Notes

- Resolved threads stay stored in database and are hidden by default in UI.
- Resolve action is limited to logged-in thread authors or users with `edit_posts`.
- Guest commenting is supported when enabled in settings.

## Punchlist Features
- [x] Upload attachments in feedback threads
- [x] Add email notifications for new threads and replies
- [x] Add ClickUp integration for task creation from feedback threads
- [x] Add ability to filter threads by resolved/unresolved status in UI
- [x] Add responsive design improvements for mobile devices
- [x] Add responsive device toggle in UI for testing feedback on different screen sizes

 ## Planned Features
- [x] Block submissions containing banned spam/offensive phrases in comments
- [x] Add ability to edit or delete own comments
- [x] Add admin listing page for feedback threads
- [x] Allow only authenticated users to add comments, but allow guests to view threads
- [x] Add pagination to feedback threads listing in UI
- [x] Add ability to export feedback threads as CSV or JSON for offline analysis
- [x] Add ability to import feedback threads from CSV or JSON for migration or backup purposes
- [x] Add ability to mark threads as "important" or "high priority" for better visibility in UI
