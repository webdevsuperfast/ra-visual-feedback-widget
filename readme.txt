=== RA Visual Feedback Widget ===
Contributors: frodobean
Tags: feedback, comments, collaboration, annotation, design-review
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

RA Visual Feedback Widget: anchored page feedback with device-width presets, CSV/JSON import/export, S3 attachments and ClickUp sync.

== Description ==

RA Visual Feedback Widget turns any page into a collaborative visual feedback workspace designed for agencies and site owners collecting client review on staging or live sites. It combines anchored threaded comments with device-width preview presets, CSV/JSON import and export of feedback threads, optional S3-compatible attachment storage, and optional sync of new threads to ClickUp.

Click any element on page, leave threaded comment anchored to exact position. Markers appear on page showing feedback locations. Device preset mode lets you preview feedback at specific viewport widths.

Perfect for:

* Design review before launch
* Client feedback collection on staging sites
* QA bug reporting with visual context
* Collaborative content editing

**Key features:**

* Click-to-comment on any page element
* Anchored markers with numbered indicators
* Threaded replies on each feedback item
* Resolve threads when feedback addressed
* Device preset mode (desktop/tablet/mobile)
* Rich text editor for comments
* File attachments (images, docs)
* Screenshot capture — auto-capture element on click
* Guest commenting support
* Light/dark/system theme
* Configurable upload size and file types
* Multiple storage backends: WP Media Library, S3
* Auto-inject on all pages or use shortcode
* Admin listing page for feedback threads (Feedback menu: search, status filter, resolve/reopen, delete, thread detail)
* Spam protection with Akismet and an admin-defined banned-phrase list
* Thread priority (normal, important, high) with badges and admin filtering/sorting
* Import and export threads as CSV or JSON
* Edit or delete your own comments when logged in

**External services**

This plugin connects to third-party services only when you configure and enable them:

* **Akismet** — if the Akismet plugin is active and spam protection is enabled, new thread and reply content plus author details are sent to Akismet for spam checking. See https://automattic.com/privacy/
* **ClickUp** — if you add a ClickUp API token and enable sync, new feedback threads are pushed to your configured ClickUp list. See https://clickup.com/privacy
* **S3 storage** — if you select the S3 storage provider, uploaded attachments are sent to the S3 bucket you configure.

**Privacy**

Threads and replies store the author name and email address, comment content, page URL and anchor position, device context, and any attachments or screenshots. Guest access uses a cookie whose duration is configurable in settings. You can export or erase a person's feedback data from Tools > Export Personal Data / Erase Personal Data in the WordPress admin, delete individual threads under the Feedback menu, or remove everything by uninstalling the plugin.

== Installation ==

1. Upload `ra-visual-feedback-widget` folder to `/wp-content/plugins/`.
2. Activate plugin through Plugins screen.
3. Go to Settings > Visual Feedback Widget to configure.
4. Use `[ra_visual_feedback_widget]` shortcode on any page, or enable auto-inject.

== Frequently Asked Questions ==

= Who can leave feedback? =

Configure in Settings > Auth Rule:

* **Authenticated** — only logged-in users can view and comment.
* **Guests** — visitors with the guest access link can view and comment.
* **Guests view-only** — visitors with the guest access link can read threads; only logged-in users can comment.

= Where do attachments go? =

Default is WP Media Library. Configure S3 under Settings > Storage Provider.

= Can I show feedback only on certain pages? =

Disable auto-inject and use `[ra_visual_feedback_widget]` shortcode on specific pages.

== Screenshots ==

1. Comment mode with element highlight
2. Thread panel with replies
3. Device preset preview
4. Settings page

== Changelog ==

= 1.1.1 =

- Plugin review fixes: renamed to RA Visual Feedback Widget (slug unchanged), enqueued admin settings styles/scripts instead of inline tags, prefixed the ClickUp wizard script data global, restricted S3 endpoint URLs to HTTP/HTTPS, prevented thread/reply authors from deleting other users' replies or nested replies via the REST API, and restored PHP 7.4 compatibility.

= 1.0 =

- Initial release.
- Attachments can be stored in the WordPress Media Library (default) or in Amazon S3 / S3-compatible storage. FTP and WebDAV storage providers are not included.
- Added admin listing page for feedback threads under the Feedback menu, with search, status filters, pagination of 20 per page, thread detail view, and resolve/reopen/delete actions.
- Added spam protection for new threads and replies: Akismet checks (when the Akismet plugin and an API key are configured) plus an optional admin-defined banned-phrase list. Blocked submissions are rejected before saving.
- Added guests view-only mode (guests can read threads, only logged-in users can comment) and a persistent guest access cookie whose duration is configurable in days.
- Added ability for logged-in users to edit and delete their own thread comments and replies from the widget. Users with the `edit_posts` capability can edit or delete any comment. Guest comments cannot be edited or deleted from the widget.
- Added pagination to the feedback thread list in the widget UI (10 threads per page, with previous/next controls).
- Added import of feedback threads from CSV or JSON files (Feedback → Import Threads), with duplicate detection for safe re-imports.
- Added export of feedback threads as CSV or JSON from the admin threads list (Export CSV / Export JSON buttons), respecting the current status, priority and search filters. JSON exports include nested replies and can be re-imported.
- Added thread priority (normal, important, high): thread authors and moderators can set it from the widget thread view, with badges in the widget and admin listing, a priority column with sorting and filtering in the admin, a priority selector on the admin thread detail page, and support in CSV/JSON imports.

== Upgrade Notice ==

= 1.1.1 =

* Security and compatibility review fixes. No action required.

= 1.0 =

* Initial release.
