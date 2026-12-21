=== Collaborative Visual Feedback Widget ===
Contributors: FrodoBean
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Turn WordPress pages into collaborative visual feedback workspaces with anchored threaded comments.

== Description ==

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
* Multiple storage backends: WP Media Library, S3, FTP, WebDAV
* Auto-inject on all pages or use shortcode
* Admin listing page for feedback threads (Feedback menu: search, status filter, resolve/reopen, delete, thread detail)

== Installation ==

1. Upload `ra-visual-feedback-widget` folder to `/wp-content/plugins/`.
2. Activate plugin through Plugins screen.
3. Go to Settings > Visual Feedback Widget to configure.
4. Use `[ra_visual_feedback_widget]` shortcode on any page, or enable auto-inject.

== Frequently Asked Questions ==

= Who can leave feedback? =

Configure in Settings > Auth Rule. `Authenticated` restricts to logged-in users. `Guests` allows anyone.

= Where do attachments go? =

Default is WP Media Library. Configure S3, FTP, or WebDAV under Settings > Storage Provider.

= Can I show feedback only on certain pages? =

Disable auto-inject and use `[ra_visual_feedback_widget]` shortcode on specific pages.

== Screenshots ==

1. Comment mode with element highlight
2. Thread panel with replies
3. Device preset preview
4. Settings page

== Changelog ==

= 1.0.0 =

- Initial release.

= Unreleased =

- Added admin listing page for feedback threads under the Feedback menu, with search, status filters, pagination of 20 per page, thread detail view, and resolve/reopen/delete actions.
- Added spam protection for new threads and replies: Akismet checks (when the Akismet plugin and an API key are configured) plus an optional admin-defined banned-phrase list. Blocked submissions are rejected before saving.
- Added guests view-only mode (guests can read threads, only logged-in users can comment) and a persistent guest access cookie whose duration is configurable in days.
- Added ability for logged-in users to edit and delete their own thread comments and replies from the widget. Users with the `edit_posts` capability can edit or delete any comment. Guest comments cannot be edited or deleted from the widget.
- Added pagination to the feedback thread list in the widget UI (10 threads per page, with previous/next controls).
- Added import of feedback threads from CSV or JSON files (Feedback → Import Threads), with duplicate detection for safe re-imports.
- Added export of feedback threads as CSV or JSON from the admin threads list (Export CSV / Export JSON buttons), respecting the current status, priority and search filters. JSON exports include nested replies and can be re-imported.
- Added thread priority (normal, important, high): thread authors and moderators can set it from the widget thread view, with badges in the widget and admin listing, a priority column with sorting and filtering in the admin, a priority selector on the admin thread detail page, and support in CSV/JSON imports.
