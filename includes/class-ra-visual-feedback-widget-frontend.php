<?php
/**
 * Frontend rendering and asset loading.
 *
 * @package RAVisualFeedbackWidget
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

require_once __DIR__ . '/class-ra-visual-feedback-widget-plugin.php';

/**
 * Frontend controller.
 */
class RA_Visual_Feedback_Widget_Frontend {

	/**
	 * Whether root container already rendered.
	 *
	 * @var bool
	 */
	protected $root_rendered = false;

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_shortcode(
			RA_Visual_Feedback_Widget_Plugin::SHORTCODE,
			array(
				$this,
				'render_shortcode',
			)
		);

		add_action( 'wp_footer', array( $this, 'maybe_render_auto_injected_root' ) );
	}

	/**
	 * Render shortcode output.
	 *
	 * @return string
	 */
	public function render_shortcode(): string {
		if ( ! RA_Visual_Feedback_Widget_Plugin::viewer_can_access() ) {
			return '';
		}

		ob_start();
		$this->render_root();
		return (string) ob_get_clean();
	}

	/**
	 * Auto inject root into footer.
	 *
	 * @return void
	 */
	public function maybe_render_auto_injected_root(): void {
		if ( is_admin() || is_feed() || is_robots() || is_trackback() ) {
			return;
		}

		if ( ! RA_Visual_Feedback_Widget_Plugin::viewer_can_access() ) {
			return;
		}

		if ( ! RA_Visual_Feedback_Widget_Plugin::get_setting( 'auto_inject' ) ) {
			return;
		}

		$this->render_root();
	}

	/**
	 * Render frontend root.
	 *
	 * @return void
	 */
	protected function render_root(): void {
		if ( $this->root_rendered ) {
			return;
		}

		$this->root_rendered = true;

		echo '<div id="ra-visual-feedback-root" class="ra-visual-feedback-root" aria-live="polite"></div>';
	}

	/**
	 * Build localized frontend data — static version for bootstrap loader.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_frontend_data_static(): array {
		$current_user = wp_get_current_user();
		$settings     = RA_Visual_Feedback_Widget_Plugin::get_settings();

		return array(
			'restUrl'      => trailingslashit(
				rest_url( RA_Visual_Feedback_Widget_Plugin::REST_NAMESPACE ),
			),
			'nonce'        => wp_create_nonce( 'wp_rest' ),
			'actionNonce'  => wp_create_nonce(
				RA_Visual_Feedback_Widget_Plugin::NONCE_ACTION,
			),
			'pageUrl'      => RA_Visual_Feedback_Widget_Plugin::normalize_page_url(
				self::get_current_page_url_static(),
			),
			'defaultTheme' => $settings['theme'],
			'currentUser'  => array(
				'isLoggedIn'  => is_user_logged_in(),
				'displayName' => is_user_logged_in()
					? $current_user->display_name
					: '',
			),
			'permissions'  => array(
				'canView'    => RA_Visual_Feedback_Widget_Plugin::viewer_can_access(),
				'canComment' => RA_Visual_Feedback_Widget_Plugin::viewer_can_comment(),
			),
			'upload'       => array(
				'maxSize'      => RA_Visual_Feedback_Widget_Plugin::get_max_upload_size(),
				'allowedTypes' => RA_Visual_Feedback_Widget_Plugin::get_allowed_mime_types(),
			),
			'strings'      => array(
				'navigateMode'         => esc_html__(
					'Navigate',
					'ra-visual-feedback-widget',
				),
				'commentMode'          => esc_html__(
					'Comment',
					'ra-visual-feedback-widget',
				),
				'threads'              => esc_html__(
					'Threads',
					'ra-visual-feedback-widget',
				),
				'showResolved'         => esc_html__(
					'Show resolved',
					'ra-visual-feedback-widget',
				),
				'resolved'             => esc_html__(
					'Resolved',
					'ra-visual-feedback-widget',
				),
				'open'                 => esc_html__(
					'Open',
					'ra-visual-feedback-widget',
				),
				'priorityNormal'       => esc_html__(
					'Normal',
					'ra-visual-feedback-widget',
				),
				'priorityImportant'    => esc_html__(
					'Important',
					'ra-visual-feedback-widget',
				),
				'priorityHigh'         => esc_html__(
					'High priority',
					'ra-visual-feedback-widget',
				),
				'priorityUpdated'      => esc_html__(
					'Priority updated.',
					'ra-visual-feedback-widget',
				),
				'newComment'           => esc_html__(
					'New comment',
					'ra-visual-feedback-widget',
				),
				'newReply'             => esc_html__(
					'Reply',
					'ra-visual-feedback-widget',
				),
				'replies'              => esc_html__(
					'Replies',
					'ra-visual-feedback-widget',
				),
				'writeComment'         => esc_html__(
					'Write feedback for selected element…',
					'ra-visual-feedback-widget',
				),
				'writeReply'           => esc_html__(
					'Write a reply…',
					'ra-visual-feedback-widget',
				),
				'postComment'          => esc_html__(
					'Post comment',
					'ra-visual-feedback-widget',
				),
				'postReply'            => esc_html__(
					'Post reply',
					'ra-visual-feedback-widget',
				),
				'cancel'               => esc_html__(
					'Cancel',
					'ra-visual-feedback-widget',
				),
				'close'                => esc_html__(
					'Close',
					'ra-visual-feedback-widget',
				),
				'resolve'              => esc_html__(
					'Mark resolved',
					'ra-visual-feedback-widget',
				),
				'replyToThis'          => esc_html__(
					'Reply to this',
					'ra-visual-feedback-widget',
				),
				'clickElementPrompt'   => esc_html__(
					'Comment mode active. Hover any element, then click to anchor feedback.',
					'ra-visual-feedback-widget',
				),
				'noThreads'            => esc_html__(
					'No feedback on this page yet.',
					'ra-visual-feedback-widget',
				),
				'previousPage'         => esc_html__(
					'Previous',
					'ra-visual-feedback-widget',
				),
				'nextPage'             => esc_html__(
					'Next',
					'ra-visual-feedback-widget',
				),
				// translators: %1$s is the current page number, %2$s is the total number of pages.
				'pageOf'               => esc_html__(
					'Page %1$s of %2$s',
					'ra-visual-feedback-widget',
				),
				'guestName'            => esc_html__(
					'Your name',
					'ra-visual-feedback-widget',
				),
				'guestEmail'           => esc_html__(
					'Email (optional)',
					'ra-visual-feedback-widget',
				),
				'guest'                => esc_html__(
					'Guest',
					'ra-visual-feedback-widget',
				),
				'selectElement'        => esc_html__(
					'Selected element',
					'ra-visual-feedback-widget',
				),
				'loading'              => esc_html__(
					'Loading…',
					'ra-visual-feedback-widget',
				),
				'saving'               => esc_html__(
					'Saving…',
					'ra-visual-feedback-widget',
				),
				'uploading'            => esc_html__(
					'Uploading…',
					'ra-visual-feedback-widget',
				),
				'commentSaved'         => esc_html__(
					'Comment saved.',
					'ra-visual-feedback-widget',
				),
				'replySaved'           => esc_html__(
					'Reply saved.',
					'ra-visual-feedback-widget',
				),
				'resolvedSaved'        => esc_html__(
					'Thread resolved.',
					'ra-visual-feedback-widget',
				),
				'guestNameRequired'    => esc_html__(
					'Guest name is required.',
					'ra-visual-feedback-widget',
				),
				'commentRequired'      => esc_html__(
					'Comment text is required.',
					'ra-visual-feedback-widget',
				),
				'formattingToolbar'    => esc_html__(
					'Formatting toolbar',
					'ra-visual-feedback-widget',
				),
				'formatBold'           => esc_html__(
					'Bold',
					'ra-visual-feedback-widget',
				),
				'formatItalic'         => esc_html__(
					'Italic',
					'ra-visual-feedback-widget',
				),
				'formatUnderline'      => esc_html__(
					'Underline',
					'ra-visual-feedback-widget',
				),
				'formatStrike'         => esc_html__(
					'Strikethrough',
					'ra-visual-feedback-widget',
				),
				'formatOrderedList'    => esc_html__(
					'Numbered list',
					'ra-visual-feedback-widget',
				),
				'formatBulletList'     => esc_html__(
					'Bullet list',
					'ra-visual-feedback-widget',
				),
				'formatQuote'          => esc_html__(
					'Blockquote',
					'ra-visual-feedback-widget',
				),
				'formatCodeBlock'      => esc_html__(
					'Code block',
					'ra-visual-feedback-widget',
				),
				'formatLink'           => esc_html__(
					'Insert link',
					'ra-visual-feedback-widget',
				),
				'formatLinkUrlPrompt'   => esc_html__(
					'Link URL',
					'ra-visual-feedback-widget',
				),
				'formatLinkUrlInvalid'  => esc_html__(
					'Please enter a valid URL (https://, http://, mailto:, tel:, or a relative path).',
					'ra-visual-feedback-widget',
				),
				'formatClear'           => esc_html__(
					'Clear formatting',
					'ra-visual-feedback-widget',
				),
				'cannotResolve'        => esc_html__(
					'You do not have permission to resolve this thread.',
					'ra-visual-feedback-widget',
				),
				'networkError'         => esc_html__(
					'Request failed. Please try again.',
					'ra-visual-feedback-widget',
				),
				'loginRequired'        => esc_html__(
					'Log in to add comments.',
					'ra-visual-feedback-widget',
				),
				'edit'                 => esc_html__(
					'Edit',
					'ra-visual-feedback-widget',
				),
				'delete'               => esc_html__(
					'Delete',
					'ra-visual-feedback-widget',
				),
				'editComment'          => esc_html__(
					'Edit comment',
					'ra-visual-feedback-widget',
				),
				'saveChanges'          => esc_html__(
					'Save changes',
					'ra-visual-feedback-widget',
				),
				'confirmDeleteThread'  => esc_html__(
					'Delete this thread and all its replies?',
					'ra-visual-feedback-widget',
				),
				'confirmDeleteReply'   => esc_html__(
					'Delete this reply and its nested replies?',
					'ra-visual-feedback-widget',
				),
				'commentUpdated'       => esc_html__(
					'Comment updated.',
					'ra-visual-feedback-widget',
				),
				'commentDeleted'       => esc_html__(
					'Comment deleted.',
					'ra-visual-feedback-widget',
				),
				'cannotEdit'           => esc_html__(
					'You are not allowed to edit or delete this comment.',
					'ra-visual-feedback-widget',
				),
				'viewThread'           => esc_html__(
					'Open thread',
					'ra-visual-feedback-widget',
				),
				'replyingTo'           => esc_html__(
					'Replying to',
					'ra-visual-feedback-widget',
				),
				'backToThreads'        => esc_html__(
					'Return',
					'ra-visual-feedback-widget',
				),
				'composerHint'         => esc_html__(
					'Anchor stored by DOM selector and coordinates for later page loads.',
					'ra-visual-feedback-widget',
				),
				'attachFile'           => esc_html__(
					'Attach file',
					'ra-visual-feedback-widget',
				),
				'fileAttached'         => esc_html__(
					'File attached',
					'ra-visual-feedback-widget',
				),
				'removeFile'           => esc_html__(
					'Remove file',
					'ra-visual-feedback-widget',
				),
				'uploadTooLarge'       => esc_html__(
					'File exceeds maximum upload size.',
					'ra-visual-feedback-widget',
				),
				'uploadTypeNotAllowed' => esc_html__(
					'File type not allowed.',
					'ra-visual-feedback-widget',
				),
				'uploadFailed'         => esc_html__(
					'Upload failed. Please try again.',
					'ra-visual-feedback-widget',
				),
				'viewAttachment'       => esc_html__(
					'View attachment',
					'ra-visual-feedback-widget',
				),
				'downloadAttachment'   => esc_html__(
					'Download attachment',
					'ra-visual-feedback-widget',
				),
			),
		);
	}

	/**
	 * Get current frontend page URL — static.
	 *
	 * @return string
	 */
	public static function get_current_page_url_static(): string {
		$request_uri = isset( $_SERVER['REQUEST_URI'] )
			? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) )
			: '/';
		$request_uri = is_string( $request_uri ) ? $request_uri : '/';

		return home_url( $request_uri );
	}

	/**
	 * Get current frontend page URL.
	 *
	 * @return string
	 */
	protected function get_current_page_url(): string {
		return self::get_current_page_url_static();
	}
}
