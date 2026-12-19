# Collaborative Visual Feedback Widget

Turn WordPress pages into collaborative visual feedback workspaces. Users can switch into comment mode, click DOM elements, leave anchored comments, reply in threads, and resolve discussions.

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

## File structure

- `ra-visual-feedback-widget.php` — plugin bootstrap kept for WordPress compatibility
- `includes/class-ra-visual-feedback-widget-plugin.php` — shared helpers and settings
- `includes/class-ra-visual-feedback-widget-activator.php` — activation and database schema
- `includes/class-ra-visual-feedback-widget-rest-controller.php` — REST routes and CRUD logic
- `includes/class-ra-visual-feedback-widget-admin.php` — settings page and Settings API
- `includes/class-ra-visual-feedback-widget-frontend.php` — asset loading and root renderer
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
- `Authenticated Users Only`
- `Allow Guests`

### Theme selection
- `Light`
- `Dark`
- `System / Auto`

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
- [ ] Block submissions containing banned spam/offensive phrases in comments
- [ ] Add ability to edit or delete own comments
- [x] Add admin listing page for feedback threads
- [ ] Allow only authenticated users to add comments, but allow guests to view threads
- [ ] Add pagination to feedback threads listing in UI
- [ ] Add ability to export feedback threads as CSV or JSON for offline analysis
- [ ] Add ability to import feedback threads from CSV or JSON for migration or backup purposes
- [ ] Add ability to mark threads as "important" or "high priority" for better visibility in UI
