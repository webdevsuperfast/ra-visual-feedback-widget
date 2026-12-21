<?php
/**
 * Feedback thread exporter (CSV/JSON downloads).
 *
 * Export formats mirror the importer formats so an export can be
 * re-imported (threads deduplicated on import by page, author, date and
 * content). CSV contains threads only; JSON includes nested replies.
 *
 * @package RAVisualFeedbackWidget
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin export reads the custom feedback tables via $wpdb; caching would serve stale feedback.

if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

/**
 * Exports feedback threads as CSV or JSON for offline analysis.
 */
class RA_Visual_Feedback_Widget_Exporter {

	/**
	 * Thread CSV columns, in import-compatible order.
	 *
	 * @var string[]
	 */
	protected static $csv_columns = array(
		'id',
		'page_url',
		'page_title',
		'locale',
		'selector',
		'anchor_x',
		'anchor_y',
		'offset_x',
		'offset_y',
		'author_user_id',
		'author_name',
		'author_email',
		'content',
		'attachment_url',
		'attachment_id',
		'screenshot_uri',
		'status',
		'priority',
		'device_context',
		'created_at',
		'updated_at',
	);

	/**
	 * Fetch threads matching the given filters, oldest first.
	 *
	 * @param array $filters Optional keys: status (open|resolved),
	 *                       priority (normal|important|high), s (search text).
	 * @return array[] Thread rows as associative arrays.
	 */
	public static function fetch_threads( array $filters = array() ): array {
		global $wpdb;

		$table  = RA_Visual_Feedback_Widget_Activator::get_feedback_table_name();
		$where  = array( '1 = 1' );
		$params = array();

		$status = isset( $filters['status'] ) ? sanitize_key( (string) $filters['status'] ) : '';
		if ( 'open' === $status || 'resolved' === $status ) {
			$where[]  = 'status = %s';
			$params[] = $status;
		}

		$priority = isset( $filters['priority'] )
			? RA_Visual_Feedback_Widget_Plugin::sanitize_priority( (string) $filters['priority'] )
			: null;
		if ( null !== $priority ) {
			$where[]  = 'priority = %s';
			$params[] = $priority;
		}

		$search = isset( $filters['s'] ) ? sanitize_text_field( (string) $filters['s'] ) : '';
		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where[]  = '(content LIKE %s OR author_name LIKE %s OR author_email LIKE %s OR page_url LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		$sql    = 'SELECT * FROM %i WHERE ' . implode( ' AND ', $where ) . ' ORDER BY created_at ASC, id ASC'; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $where is built from fixed fragments holding %s placeholders; values are bound via prepare() below with the table as %i.
		$params = array_merge( array( $table ), $params );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $where holds %s placeholders; replacement values are validated and bound via prepare().
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Fetch replies for one thread, oldest first.
	 *
	 * @param int $thread_id Thread ID.
	 * @return array[] Reply rows as associative arrays.
	 */
	public static function fetch_replies( int $thread_id ): array {
		global $wpdb;

		$table = RA_Visual_Feedback_Widget_Activator::get_replies_table_name();
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE feedback_id = %d ORDER BY created_at ASC, id ASC',
				$table,
				$thread_id
			),
			ARRAY_A
		);
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Build the CSV export document for the given thread rows.
	 *
	 * @param array[] $threads Thread rows from fetch_threads().
	 * @return string CSV contents.
	 */
	public static function build_csv( array $threads ): string {
		$handle = fopen( 'php://memory', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- In-memory stream for CSV building.
		if ( false === $handle ) {
			return '';
		}
		self::write_csv_rows( $handle, $threads );
		rewind( $handle );
		$csv = stream_get_contents( $handle );
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes the in-memory CSV stream opened above.
		return is_string( $csv ) ? $csv : '';
	}

	/**
	 * Stream the CSV export document to the given handle.
	 *
	 * @param resource $handle  Open writable stream (e.g. php://output).
	 * @param array[]  $threads Thread rows from fetch_threads().
	 * @return void
	 */
	public static function stream_csv( $handle, array $threads ): void {
		self::write_csv_rows( $handle, $threads );
	}

	/**
	 * Build the JSON export document for the given thread rows.
	 *
	 * Replies are nested under each thread with their source `id` and
	 * `parent_reply_id`, matching the importer format.
	 *
	 * @param array[] $threads Thread rows from fetch_threads().
	 * @return string JSON contents, or empty string on failure.
	 */
	public static function build_json( array $threads ): string {
		$data = array( 'threads' => array() );
		foreach ( $threads as $thread ) {
			$row            = self::thread_to_export_row( $thread );
			$row['replies'] = array();
			foreach ( self::fetch_replies( (int) $thread['id'] ) as $reply ) {
				$row['replies'][] = self::reply_to_export_row( $reply );
			}
			$data['threads'][] = $row;
		}

		$json = wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		return is_string( $json ) ? $json : '';
	}

	/**
	 * Write CSV header and rows to a stream.
	 *
	 * @param resource $handle  Open writable stream.
	 * @param array[]  $threads Thread rows.
	 * @return void
	 */
	protected static function write_csv_rows( $handle, array $threads ): void {
		fputcsv( $handle, self::$csv_columns ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv -- Streaming CSV output is the purpose of the export.
		foreach ( $threads as $thread ) {
			$row = array();
			foreach ( self::$csv_columns as $column ) {
				$row[] = self::csv_cell( $thread[ $column ] ?? '' );
			}
			fputcsv( $handle, $row ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv -- Streaming CSV output is the purpose of the export.
		}
	}

	/**
	 * Normalize one CSV cell and guard against spreadsheet formula injection.
	 *
	 * @param mixed $value Raw database value.
	 * @return string Cell value safe for CSV.
	 */
	protected static function csv_cell( $value ): string {
		if ( null === $value ) {
			return '';
		}
		$string = (string) $value;
		if ( '' !== $string && in_array( $string[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			$string = "'" . $string;
		}
		return $string;
	}

	/**
	 * Convert a thread database row to an export row with native types.
	 *
	 * @param array $thread Thread database row.
	 * @return array Export row.
	 */
	protected static function thread_to_export_row( array $thread ): array {
		return array(
			'id'             => (int) $thread['id'],
			'page_url'       => (string) $thread['page_url'],
			'page_title'     => (string) $thread['page_title'],
			'locale'         => (string) $thread['locale'],
			'selector'       => (string) $thread['selector'],
			'anchor_x'       => (float) $thread['anchor_x'],
			'anchor_y'       => (float) $thread['anchor_y'],
			'offset_x'       => (float) $thread['offset_x'],
			'offset_y'       => (float) $thread['offset_y'],
			'author_user_id' => (int) $thread['author_user_id'],
			'author_name'    => (string) $thread['author_name'],
			'author_email'   => (string) $thread['author_email'],
			'content'        => (string) $thread['content'],
			'attachment_url' => (string) ( $thread['attachment_url'] ?? '' ),
			'attachment_id'  => isset( $thread['attachment_id'] ) ? (int) $thread['attachment_id'] : 0,
			'screenshot_uri' => (string) ( $thread['screenshot_uri'] ?? '' ),
			'status'         => (string) $thread['status'],
			'priority'       => (string) ( $thread['priority'] ?? 'normal' ),
			'device_context' => (string) ( $thread['device_context'] ?? '' ),
			'created_at'     => (string) $thread['created_at'],
			'updated_at'     => (string) $thread['updated_at'],
		);
	}

	/**
	 * Convert a reply database row to an export row with native types.
	 *
	 * @param array $reply Reply database row.
	 * @return array Export row.
	 */
	protected static function reply_to_export_row( array $reply ): array {
		return array(
			'id'              => (int) $reply['id'],
			'parent_reply_id' => (int) ( $reply['parent_reply_id'] ?? 0 ),
			'author_user_id'  => (int) $reply['author_user_id'],
			'author_name'     => (string) $reply['author_name'],
			'author_email'    => (string) $reply['author_email'],
			'content'         => (string) $reply['content'],
			'attachment_url'  => (string) ( $reply['attachment_url'] ?? '' ),
			'attachment_id'   => isset( $reply['attachment_id'] ) ? (int) $reply['attachment_id'] : 0,
			'screenshot_uri'  => (string) ( $reply['screenshot_uri'] ?? '' ),
			'created_at'      => (string) $reply['created_at'],
			'updated_at'      => (string) $reply['updated_at'],
		);
	}
}
