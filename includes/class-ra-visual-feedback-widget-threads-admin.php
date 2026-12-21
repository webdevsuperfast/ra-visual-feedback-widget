<?php
/**
 * Feedback threads admin pages (list + detail).
 *
 * @package RAVisualFeedbackWidget
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin pages read/write the custom feedback tables via $wpdb; caching would serve stale feedback.

if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

require_once __DIR__ . '/class-ra-visual-feedback-widget-activator.php';
require_once __DIR__ . '/class-ra-visual-feedback-widget-threads-list-table.php';
require_once __DIR__ . '/class-ra-visual-feedback-widget-importer.php';
require_once __DIR__ . '/class-ra-visual-feedback-widget-exporter.php';


/**
 * Registers the top-level "Feedback" admin menu and handles thread actions.
 */
class RA_Visual_Feedback_Widget_Threads_Admin {

	/**
	 * Admin menu slug.
	 *
	 * @var string
	 */
	const MENU_SLUG = 'ra-visual-feedback-widget-threads';

	/**
	 * Handle thread actions via admin-post.php.
	 *
	 * @var string
	 */
	const ACTION = 'ra_visual_feedback_widget_thread_action';

	/**
	 * Capability required to view threads.
	 *
	 * @var string
	 */
	const CAPABILITY = 'edit_posts';

	/**
	 * Capability required to delete threads.
	 *
	 * @var string
	 */
	const DELETE_CAPABILITY = 'delete_posts';

	/**
	 * Admin-post action for thread imports.
	 *
	 * @var string
	 */
	const IMPORT_ACTION = 'ra_visual_feedback_widget_import_threads';

	/**
	 * Capability required to import threads.
	 *
	 * @var string
	 */
	const IMPORT_CAPABILITY = 'manage_options';

	/**
	 * Admin-post action for thread exports.
	 *
	 * @var string
	 */
	const EXPORT_ACTION = 'ra_visual_feedback_widget_export_threads';

	/**
	 * Capability required to export threads.
	 *
	 * @var string
	 */
	const EXPORT_CAPABILITY = 'manage_options';

	/**
	 * Hook suffix of the threads page.
	 *
	 * @var string
	 */
	protected $hook_suffix = '';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'handle_bulk_action' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_styles' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_thread_action' ) );
		add_action( 'admin_post_' . self::IMPORT_ACTION, array( $this, 'handle_import' ) );
		add_action( 'admin_post_' . self::EXPORT_ACTION, array( $this, 'handle_export' ) );
	}

	/**
	 * Add the top-level Feedback menu item.
	 *
	 * @return void
	 */
	public function register_menu(): void {
		$this->hook_suffix = add_menu_page(
			esc_html__( 'Feedback Threads', 'ra-visual-feedback-widget' ),
			esc_html__( 'Feedback', 'ra-visual-feedback-widget' ),
			self::CAPABILITY,
			self::MENU_SLUG,
			array( $this, 'render_page' ),
			'dashicons-admin-comments',
			26,
		);

		add_submenu_page(
			self::MENU_SLUG,
			esc_html__( 'Feedback Threads', 'ra-visual-feedback-widget' ),
			esc_html__( 'All Threads', 'ra-visual-feedback-widget' ),
			self::CAPABILITY,
			self::MENU_SLUG,
			array( $this, 'render_page' ),
		);

		add_submenu_page(
			self::MENU_SLUG,
			esc_html__( 'Import Threads', 'ra-visual-feedback-widget' ),
			esc_html__( 'Import Threads', 'ra-visual-feedback-widget' ),
			self::IMPORT_CAPABILITY,
			self::MENU_SLUG . '-import',
			array( $this, 'render_page' ),
		);
	}

	/**
	 * Enqueue the threads admin stylesheet on the threads page.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_styles( string $hook_suffix ): void {
		if ( 'toplevel_page_' . self::MENU_SLUG !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style(
			'ra-visual-feedback-widget-admin-threads',
			RA_VISUAL_FEEDBACK_WIDGET_URL . 'assets/css/admin-threads.css',
			array(),
			RA_VISUAL_FEEDBACK_WIDGET_VERSION,
		);
	}

	/**
	 * Render the list page (or the thread detail when ?thread= is present).
	 *
	 * @return void
	 */
	public function render_page(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die(
				esc_html__(
					'You do not have sufficient permissions to access this page.',
					'ra-visual-feedback-widget',
				),
			);
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page selector.
		$page_param = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : '';

		if ( self::MENU_SLUG . '-import' === $page_param ) {
			$this->render_import_page();
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page selector.
		$thread_id = isset( $_REQUEST['thread'] ) ? absint( $_REQUEST['thread'] ) : 0;

		if ( $thread_id > 0 ) {
			$this->render_thread_detail( $thread_id );
			return;
		}

		$this->render_threads_list();
	}

	/**
	 * Render the import threads page.
	 *
	 * @return void
	 */
	protected function render_import_page(): void {
		if ( ! current_user_can( self::IMPORT_CAPABILITY ) ) {
			wp_die(
				esc_html__(
					'You do not have sufficient permissions to access this page.',
					'ra-visual-feedback-widget',
				),
			);
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only result display after redirect.
		$has_result = isset( $_GET['rafvw_imported'] );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only result display after redirect.
		$imported = isset( $_GET['imported'] ) ? absint( $_GET['imported'] ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only result display after redirect.
		$skipped = isset( $_GET['skipped'] ) ? absint( $_GET['skipped'] ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only result display after redirect.
		$invalid = isset( $_GET['invalid'] ) ? absint( $_GET['invalid'] ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only result display after redirect.
		$replies_imported = isset( $_GET['replies'] ) ? absint( $_GET['replies'] ) : 0;

		$errors_key = 'ra_visual_feedback_widget_import_errors_' . get_current_user_id();
		$errors     = get_transient( $errors_key );
		if ( is_array( $errors ) ) {
			delete_transient( $errors_key );
		} else {
			$errors = array();
		}
		?>
		<div class="wrap rafvw-threads-admin">
			<h1><?php esc_html_e( 'Import Feedback Threads', 'ra-visual-feedback-widget' ); ?></h1>

			<?php if ( $has_result ) : ?>
				<div class="notice notice-success is-dismissible">
					<p>
						<?php
						printf(
							/* translators: 1: number of imported threads, 2: number of imported replies, 3: number of skipped duplicate threads, 4: number of invalid rows. */
							esc_html__(
								'Import complete: %1$s thread(s) and %2$s reply(ies) imported, %3$s duplicate(s) skipped, %4$s invalid row(s).',
								'ra-visual-feedback-widget',
							),
							esc_html( (string) $imported ),
							esc_html( (string) $replies_imported ),
							esc_html( (string) $skipped ),
							esc_html( (string) $invalid ),
						);
						?>
					</p>
				</div>
			<?php endif; ?>

			<?php if ( ! empty( $errors ) ) : ?>
				<div class="notice notice-error is-dismissible">
					<p><strong><?php esc_html_e( 'Import issues:', 'ra-visual-feedback-widget' ); ?></strong></p>
					<ul>
						<?php foreach ( $errors as $error ) : ?>
							<li><?php echo esc_html( (string) $error ); ?></li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endif; ?>

			<p>
				<?php esc_html_e( 'Import feedback threads from a CSV or JSON file exported from another site, or restored from a backup. Threads that already exist (same page, author email, date and content) are skipped, so importing the same file twice is safe. Imported rows are not checked against the spam/banned-phrase settings.', 'ra-visual-feedback-widget' ); ?>
			</p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
				<?php wp_nonce_field( self::IMPORT_ACTION ); ?>
				<input type="hidden" name="action" value="<?php echo esc_attr( self::IMPORT_ACTION ); ?>" />
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">
							<label for="rafvw-import-file"><?php esc_html_e( 'Import file (.csv or .json)', 'ra-visual-feedback-widget' ); ?></label>
						</th>
						<td>
							<input type="file" id="rafvw-import-file" name="import_file" accept=".csv,.json" required />
							<p class="description"><?php esc_html_e( 'Maximum 10 MB. CSV files import threads only; JSON files may also include nested replies.', 'ra-visual-feedback-widget' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button( esc_html__( 'Import Threads', 'ra-visual-feedback-widget' ) ); ?>
			</form>

			<h2><?php esc_html_e( 'CSV format', 'ra-visual-feedback-widget' ); ?></h2>
			<p><?php esc_html_e( 'The first row is a header row. page_url and content are required; all other columns are optional.', 'ra-visual-feedback-widget' ); ?></p>
			<pre>page_url,page_title,selector,anchor_x,anchor_y,offset_x,offset_y,author_name,author_email,content,status,device_context,created_at
https://example.com/page,"Example page",body &gt; main,120,340,0,0,Jane Doe,jane@example.com,"Please fix this heading",open,desktop,2026-01-01 10:00:00</pre>

			<h2><?php esc_html_e( 'JSON format', 'ra-visual-feedback-widget' ); ?></h2>
			<p><?php esc_html_e( 'A JSON array of thread objects (or an object with a "threads" array). Replies nest under a "replies" key; reply "id" and "parent_reply_id" values from the source site are remapped automatically.', 'ra-visual-feedback-widget' ); ?></p>
			<pre>[{
	"page_url": "https://example.com/page",
	"page_title": "Example page",
	"selector": "body &gt; main",
	"anchor_x": 120,
	"anchor_y": 340,
	"author_name": "Jane Doe",
	"author_email": "jane@example.com",
	"content": "Please fix this heading",
	"status": "open",
	"created_at": "2026-01-01 10:00:00",
	"replies": [
		{ "id": 5, "author_name": "Admin", "content": "Noted, thanks!", "created_at": "2026-01-01 11:00:00" },
		{ "id": 6, "parent_reply_id": 5, "author_name": "Jane Doe", "content": "Great.", "created_at": "2026-01-01 11:05:00" }
	]
}]</pre>
		</div>
		<?php
	}

	/**
	 * Download matching threads as CSV or JSON via admin-post.php.
	 *
	 * @return void
	 */
	public function handle_export(): void {
		if ( ! current_user_can( self::EXPORT_CAPABILITY ) ) {
			wp_die(
				esc_html__(
					'You do not have sufficient permissions to access this page.',
					'ra-visual-feedback-widget',
				),
			);
		}

		check_admin_referer( self::EXPORT_ACTION );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified above with check_admin_referer().
		$format = isset( $_GET['format'] ) ? sanitize_key( wp_unslash( (string) $_GET['format'] ) ) : 'csv';
		if ( ! in_array( $format, array( 'csv', 'json' ), true ) ) {
			wp_die(
				esc_html__( 'Invalid export format.', 'ra-visual-feedback-widget' ),
				'',
				array( 'response' => 400 )
			);
		}

		$filters = array(
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified above with check_admin_referer().
			'status'   => isset( $_GET['status'] ) ? sanitize_key( wp_unslash( (string) $_GET['status'] ) ) : '',
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified above with check_admin_referer().
			'priority' => isset( $_GET['priority'] ) ? sanitize_key( wp_unslash( (string) $_GET['priority'] ) ) : '',
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified above with check_admin_referer().
			's'        => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['s'] ) ) : '',
		);

		$threads  = RA_Visual_Feedback_Widget_Exporter::fetch_threads( $filters );
		$filename = 'ra-visual-feedback-threads-' . gmdate( 'Ymd-His' ) . '.' . $format;

		nocache_headers();
		header( 'Content-Type: ' . ( 'json' === $format ? 'application/json; charset=utf-8' : 'text/csv; charset=utf-8' ) );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'X-Robots-Tag: noindex' );

		if ( 'json' === $format ) {
			echo RA_Visual_Feedback_Widget_Exporter::build_json( $threads ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON export document, not HTML output. nosemgrep: php.lang.security.injection.echoed-request.echoed-request -- JSON attachment download (Content-Type: application/json above), not HTML output.
		} else {
			$output = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- CSV download streams to the response body.
			if ( false !== $output ) {
				RA_Visual_Feedback_Widget_Exporter::stream_csv( $output, $threads );
				fclose( $output ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes the php://output stream opened above.
			}
		}

		exit();
	}

	/**
	 * Handle an import upload via admin-post.php.
	 *
	 * @return void
	 */
	public function handle_import(): void {
		if ( ! current_user_can( self::IMPORT_CAPABILITY ) ) {
			wp_die(
				esc_html__(
					'You do not have sufficient permissions to access this page.',
					'ra-visual-feedback-widget',
				),
			);
		}

		check_admin_referer( self::IMPORT_ACTION );

		$base_max = 10 * 1024 * 1024;
		$max_size = min( $base_max, wp_max_upload_size() );

		$uploaded     = isset( $_FILES['import_file'] ) && is_array( $_FILES['import_file'] ) ? $_FILES['import_file'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Each $_FILES entry is validated individually below.
		$upload_error = isset( $uploaded['error'] ) ? absint( $uploaded['error'] ) : UPLOAD_ERR_NO_FILE;
		$tmp_file     = isset( $uploaded['tmp_name'] ) ? (string) $uploaded['tmp_name'] : '';
		$file_name    = isset( $uploaded['name'] ) ? sanitize_file_name( wp_unslash( (string) $uploaded['name'] ) ) : '';
		$file_size    = isset( $uploaded['size'] ) ? absint( $uploaded['size'] ) : 0;
		$extension    = strtolower( (string) pathinfo( $file_name, PATHINFO_EXTENSION ) );

		if ( UPLOAD_ERR_NO_FILE === $upload_error || '' === $tmp_file || ! is_uploaded_file( $tmp_file ) ) {
			$this->redirect_with_import_errors(
				array( esc_html__( 'No file was uploaded. Choose a CSV or JSON file and try again.', 'ra-visual-feedback-widget' ) )
			);
		}

		if ( UPLOAD_ERR_OK !== $upload_error ) {
			$this->redirect_with_import_errors(
				array( esc_html__( 'The file upload failed. Try again.', 'ra-visual-feedback-widget' ) )
			);
		}

		if ( $file_size > $max_size ) {
			$this->redirect_with_import_errors(
				array(
					sprintf(
						/* translators: %s is the maximum upload size in megabytes. */
						esc_html__(
							'The file is larger than the maximum allowed size of %s MB.',
							'ra-visual-feedback-widget',
						),
						esc_html( (string) round( $max_size / 1048576, 1 ) ),
					),
				)
			);
		}

		if ( ! in_array( $extension, array( 'csv', 'json' ), true ) ) {
			$this->redirect_with_import_errors(
				array( esc_html__( 'Unsupported file type. Upload a .csv or .json file.', 'ra-visual-feedback-widget' ) )
			);
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading the uploaded temp file.
		$contents = file_get_contents( $tmp_file );
		if ( false === $contents || '' === trim( (string) $contents ) ) {
			$this->redirect_with_import_errors(
				array( esc_html__( 'The uploaded file is empty.', 'ra-visual-feedback-widget' ) )
			);
		}

		$rows = RA_Visual_Feedback_Widget_Importer::parse_contents( (string) $contents, $extension );
		if ( is_wp_error( $rows ) ) {
			$this->redirect_with_import_errors(
				array( esc_html( $rows->get_error_message() ) )
			);
		}

		$result = RA_Visual_Feedback_Widget_Importer::import_rows( $rows );

		$this->redirect_with_import_errors(
			array_map(
				static function ( $error ) {
					return esc_html( (string) $error );
				},
				$result['errors']
			),
			$result
		);
	}

	/**
	 * Redirect back to the import page with result counts.
	 *
	 * @param array      $errors Import error messages.
	 * @param array|null $result Import result counts, if any.
	 * @return void
	 */
	protected function redirect_with_import_errors( array $errors, $result = null ): void {
		if ( ! empty( $errors ) ) {
			set_transient(
				'ra_visual_feedback_widget_import_errors_' . get_current_user_id(),
				$errors,
				300
			);
		}

		$args = array(
			'rafvw_imported' => 1,
			'imported'       => 0,
			'skipped'        => 0,
			'invalid'        => 0,
			'replies'        => 0,
		);
		if ( is_array( $result ) ) {
			$args['imported'] = isset( $result['imported'] ) ? absint( $result['imported'] ) : 0;
			$args['skipped']  = isset( $result['skipped'] ) ? absint( $result['skipped'] ) : 0;
			$args['invalid']  = isset( $result['invalid'] ) ? absint( $result['invalid'] ) : 0;
			$args['replies']  = isset( $result['replies_imported'] ) ? absint( $result['replies_imported'] ) : 0;
		}

		wp_safe_redirect(
			add_query_arg(
				$args,
				admin_url( 'admin.php?page=' . self::MENU_SLUG . '-import' )
			)
		);
		exit;
	}

	/**
	 * Render the paginated threads list.
	 *
	 * @return void
	 */
	protected function render_threads_list(): void {
		$table = new RA_Visual_Feedback_Widget_Threads_List_Table();
		$table->prepare_items();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice display after redirect.
		$notice = isset( $_GET['rafvw_notice'] ) ? sanitize_key( wp_unslash( (string) $_GET['rafvw_notice'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice display after redirect.
		$deleted = isset( $_GET['deleted'] ) ? absint( $_GET['deleted'] ) : 0;

		if ( $deleted > 0 ) {
			$notice = 'deleted';
		}
		?>
		<div class="wrap rafvw-threads-admin">
			<h1 class="wp-heading-inline">
				<?php esc_html_e( 'Feedback Threads', 'ra-visual-feedback-widget' ); ?>
			</h1>
			<?php $this->render_notice( $notice, $deleted ); ?>
			<form id="rafvw-threads-list-form" method="get">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::MENU_SLUG ); ?>" />
				<?php wp_nonce_field( self::ACTION . '_bulk' ); ?>
				<?php
				$table->views();
				?>
				<div class="tablenav top">
					<div class="alignleft actions">
						<?php
						$table->render_search_box(
							esc_html__( 'Search Threads', 'ra-visual-feedback-widget' ),
							'rafvw-thread-search',
						);
						// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only listing filter.
						$status = isset( $_REQUEST['status'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['status'] ) ) : '';
						// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only listing filter.
						$priority_filter = isset( $_REQUEST['priority'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['priority'] ) ) : '';
						?>
						<label class="screen-reader-text" for="rafvw-thread-status-filter">
							<?php esc_html_e( 'Filter by status', 'ra-visual-feedback-widget' ); ?>
						</label>
						<select id="rafvw-thread-status-filter" name="status">
							<option value=""><?php esc_html_e( 'All statuses', 'ra-visual-feedback-widget' ); ?></option>
							<option value="open" <?php selected( $status, 'open' ); ?>><?php esc_html_e( 'Open', 'ra-visual-feedback-widget' ); ?></option>
							<option value="resolved" <?php selected( $status, 'resolved' ); ?>><?php esc_html_e( 'Resolved', 'ra-visual-feedback-widget' ); ?></option>
						</select>
						<label class="screen-reader-text" for="rafvw-thread-priority-filter">
							<?php esc_html_e( 'Filter by priority', 'ra-visual-feedback-widget' ); ?>
						</label>
						<select id="rafvw-thread-priority-filter" name="priority">
							<option value=""><?php esc_html_e( 'All priorities', 'ra-visual-feedback-widget' ); ?></option>
							<option value="normal" <?php selected( $priority_filter, 'normal' ); ?>><?php esc_html_e( 'Normal', 'ra-visual-feedback-widget' ); ?></option>
							<option value="important" <?php selected( $priority_filter, 'important' ); ?>><?php esc_html_e( 'Important', 'ra-visual-feedback-widget' ); ?></option>
							<option value="high" <?php selected( $priority_filter, 'high' ); ?>><?php esc_html_e( 'High', 'ra-visual-feedback-widget' ); ?></option>
						</select>
						<?php submit_button( esc_html__( 'Filter', 'ra-visual-feedback-widget' ), 'secondary', '', false ); ?>
						<?php
						$export_args = array(
							'action'   => self::EXPORT_ACTION,
							'_wpnonce' => wp_create_nonce( self::EXPORT_ACTION ),
						);
						if ( '' !== $status ) {
							$export_args['status'] = $status;
						}
						if ( '' !== $priority_filter ) {
							$export_args['priority'] = $priority_filter;
						}
						// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only listing filter.
						$export_search = isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( (string) $_REQUEST['s'] ) ) : '';
						if ( '' !== $export_search ) {
							$export_args['s'] = $export_search;
						}
						?>
						<a class="button" href="<?php echo esc_url( add_query_arg( array_merge( $export_args, array( 'format' => 'csv' ) ), admin_url( 'admin-post.php' ) ) ); // nosemgrep: php.lang.security.injection.echoed-request.echoed-request -- search term is sanitize_text_field( wp_unslash() ) above and URL is esc_url(). ?>">
							<?php esc_html_e( 'Export CSV', 'ra-visual-feedback-widget' ); ?>
						</a>
						<a class="button" href="<?php echo esc_url( add_query_arg( array_merge( $export_args, array( 'format' => 'json' ) ), admin_url( 'admin-post.php' ) ) ); // nosemgrep: php.lang.security.injection.echoed-request.echoed-request -- search term is sanitize_text_field( wp_unslash() ) above and URL is esc_url(). ?>">
							<?php esc_html_e( 'Export JSON', 'ra-visual-feedback-widget' ); ?>
						</a>
					</div>
					<br class="clear" />
				</div>
				<?php $table->display(); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Render a redirect notice on the list page.
	 *
	 * @param string $notice  Notice key.
	 * @param int    $deleted Number of deleted threads.
	 * @return void
	 */
	protected function render_notice( string $notice, int $deleted ): void {
		$messages = array(
			'resolved'  => esc_html__( 'Thread resolved.', 'ra-visual-feedback-widget' ),
			'reopened'  => esc_html__( 'Thread reopened.', 'ra-visual-feedback-widget' ),
			'priority'  => esc_html__( 'Thread priority updated.', 'ra-visual-feedback-widget' ),
			'missing'   => esc_html__( 'That feedback thread no longer exists.', 'ra-visual-feedback-widget' ),
			'forbidden' => esc_html__( 'You are not permitted to perform that action.', 'ra-visual-feedback-widget' ),
		);

		if ( 'deleted' === $notice && $deleted > 0 ) {
			printf(
				'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
				esc_html(
					sprintf(
						/* translators: %s: number of deleted feedback threads. */
						_n( '%s feedback thread deleted.', '%s feedback threads deleted.', $deleted, 'ra-visual-feedback-widget' ),
						number_format_i18n( $deleted ),
					),
				),
			);
			return;
		}

		if ( 'deleted' === $notice ) {
			return;
		}

		if ( isset( $messages[ $notice ] ) ) {
			$notice_class = in_array( $notice, array( 'missing', 'forbidden' ), true )
				? 'notice-error'
				: 'notice-success';

			printf(
				'<div class="notice %s is-dismissible"><p>%s</p></div>',
				esc_attr( $notice_class ),
				esc_html( $messages[ $notice ] ),
			);
		}
	}

	/**
	 * Render the single-thread detail page.
	 *
	 * @param int $thread_id Thread ID.
	 * @return void
	 */
	protected function render_thread_detail( int $thread_id ): void {
		$thread = $this->get_thread_row( $thread_id );

		if ( empty( $thread ) ) {
			wp_die(
				esc_html__(
					'That feedback thread no longer exists.',
					'ra-visual-feedback-widget',
				),
			);
		}

		$replies = $this->get_replies( $thread_id );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice display after redirect.
		$notice      = isset( $_GET['rafvw_notice'] ) ? sanitize_key( wp_unslash( (string) $_GET['rafvw_notice'] ) ) : '';
		$date_format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$is_resolved = 'resolved' === $thread['status'];

		$this->output_detail_head(
			$thread,
			$is_resolved,
			$date_format,
		);

		$this->output_detail_content( $thread, $notice );

		$this->output_detail_replies( $thread, $replies, $date_format );

		$this->output_detail_sidebar( $thread, $is_resolved );
		?>
		</div>
		<?php
	}

	/**
	 * Output the detail page heading and thread meta.
	 *
	 * @param array<string, mixed> $thread      Thread row.
	 * @param bool                 $is_resolved Resolved flag.
	 * @param string               $date_format Date format.
	 * @return void
	 */
	protected function output_detail_head( array $thread, bool $is_resolved, string $date_format ): void {
		$url   = (string) $thread['page_url'];
		$title = (string) $thread['page_title'];
		$label = '' !== $title ? $title : $url;
		?>
		<div class="wrap rafvw-threads-admin">
			<h1>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG ) ); ?>">
					<?php esc_html_e( 'Feedback Threads', 'ra-visual-feedback-widget' ); ?>
				</a>
				<span aria-hidden="true">&rarr;</span>
				<span><?php echo esc_html( '#' . $thread['id'] ); ?></span>
			</h1>
			<p class="rafvw-break">
				<strong><?php esc_html_e( 'Page:', 'ra-visual-feedback-widget' ); ?></strong>
				<a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $label ); ?></a>
				<br />
				<?php echo esc_html( $url ); ?>
			</p>
			<div class="rafvw-layout">
				<div class="rafvw-main">
					<p>
						<span class="rafvw-status rafvw-status--<?php echo esc_attr( $is_resolved ? 'resolved' : 'open' ); ?>">
							<?php echo $is_resolved ? esc_html__( 'Resolved', 'ra-visual-feedback-widget' ) : esc_html__( 'Open', 'ra-visual-feedback-widget' ); ?>
						</span>
						<span class="description">
							<?php
							printf(
								/* translators: 1: author name, 2: submission date. */
								esc_html__(
									'by %1$s on %2$s',
									'ra-visual-feedback-widget',
								),
								esc_html( (string) $thread['author_name'] ),
								esc_html( mysql2date( $date_format, (string) $thread['created_at'] ) ),
							);
							?>
						</span>
					</p>
		<?php
	}

	/**
	 * Output the thread body, attachment and screenshot.
	 *
	 * @param array<string, mixed> $thread Thread row.
	 * @param string               $notice Notice key.
	 * @return void
	 */
	protected function output_detail_content( array $thread, string $notice ): void {
		$notice_messages = array(
			'resolved'  => esc_html__( 'Thread resolved.', 'ra-visual-feedback-widget' ),
			'reopened'  => esc_html__( 'Thread reopened.', 'ra-visual-feedback-widget' ),
			'priority'  => esc_html__( 'Thread priority updated.', 'ra-visual-feedback-widget' ),
			'forbidden' => esc_html__( 'You are not permitted to perform that action.', 'ra-visual-feedback-widget' ),
		);

		if ( isset( $notice_messages[ $notice ] ) ) {
			printf(
				'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
				esc_html( $notice_messages[ $notice ] ),
			);
		}
		?>
					<div class="rafvw-thread-body">
						<h2><?php esc_html_e( 'Feedback', 'ra-visual-feedback-widget' ); ?></h2>
						<div class="rafvw-content">
							<?php echo wp_kses_post( (string) $thread['content'] ); ?>
						</div>
						<?php
						$attachment_url = (string) ( $thread['attachment_url'] ?? '' );
						if ( '' !== $attachment_url ) {
							?>
							<p>
								<strong><?php esc_html_e( 'Attachment:', 'ra-visual-feedback-widget' ); ?></strong>
								<a href="<?php echo esc_url( $attachment_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $attachment_url ); ?></a>
							</p>
							<?php
						}

						$screenshot_html = $this->render_screenshot(
							(string) ( $thread['screenshot_uri'] ?? '' ),
						);
		if ( '' !== $screenshot_html ) {
			echo $screenshot_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Validated data URI or esc_url() output.
		}
		?>
					</div>
		<?php
	}

	/**
	 * Output the replies list.
	 *
	 * @param array<string, mixed>             $thread      Thread row.
	 * @param array<int, array<string, mixed>> $replies     Reply rows.
	 * @param string                           $date_format Date format.
	 * @return void
	 */
	protected function output_detail_replies( array $thread, array $replies, string $date_format ): void {
		?>
					<?php
					$replies_heading = sprintf(
						// translators: %s: number of replies.
						_n( 'Reply (%s)', 'Replies (%s)', count( $replies ), 'ra-visual-feedback-widget' ),
						number_format_i18n( count( $replies ) ),
					);
						printf(
							'<h2>%s</h2>',
							esc_html( $replies_heading ),
						);
					?>
					</h2>
					<?php if ( empty( $replies ) ) { ?>
						<p class="description"><?php esc_html_e( 'No replies yet.', 'ra-visual-feedback-widget' ); ?></p>
					<?php } else { ?>
						<ol class="rafvw-replies">
							<?php foreach ( $replies as $reply ) { ?>
								<li>
									<div class="rafvw-reply-meta">
										<strong><?php echo esc_html( (string) $reply['author_name'] ); ?></strong>
										<span class="description">
											<?php
											echo esc_html( mysql2date( $date_format, (string) $reply['created_at'] ) );
											if ( ! empty( $reply['parent_reply_id'] ) ) {
												printf(
													' · %1$s #%2$d',
													esc_html__( 'in reply to', 'ra-visual-feedback-widget' ),
													(int) $reply['parent_reply_id'],
												);
											}
											?>
										</span>
									</div>
									<div class="rafvw-reply-content">
										<?php echo wp_kses_post( (string) $reply['content'] ); ?>
									</div>
									<?php
									$reply_attachment = (string) ( $reply['attachment_url'] ?? '' );
									if ( '' !== $reply_attachment ) {
										?>
										<p>
											<a href="<?php echo esc_url( $reply_attachment ); ?>" target="_blank" rel="noopener noreferrer">
												<?php esc_html_e( 'View attachment', 'ra-visual-feedback-widget' ); ?>
											</a>
										</p>
										<?php
									}
									$screenshot_html = $this->render_screenshot(
										(string) ( $reply['screenshot_uri'] ?? '' ),
									);
								if ( '' !== $screenshot_html ) {
									echo $screenshot_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Validated data URI or esc_url() output.
								}
								?>
								</li>
							<?php } ?>
						</ol>
					<?php } ?>
		<?php
	}

	/**
	 * Output the detail sidebar with status and anchor info.
	 *
	 * @param array<string, mixed> $thread      Thread row.
	 * @param bool                 $is_resolved Resolved flag.
	 * @return void
	 */
	protected function output_detail_sidebar( array $thread, bool $is_resolved ): void {
		$thread_id = (int) $thread['id'];
		?>
				</div>
				<aside class="rafvw-sidebar">
					<div class="postbox">
						<h2 class="hndle">
							<span><?php esc_html_e( 'Actions', 'ra-visual-feedback-widget' ); ?></span>
						</h2>
						<div class="inside">
							<p>
								<a class="button" href="<?php echo esc_url( $this->get_thread_action_url( $thread_id, $is_resolved ? 'reopen' : 'resolve' ) ); ?>">
									<?php echo $is_resolved ? esc_html__( 'Reopen Thread', 'ra-visual-feedback-widget' ) : esc_html__( 'Resolve Thread', 'ra-visual-feedback-widget' ); ?>
								</a>
							</p>
							<p>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
									<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>" />
									<input type="hidden" name="thread_action" value="priority" />
									<input type="hidden" name="thread" value="<?php echo esc_attr( $thread_id ); ?>" />
									<?php wp_nonce_field( self::ACTION . '_' . $thread_id ); ?>
									<label for="rafvw-thread-priority"><?php esc_html_e( 'Priority', 'ra-visual-feedback-widget' ); ?></label>
									<select id="rafvw-thread-priority" name="priority">
										<option value="normal" <?php selected( isset( $thread['priority'] ) ? (string) $thread['priority'] : 'normal', 'normal' ); ?>><?php esc_html_e( 'Normal', 'ra-visual-feedback-widget' ); ?></option>
										<option value="important" <?php selected( isset( $thread['priority'] ) ? (string) $thread['priority'] : 'normal', 'important' ); ?>><?php esc_html_e( 'Important', 'ra-visual-feedback-widget' ); ?></option>
										<option value="high" <?php selected( isset( $thread['priority'] ) ? (string) $thread['priority'] : 'normal', 'high' ); ?>><?php esc_html_e( 'High', 'ra-visual-feedback-widget' ); ?></option>
									</select>
									<?php submit_button( esc_html__( 'Set Priority', 'ra-visual-feedback-widget' ), 'secondary', '', false ); ?>
								</form>
							</p>
							<?php if ( current_user_can( self::DELETE_CAPABILITY ) ) { ?>
								<p>
									<a class="button rafvw-delete" href="<?php echo esc_url( $this->get_thread_action_url( $thread_id, 'delete' ) ); ?>" onclick="return confirm(<?php echo esc_attr( wp_json_encode( esc_html__( 'Delete this feedback thread and all of its replies?', 'ra-visual-feedback-widget' ) ) ); ?>);">
										<?php esc_html_e( 'Delete Thread', 'ra-visual-feedback-widget' ); ?>
									</a>
								</p>
							<?php } ?>
							<p>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG ) ); ?>">
									<?php esc_html_e( '← Back to all threads', 'ra-visual-feedback-widget' ); ?>
								</a>
							</p>
						</div>
					</div>
					<div class="postbox">
						<h2 class="hndle">
							<span><?php esc_html_e( 'Details', 'ra-visual-feedback-widget' ); ?></span>
						</h2>
						<div class="inside">
							<dl class="rafvw-details">
								<dt><?php esc_html_e( 'Selector', 'ra-visual-feedback-widget' ); ?></dt>
								<dd class="rafvw-break"><?php echo esc_html( (string) $thread['selector'] ); ?></dd>
								<dt><?php esc_html_e( 'Anchor', 'ra-visual-feedback-widget' ); ?></dt>
								<dd>
									<?php
									printf(
										/* translators: 1: x coordinate, 2: y coordinate. */
										esc_html__( 'X %1$s · Y %2$s', 'ra-visual-feedback-widget' ),
										esc_html( (string) $thread['anchor_x'] ),
										esc_html( (string) $thread['anchor_y'] ),
									);
									?>
								</dd>
								<dt><?php esc_html_e( 'Device', 'ra-visual-feedback-widget' ); ?></dt>
								<dd><?php echo esc_html( (string) ( $thread['device_context'] ?? '' ) ); ?></dd>
								<dt><?php esc_html_e( 'Locale', 'ra-visual-feedback-widget' ); ?></dt>
								<dd><?php echo esc_html( (string) $thread['locale'] ); ?></dd>
								<dt><?php esc_html_e( 'Author email', 'ra-visual-feedback-widget' ); ?></dt>
								<dd class="rafvw-break"><?php echo esc_html( (string) $thread['author_email'] ); ?></dd>
							</dl>
						</div>
					</div>
				</aside>
		<?php
	}

	/**
	 * Render a screenshot safely.
	 *
	 * @param string $screenshot_uri Stored screenshot value.
	 * @return string
	 */
	protected function render_screenshot( string $screenshot_uri ): string {
		if ( '' === $screenshot_uri ) {
			return '';
		}

		if ( 0 === strpos( $screenshot_uri, 'data:image/' ) ) {
			// esc_url() strips data: URIs (not a WP allowed protocol), so validate
			// against the same rules used at save time and escape as an attribute.
			$validated = RA_Visual_Feedback_Widget_Plugin::sanitize_screenshot_uri(
				$screenshot_uri,
			);

			if ( '' === $validated ) {
				return '';
			}

			return sprintf(
				'<p class="rafvw-screenshot"><img src="%1$s" alt="%2$s" /></p>',
				esc_attr( $validated ),
				esc_attr__( 'Thread screenshot', 'ra-visual-feedback-widget' ),
			);
		}

		if ( filter_var( $screenshot_uri, FILTER_VALIDATE_URL ) ) {
			return sprintf(
				'<p class="rafvw-screenshot"><img src="%1$s" alt="%2$s" /></p>',
				esc_url( $screenshot_uri ),
				esc_attr__( 'Thread screenshot', 'ra-visual-feedback-widget' ),
			);
		}

		return '';
	}

	/**
	 * Handle bulk actions submitted from the threads list form.
	 *
	 * @return void
	 */
	public function handle_bulk_action(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified below with check_admin_referer().
		$page = isset( $_REQUEST['page'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['page'] ) ) : '';

		if ( self::MENU_SLUG !== $page ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified below with check_admin_referer().
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['action'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified below with check_admin_referer().
		$action2 = isset( $_REQUEST['action2'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['action2'] ) ) : '';

		if ( 'delete' !== $action && 'delete' !== $action2 ) {
			return;
		}

		check_admin_referer( self::ACTION . '_bulk' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above.
		$ids = isset( $_REQUEST['feedback_threads'] ) && is_array( $_REQUEST['feedback_threads'] )
			? array_map( 'absint', wp_unslash( $_REQUEST['feedback_threads'] ) )
			: array();

		if ( empty( $ids ) ) {
			$this->redirect_with_notice( 'missing', 0 );
		}

		if ( ! current_user_can( self::DELETE_CAPABILITY ) ) {
			$this->redirect_with_notice( 'forbidden', 0 );
		}

		$deleted = 0;

		foreach ( $ids as $id ) {
			if ( $this->delete_thread( (int) $id ) ) {
				++$deleted;
			}
		}

		$this->redirect_with_notice( 'deleted', 0, $deleted );
	}

	/**
	 * Handle resolve/reopen/delete for one thread.
	 *
	 * @return void
	 */
	public function handle_thread_action(): void {
		$thread_action = isset( $_REQUEST['thread_action'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['thread_action'] ) ) : '';
		$thread_id     = isset( $_REQUEST['thread'] ) ? absint( $_REQUEST['thread'] ) : 0;
		$is_bulk       = '' === $thread_action && ! empty( $_REQUEST['action'] );

		if ( 'delete' === $thread_action && $thread_id > 0 ) {
			check_admin_referer( self::ACTION . '_' . $thread_id );
		} elseif ( 'resolve' === $thread_action && $thread_id > 0 ) {
			check_admin_referer( self::ACTION . '_' . $thread_id );
		} elseif ( 'reopen' === $thread_action && $thread_id > 0 ) {
			check_admin_referer( self::ACTION . '_' . $thread_id );
		} elseif ( 'priority' === $thread_action && $thread_id > 0 ) {
			check_admin_referer( self::ACTION . '_' . $thread_id );
		} else {
			// Bulk actions arrive on the list form (GET), so they are verified here.
			check_admin_referer( self::ACTION . '_bulk' );
		}

		if ( $is_bulk ) {
			$this->redirect_with_notice( 'missing', $thread_id );
		}

		$redirect_thread_id = $thread_id;

		if ( ! current_user_can( self::CAPABILITY ) ) {
			$this->redirect_with_notice( 'forbidden', $redirect_thread_id );
		}

		if ( 'resolve' === $thread_action ) {
			if ( ! current_user_can( self::CAPABILITY ) ) {
				$this->redirect_with_notice( 'forbidden', $redirect_thread_id );
			}

			$this->update_thread_status( $thread_id, 'resolved' );
			$this->redirect_with_notice( 'resolved', $thread_id );
		}

		if ( 'reopen' === $thread_action ) {
			if ( ! current_user_can( self::CAPABILITY ) ) {
				$this->redirect_with_notice( 'forbidden', $redirect_thread_id );
			}

			$this->update_thread_status( $thread_id, 'open' );
			$this->redirect_with_notice( 'reopened', $thread_id );
		}

		if ( 'priority' === $thread_action ) {
			if ( ! current_user_can( self::CAPABILITY ) ) {
				$this->redirect_with_notice( 'forbidden', $redirect_thread_id );
			}

			$priority_raw = isset( $_REQUEST['priority'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['priority'] ) ) : null;
			$priority     = RA_Visual_Feedback_Widget_Plugin::sanitize_priority( $priority_raw );
			if ( null !== $priority ) {
				$this->update_thread_priority( $thread_id, $priority );
			}
			$this->redirect_with_notice( 'priority', $thread_id );
		}

		if ( 'delete' === $thread_action ) {
			if ( ! current_user_can( self::DELETE_CAPABILITY ) ) {
				$this->redirect_with_notice( 'forbidden', $redirect_thread_id );
			}

			$this->delete_thread( $thread_id );
			$this->redirect_with_notice( 'deleted', 0, 1 );
		}

		$this->redirect_with_notice( 'missing', $redirect_thread_id );
	}

	/**
	 * Redirect to the list (or detail) page with a notice key.
	 *
	 * @param string $notice    Notice key.
	 * @param int    $thread_id Thread ID to return to (0 = list).
	 * @param int    $deleted   Number of deleted threads.
	 * @return never
	 */
	protected function redirect_with_notice( string $notice, int $thread_id, int $deleted = 0 ): void {
		$args = array(
			'page'         => self::MENU_SLUG,
			'rafvw_notice' => $notice,
		);

		if ( $thread_id > 0 ) {
			$args['thread'] = $thread_id;
		}

		if ( $deleted > 0 ) {
			$args['deleted'] = $deleted;
		}

		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Update a thread's priority.
	 *
	 * @param int    $thread_id Thread ID.
	 * @param string $priority  New priority.
	 * @return void
	 */
	protected function update_thread_priority( int $thread_id, string $priority ): void {
		global $wpdb;

		$wpdb->update(
			RA_Visual_Feedback_Widget_Activator::get_feedback_table_name(),
			array(
				'priority'   => $priority,
				'updated_at' => current_time( 'mysql' ),
			),
			array( 'id' => $thread_id ),
			array( '%s', '%s' ),
			array( '%d' ),
		);
	}

	/**
	 * Update a thread's status.
	 *
	 * @param int    $thread_id Thread ID.
	 * @param string $status    New status.
	 * @return void
	 */
	protected function update_thread_status( int $thread_id, string $status ): void {
		global $wpdb;

		$wpdb->update(
			RA_Visual_Feedback_Widget_Activator::get_feedback_table_name(),
			array(
				'status'     => $status,
				'updated_at' => current_time( 'mysql' ),
			),
			array( 'id' => $thread_id ),
			array( '%s', '%s' ),
			array( '%d' ),
		);
	}

	/**
	 * Delete a thread and its replies.
	 *
	 * @param int $thread_id Thread ID.
	 * @return bool
	 */
	protected function delete_thread( int $thread_id ): bool {
		global $wpdb;

		$feedback_table = RA_Visual_Feedback_Widget_Activator::get_feedback_table_name();
		$replies_table  = RA_Visual_Feedback_Widget_Activator::get_replies_table_name();

		$wpdb->delete( $replies_table, array( 'feedback_id' => $thread_id ), array( '%d' ) );
		$deleted = $wpdb->delete( $feedback_table, array( 'id' => $thread_id ), array( '%d' ) );

		return false !== $deleted;
	}

	/**
	 * Fetch a thread row.
	 *
	 * @param int $thread_id Thread ID.
	 * @return array<string, mixed>|null
	 */
	protected function get_thread_row( int $thread_id ): ?array {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE id = %d LIMIT 1',
				RA_Visual_Feedback_Widget_Activator::get_feedback_table_name(),
				$thread_id,
			),
			ARRAY_A,
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Fetch replies for a thread, oldest first.
	 *
	 * @param int $thread_id Thread ID.
	 * @return array<int, array<string, mixed>>
	 */
	protected function get_replies( int $thread_id ): array {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE feedback_id = %d ORDER BY created_at ASC, id ASC',
				RA_Visual_Feedback_Widget_Activator::get_replies_table_name(),
				$thread_id,
			),
			ARRAY_A,
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Nonce-protected action URL for a thread.
	 *
	 * @param int    $thread_id     Thread ID.
	 * @param string $thread_action Action key.
	 * @return string
	 */
	protected function get_thread_action_url( int $thread_id, string $thread_action ): string {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action'        => self::ACTION,
					'thread_action' => $thread_action,
					'thread'        => $thread_id,
				),
				admin_url( 'admin-post.php' ),
			),
			self::ACTION . '_' . $thread_id,
		);
	}
}
