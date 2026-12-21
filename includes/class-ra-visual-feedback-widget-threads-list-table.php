<?php
/**
 * Feedback threads list table.
 *
 * @package RAVisualFeedbackWidget
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin listing of the custom feedback tables requires $wpdb; caching would hide freshly submitted feedback.

if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

require_once __DIR__ . '/class-ra-visual-feedback-widget-activator.php';

/**
 * Renders the paginated feedback threads table in the WordPress admin.
 */
class RA_Visual_Feedback_Widget_Threads_List_Table extends WP_List_Table {

	/**
	 * Threads shown per page.
	 *
	 * @var int
	 */
	const PER_PAGE = 20;

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'feedback-thread',
				'plural'   => 'feedback-threads',
				'ajax'     => false,
			),
		);
	}

	/**
	 * Define table columns.
	 *
	 * @return array<string, string>
	 */
	public function get_columns() {
		return array(
			'cb'       => '<input type="checkbox" />',
			'content'  => esc_html__( 'Feedback', 'ra-visual-feedback-widget' ),
			'page'     => esc_html__( 'Page', 'ra-visual-feedback-widget' ),
			'author'   => esc_html__( 'Author', 'ra-visual-feedback-widget' ),
			'status'   => esc_html__( 'Status', 'ra-visual-feedback-widget' ),
			'priority' => esc_html__( 'Priority', 'ra-visual-feedback-widget' ),
			'replies'  => esc_html__( 'Replies', 'ra-visual-feedback-widget' ),
			'created'  => esc_html__( 'Submitted', 'ra-visual-feedback-widget' ),
		);
	}

	/**
	 * Define sortable columns.
	 *
	 * @return array<string, array<int, mixed>>
	 */
	protected function get_sortable_columns() {
		return array(
			'status'   => array( 'status', false ),
			'priority' => array( 'priority', false ),
			'created'  => array( 'created_at', true ),
		);
	}

	/**
	 * Define bulk actions.
	 *
	 * @return array<string, string>
	 */
	protected function get_bulk_actions() {
		if ( ! current_user_can( RA_Visual_Feedback_Widget_Threads_Admin::DELETE_CAPABILITY ) ) {
			return array();
		}

		return array(
			'delete' => esc_html__( 'Delete', 'ra-visual-feedback-widget' ),
		);
	}

	/**
	 * Message shown when no threads match.
	 *
	 * @return void
	 */
	public function no_items() {
		esc_html_e( 'No feedback threads found.', 'ra-visual-feedback-widget' );
	}

	/**
	 * Render the status filter links.
	 *
	 * @return array<string, string>
	 */
	protected function get_views() {
		$counts = $this->get_status_counts();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only listing filter.
		$current = isset( $_REQUEST['status'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['status'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only listing filter.
		$search = isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( (string) $_REQUEST['s'] ) ) : '';
		$base   = admin_url( 'admin.php?page=' . RA_Visual_Feedback_Widget_Threads_Admin::MENU_SLUG );

		if ( '' !== $search ) {
			$base = add_query_arg( 's', $search, $base );
		}

		return array(
			'all'      => $this->format_view(
				esc_html__( 'All', 'ra-visual-feedback-widget' ),
				(int) $counts['all'],
				$base,
				! in_array( $current, array( 'open', 'resolved' ), true ),
			),
			'open'     => $this->format_view(
				esc_html__( 'Open', 'ra-visual-feedback-widget' ),
				(int) $counts['open'],
				add_query_arg( 'status', 'open', $base ),
				'open' === $current,
			),
			'resolved' => $this->format_view(
				esc_html__( 'Resolved', 'ra-visual-feedback-widget' ),
				(int) $counts['resolved'],
				add_query_arg( 'status', 'resolved', $base ),
				'resolved' === $current,
			),
		);
	}

	/**
	 * Render one filter link.
	 *
	 * @param string $label   Label.
	 * @param int    $count   Item count.
	 * @param string $url     Link URL.
	 * @param bool   $current Whether this filter is active.
	 * @return string
	 */
	protected function format_view( string $label, int $count, string $url, bool $current ): string {
		return sprintf(
			'<a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a>',
			esc_url( $url ),
			$current ? ' class="current" aria-current="page"' : '',
			$label,
			esc_html( number_format_i18n( $count ) ),
		);
	}

	/**
	 * Count threads grouped by status.
	 *
	 * @return array<string, int>
	 */
	protected function get_status_counts(): array {
		global $wpdb;

		$table  = RA_Visual_Feedback_Widget_Activator::get_feedback_table_name();
		$rows   = $wpdb->get_results(
			$wpdb->prepare( 'SELECT status, COUNT(*) AS total FROM %i GROUP BY status', $table ),
			ARRAY_A,
		);
		$counts = array(
			'all'      => 0,
			'open'     => 0,
			'resolved' => 0,
		);

		foreach ( $rows as $row ) {
			$total          = (int) $row['total'];
			$counts['all'] += $total;

			if ( isset( $counts[ $row['status'] ] ) ) {
				$counts[ $row['status'] ] = $total;
			}
		}

		return $counts;
	}

	/**
	 * Default column renderer.
	 *
	 * @param array<string, mixed> $item        Row.
	 * @param string               $column_name Column key.
	 * @return string
	 */
	protected function column_default( $item, $column_name ) {
		return '';
	}

	/**
	 * Checkbox column.
	 *
	 * @param array<string, mixed> $item Row.
	 * @return string
	 */
	protected function column_cb( $item ) {
		return sprintf(
			'<input type="checkbox" name="feedback_threads[]" value="%d" />',
			(int) $item['id'],
		);
	}

	/**
	 * Feedback content column with row actions.
	 *
	 * @param array<string, mixed> $item Row.
	 * @return string
	 */
	protected function column_content( $item ) {
		$thread_id  = (int) $item['id'];
		$detail_url = $this->get_detail_url( $thread_id );
		$excerpt    = wp_trim_words( wp_strip_all_tags( (string) $item['content'] ), 20 );
		$actions    = array(
			'view' => sprintf(
				'<a href="%1$s">%2$s</a>',
				esc_url( $detail_url ),
				esc_html__( 'View', 'ra-visual-feedback-widget' ),
			),
		);

		if ( current_user_can( RA_Visual_Feedback_Widget_Threads_Admin::CAPABILITY ) ) {
			$is_resolved = 'resolved' === $item['status'];

			$actions['resolve'] = sprintf(
				'<a href="%1$s">%2$s</a>',
				esc_url(
					$this->get_thread_action_url(
						$thread_id,
						$is_resolved ? 'reopen' : 'resolve',
					),
				),
				$is_resolved
					? esc_html__( 'Reopen', 'ra-visual-feedback-widget' )
					: esc_html__( 'Resolve', 'ra-visual-feedback-widget' ),
			);
		}

		if ( current_user_can( RA_Visual_Feedback_Widget_Threads_Admin::DELETE_CAPABILITY ) ) {
			$actions['delete'] = sprintf(
				'<a href="%1$s" class="submitdelete" onclick="%2$s">%3$s</a>',
				esc_url( $this->get_thread_action_url( $thread_id, 'delete' ) ),
				esc_attr(
					sprintf(
						'return confirm(%s);',
						wp_json_encode(
							esc_html__(
								'Delete this feedback thread and all of its replies?',
								'ra-visual-feedback-widget',
							),
						),
					),
				),
				esc_html__( 'Delete', 'ra-visual-feedback-widget' ),
			);
		}

		return sprintf(
			'<strong><a class="row-title" href="%1$s">%2$s</a></strong>%3$s',
			esc_url( $detail_url ),
			'' === $excerpt
				? esc_html__( '(no content)', 'ra-visual-feedback-widget' )
				: esc_html( $excerpt ),
			$this->row_actions( $actions ),
		);
	}

	/**
	 * Source page column.
	 *
	 * @param array<string, mixed> $item Row.
	 * @return string
	 */
	protected function column_page( $item ) {
		$url   = (string) $item['page_url'];
		$title = (string) $item['page_title'];

		if ( '' === $title ) {
			$title = $url;
		}

		return sprintf(
			'<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a><br /><span class="description rafvw-break">%3$s</span>',
			esc_url( $url ),
			esc_html( $title ),
			esc_html( $url ),
		);
	}

	/**
	 * Author column.
	 *
	 * @param array<string, mixed> $item Row.
	 * @return string
	 */
	protected function column_author( $item ) {
		$name = (string) $item['author_name'];

		if ( '' === $name ) {
			$name = esc_html__( 'Unknown', 'ra-visual-feedback-widget' );
		}

		$output = esc_html( $name );

		if ( ! empty( $item['author_email'] ) ) {
			$output .= '<br /><span class="description">' .
				esc_html( (string) $item['author_email'] ) .
				'</span>';
		}

		return $output;
	}

	/**
	 * Priority column.
	 *
	 * @param array<string, mixed> $item Row.
	 * @return string
	 */
	protected function column_priority( $item ) {
		$priority = isset( $item['priority'] ) ? (string) $item['priority'] : 'normal';
		$labels   = array(
			'normal'    => esc_html__( 'Normal', 'ra-visual-feedback-widget' ),
			'important' => esc_html__( 'Important', 'ra-visual-feedback-widget' ),
			'high'      => esc_html__( 'High', 'ra-visual-feedback-widget' ),
		);
		$label    = $labels[ $priority ] ?? $labels['normal'];

		return sprintf(
			'<span class="rafvw-priority rafvw-priority--%1$s">%2$s</span>',
			esc_attr( $priority ),
			$label,
		);
	}

	/**
	 * Status column.
	 *
	 * @param array<string, mixed> $item Row.
	 * @return string
	 */
	protected function column_status( $item ) {
		$status = 'resolved' === $item['status'] ? 'resolved' : 'open';
		$label  = 'resolved' === $status
			? esc_html__( 'Resolved', 'ra-visual-feedback-widget' )
			: esc_html__( 'Open', 'ra-visual-feedback-widget' );

		return sprintf(
			'<span class="rafvw-status rafvw-status--%1$s">%2$s</span>',
			esc_attr( $status ),
			$label,
		);
	}

	/**
	 * Replies count column.
	 *
	 * @param array<string, mixed> $item Row.
	 * @return string
	 */
	protected function column_replies( $item ) {
		return sprintf(
			'<a href="%1$s">%2$s</a>',
			esc_url( $this->get_detail_url( (int) $item['id'] ) ),
			esc_html( number_format_i18n( (int) ( $item['replies_count'] ?? 0 ) ) ),
		);
	}

	/**
	 * Submitted date column.
	 *
	 * @param array<string, mixed> $item Row.
	 * @return string
	 */
	protected function column_created( $item ) {
		$created = mysql2date(
			get_option( 'date_format' ) . ' ' . get_option( 'time_format' ),
			(string) $item['created_at'],
		);
		$updated = mysql2date(
			get_option( 'date_format' ) . ' ' . get_option( 'time_format' ),
			(string) $item['updated_at'],
		);

		return sprintf(
			'%1$s<br /><span class="description">%2$s</span>',
			esc_html( $created ),
			esc_html(
				sprintf(
					/* translators: %s: date and time the thread was last updated. */
					esc_html__( 'Updated %s', 'ra-visual-feedback-widget' ),
					$updated,
				),
			),
		);
	}

	/**
	 * Load rows, counts and pagination.
	 *
	 * @return void
	 */
	public function prepare_items() {
		global $wpdb;

		$feedback_table = RA_Visual_Feedback_Widget_Activator::get_feedback_table_name();
		$replies_table  = RA_Visual_Feedback_Widget_Activator::get_replies_table_name();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only listing filters; bulk actions are nonce-checked in the admin controller.
		$search = isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( (string) $_REQUEST['s'] ) ) : '';
		$status = isset( $_REQUEST['status'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['status'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only listing filter.
		$priority = isset( $_REQUEST['priority'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['priority'] ) ) : '';
		$orderby  = isset( $_REQUEST['orderby'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['orderby'] ) ) : 'created_at';
		$order    = isset( $_REQUEST['order'] ) ? strtoupper( sanitize_key( wp_unslash( (string) $_REQUEST['order'] ) ) ) : 'DESC';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$allowed_orderby = array( 'id', 'created_at', 'updated_at', 'status', 'priority' );
		$orderby         = in_array( $orderby, $allowed_orderby, true ) ? $orderby : 'created_at';
		$order           = 'ASC' === $order ? 'ASC' : 'DESC';

		$where  = '1=1';
		$params = array();

		if ( '' !== $search ) {
			$like   = '%' . $wpdb->esc_like( $search ) . '%';
			$where .= ' AND (content LIKE %s OR page_url LIKE %s OR page_title LIKE %s OR author_name LIKE %s OR author_email LIKE %s)';
			$params = array_merge( $params, array( $like, $like, $like, $like, $like ) );
		}

		if ( in_array( $status, array( 'open', 'resolved' ), true ) ) {
			$where   .= ' AND status = %s';
			$params[] = $status;
		}

		if ( in_array( $priority, array( 'normal', 'important', 'high' ), true ) ) {
			$where   .= ' AND priority = %s';
			$params[] = $priority;
		}

		$per_page     = self::PER_PAGE;
		$current_page = $this->get_pagenum();
		$offset       = ( $current_page - 1 ) * $per_page;

		$total_items = (int) $wpdb->get_var(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $where is built from fixed fragments holding %s placeholders; replacement values are validated and bound via prepare().
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $where is built from fixed fragments holding %s placeholders.
				"SELECT COUNT(*) FROM %i WHERE {$where}",
				...array_merge( array( $feedback_table ), $params ),
			),
		);

		$items = $wpdb->get_results(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $where holds %s placeholders; $orderby and $order are allowlisted; values are bound via prepare().
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $where holds %s placeholders; $orderby and $order are allowlisted.
				"SELECT * FROM %i WHERE {$where} ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d",
				...array_merge( array( $feedback_table ), $params, array( $per_page, $offset ) ),
			),
			ARRAY_A,
		);

		$reply_counts = $this->get_reply_counts( $items, $replies_table );

		foreach ( $items as $index => $item ) {
			$items[ $index ]['replies_count'] =
				$reply_counts[ (int) $item['id'] ] ?? 0;
		}

		$this->_column_headers = array(
			$this->get_columns(),
			array(),
			$this->get_sortable_columns(),
		);

		$this->items = $items;

		$this->set_pagination_args(
			array(
				'total_items' => $total_items,
				'per_page'    => $per_page,
				'total_pages' => (int) ceil( $total_items / $per_page ),
			),
		);
	}

	/**
	 * Count replies for the threads on the current page.
	 *
	 * @param array<int, array<string, mixed>> $items         Thread rows.
	 * @param string                           $replies_table Replies table name.
	 * @return array<int, int>
	 */
	protected function get_reply_counts( array $items, string $replies_table ): array {
		global $wpdb;

		$thread_ids = array_map( 'intval', wp_list_pluck( $items, 'id' ) );

		if ( empty( $thread_ids ) ) {
			return array();
		}

		$ids_sql = implode( ',', $thread_ids );
		$rows    = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $ids_sql only contains integers.
				"SELECT feedback_id, COUNT(*) AS total FROM %i WHERE feedback_id IN ({$ids_sql}) GROUP BY feedback_id",
				$replies_table,
			),
			ARRAY_A,
		);
		$counts = array();

		foreach ( $rows as $row ) {
			$counts[ (int) $row['feedback_id'] ] = (int) $row['total'];
		}

		return $counts;
	}

	/**
	 * Detail page URL for a thread.
	 *
	 * @param int $thread_id Thread ID.
	 * @return string
	 */
	protected function get_detail_url( int $thread_id ): string {
		return add_query_arg(
			array(
				'page'   => RA_Visual_Feedback_Widget_Threads_Admin::MENU_SLUG,
				'thread' => $thread_id,
			),
			admin_url( 'admin.php' ),
		);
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
					'action'        => RA_Visual_Feedback_Widget_Threads_Admin::ACTION,
					'thread_action' => $thread_action,
					'thread'        => $thread_id,
				),
				admin_url( 'admin-post.php' ),
			),
			RA_Visual_Feedback_Widget_Threads_Admin::ACTION . '_' . $thread_id,
		);
	}

	/**
	 * Public wrapper for the protected search box renderer.
	 *
	 * @param string $text     Search label.
	 * @param string $input_id Input ID.
	 * @return void
	 */
	public function render_search_box( string $text, string $input_id ): void {
		$this->search_box( $text, $input_id );
	}
}
