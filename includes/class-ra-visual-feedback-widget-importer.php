<?php
/**
 * CSV/JSON import for feedback threads.
 *
 * @package RAVisualFeedbackWidget
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Import writes the custom feedback tables via $wpdb; caching would serve stale feedback.

if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

require_once __DIR__ . '/class-ra-visual-feedback-widget-activator.php';
require_once __DIR__ . '/class-ra-visual-feedback-widget-plugin.php';

/**
 * Parses and imports thread/reply rows from CSV or JSON uploads.
 *
 * Accepted formats:
 * - CSV: first row is a header row; each following row is one thread.
 *   Columns use database field names (page_url, content, ...).
 *   Replies are not supported in CSV.
 * - JSON: a JSON array of thread objects, or an object with a
 *   "threads" array. Thread objects use database field names and may
 *   contain a nested "replies" array; reply objects may include "id"
 *   and "parent_reply_id" (source IDs) which are remapped on import.
 *
 * Threads that already exist (same page_hash, author_email,
 * created_at and content) are skipped, so re-importing a backup is
 * safe. Imported content is not passed through the spam guard: this
 * is a bulk restore/migration action for privileged administrators.
 */
class RA_Visual_Feedback_Widget_Importer {

	/**
	 * Maximum number of threads per import.
	 *
	 * @var int
	 */
	const MAX_THREADS = 5000;

	/**
	 * Maximum number of replies imported per thread (JSON).
	 *
	 * @var int
	 */
	const MAX_REPLIES_PER_THREAD = 1000;

	/**
	 * Maximum number of row errors kept in the result.
	 *
	 * @var int
	 */
	const MAX_ERRORS = 20;

	/**
	 * Parse uploaded file contents into thread rows.
	 *
	 * @param string $contents Raw file contents.
	 * @param string $extension File extension: 'csv' or 'json'.
	 * @return array|WP_Error List of thread rows, or WP_Error on parse failure.
	 */
	public static function parse_contents( string $contents, string $extension ) {
		if ( 'json' === $extension ) {
			return self::parse_json( $contents );
		}
		if ( 'csv' === $extension ) {
			return self::parse_csv( $contents );
		}
		return new WP_Error(
			'ra_visual_feedback_widget_import_unsupported_type',
			'Unsupported import file type. Use a CSV or JSON file.'
		);
	}

	/**
	 * Import parsed thread rows.
	 *
	 * @param array $rows Thread rows from parse_contents().
	 * @return array{imported:int,skipped:int,invalid:int,replies_imported:int,errors:array<int,string>}
	 */
	public static function import_rows( array $rows ): array {
		$result = array(
			'imported'         => 0,
			'skipped'          => 0,
			'invalid'          => 0,
			'replies_imported' => 0,
			'errors'           => array(),
		);

		$row_number = 0;
		foreach ( $rows as $row ) {
			++$row_number;
			if ( ! is_array( $row ) ) {
				++$result['invalid'];
				self::add_error( $result, $row_number, 'Row is not an object.' );
				continue;
			}

			$thread = self::normalize_thread( $row );
			if ( is_wp_error( $thread ) ) {
				++$result['invalid'];
				self::add_error( $result, $row_number, $thread->get_error_message() );
				continue;
			}

			if ( self::thread_exists( $thread ) ) {
				++$result['skipped'];
				continue;
			}

			$thread_id = self::insert_thread( $thread );
			if ( false === $thread_id ) {
				++$result['invalid'];
				self::add_error( $result, $row_number, 'Could not save thread.' );
				continue;
			}
			++$result['imported'];

			$replies                     = isset( $row['replies'] ) && is_array( $row['replies'] )
				? $row['replies']
				: array();
			$result['replies_imported'] += self::import_replies( $thread_id, $replies, $result, $row_number );
		}

		return $result;
	}

	/**
	 * Parse JSON contents into thread rows.
	 *
	 * @param string $contents Raw JSON.
	 * @return array|WP_Error
	 */
	protected static function parse_json( string $contents ) {
		$data = json_decode( $contents, true );
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $data ) ) {
			return new WP_Error(
				'ra_visual_feedback_widget_import_invalid_json',
				'Could not parse the JSON file. Check that it contains valid JSON.'
			);
		}

		if ( isset( $data['threads'] ) && is_array( $data['threads'] ) ) {
			$data = $data['threads'];
		}

		if ( count( $data ) > self::MAX_THREADS ) {
			return new WP_Error(
				'ra_visual_feedback_widget_import_too_many_rows',
				sprintf(
					'The file contains more than %d threads. Split it into smaller files.',
					self::MAX_THREADS
				)
			);
		}

		return array_values( $data );
	}

	/**
	 * Parse CSV contents into thread rows.
	 *
	 * @param string $contents Raw CSV.
	 * @return array|WP_Error
	 */
	protected static function parse_csv( string $contents ) {
		$handle = fopen( 'php://memory', 'r+b' ); // phpcs:ignore WordPress.PHP.NoJunkAdminFunctions, WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- In-memory stream for CSV parsing only.
		if ( false === $handle ) {
			return new WP_Error(
				'ra_visual_feedback_widget_import_parse_failed',
				'Could not read the CSV file.'
			);
		}

		fwrite( $handle, $contents ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- In-memory stream for CSV parsing only.
		rewind( $handle );

		$headers = fgetcsv( $handle );
		if ( ! is_array( $headers ) ) {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- In-memory stream for CSV parsing only.
			return new WP_Error(
				'ra_visual_feedback_widget_import_missing_header',
				'The CSV file must start with a header row (for example: page_url,content,author_name,author_email).'
			);
		}

		$headers[0] = ltrim( (string) $headers[0], "\xEF\xBB\xBF" ); // Strip UTF-8 BOM.
		$headers    = array_map(
			static function ( $header ) {
				return sanitize_key( trim( (string) $header ) );
			},
			$headers
		);

		$rows       = array();
		$row_number = 1;
		while ( ( $values = fgetcsv( $handle ) ) !== false ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- Standard fgetcsv loop.
			++$row_number;
			if ( count( $values ) < 2 && '' === trim( (string) ( $values[0] ?? '' ) ) ) {
				continue;
			}
			if ( count( $rows ) >= self::MAX_THREADS ) {
				fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- In-memory stream for CSV parsing only.
				return new WP_Error(
					'ra_visual_feedback_widget_import_too_many_rows',
					sprintf(
						'The file contains more than %d threads. Split it into smaller files.',
						self::MAX_THREADS
					)
				);
			}
			$rows[] = array_combine( $headers, array_pad( $values, count( $headers ), '' ) );
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- In-memory stream for CSV parsing only.

		return $rows;
	}

	/**
	 * Normalize and validate one raw thread row.
	 *
	 * @param array $row Raw row.
	 * @return array|WP_Error Normalized thread data, or WP_Error if invalid.
	 */
	protected static function normalize_thread( array $row ) {
		$page_url = esc_url_raw( trim( (string) ( $row['page_url'] ?? '' ) ) );
		if ( '' === $page_url ) {
			return new WP_Error(
				'ra_visual_feedback_widget_import_missing_url',
				'Missing or invalid page_url.'
			);
		}

		$content = RA_Visual_Feedback_Widget_Plugin::sanitize_comment_content(
			(string) ( $row['content'] ?? '' )
		);
		if ( '' === trim( wp_strip_all_tags( $content ) ) ) {
			return new WP_Error(
				'ra_visual_feedback_widget_import_missing_content',
				'Missing content.'
			);
		}

		$author_email = sanitize_email( (string) ( $row['author_email'] ?? '' ) );
		$created_at   = self::normalize_datetime( $row['created_at'] ?? null );
		$updated_at   = self::normalize_datetime( $row['updated_at'] ?? null, $created_at );

		$status = sanitize_key( (string) ( $row['status'] ?? 'open' ) );
		if ( ! in_array( $status, array( 'open', 'resolved' ), true ) ) {
			$status = 'open';
		}

		$priority = RA_Visual_Feedback_Widget_Plugin::sanitize_priority( $row['priority'] ?? 'normal' );
		if ( null === $priority ) {
			$priority = 'normal';
		}

		$attachment_id = absint( $row['attachment_id'] ?? 0 );

		return array(
			'page_url'       => $page_url,
			'page_hash'      => RA_Visual_Feedback_Widget_Plugin::get_page_hash( $page_url ),
			'page_title'     => sanitize_text_field( (string) ( $row['page_title'] ?? '' ) ),
			'locale'         => sanitize_key( (string) ( $row['locale'] ?? '' ) ),
			'selector'       => sanitize_text_field( (string) ( $row['selector'] ?? '' ) ),
			'anchor_x'       => (float) ( $row['anchor_x'] ?? 0 ),
			'anchor_y'       => (float) ( $row['anchor_y'] ?? 0 ),
			'offset_x'       => (float) ( $row['offset_x'] ?? 0 ),
			'offset_y'       => (float) ( $row['offset_y'] ?? 0 ),
			'author_user_id' => self::resolve_author_user_id( $row['author_user_id'] ?? 0, $author_email ),
			'author_name'    => sanitize_text_field( (string) ( $row['author_name'] ?? '' ) ),
			'author_email'   => $author_email,
			'content'        => $content,
			'attachment_url' => esc_url_raw( (string) ( $row['attachment_url'] ?? '' ) ),
			'attachment_id'  => $attachment_id > 0 ? (string) $attachment_id : null,
			'screenshot_uri' => RA_Visual_Feedback_Widget_Plugin::sanitize_screenshot_uri(
				(string) ( $row['screenshot_uri'] ?? '' )
			),
			'status'         => $status,
			'priority'       => $priority,
			'device_context' => sanitize_text_field( (string) ( $row['device_context'] ?? '' ) ),
			'created_at'     => $created_at,
			'updated_at'     => $updated_at,
		);
	}

	/**
	 * Normalize and validate one raw reply row.
	 *
	 * @param array $row Raw row.
	 * @return array|WP_Error Normalized reply data, or WP_Error if invalid.
	 */
	protected static function normalize_reply( array $row ) {
		$content = RA_Visual_Feedback_Widget_Plugin::sanitize_comment_content(
			(string) ( $row['content'] ?? '' )
		);
		if ( '' === trim( wp_strip_all_tags( $content ) ) ) {
			return new WP_Error(
				'ra_visual_feedback_widget_import_reply_missing_content',
				'Reply is missing content.'
			);
		}

		$author_email  = sanitize_email( (string) ( $row['author_email'] ?? '' ) );
		$created_at    = self::normalize_datetime( $row['created_at'] ?? null );
		$updated_at    = self::normalize_datetime( $row['updated_at'] ?? null, $created_at );
		$attachment_id = absint( $row['attachment_id'] ?? 0 );

		return array(
			'source_id'      => absint( $row['id'] ?? 0 ),
			'source_parent'  => absint( $row['parent_reply_id'] ?? 0 ),
			'author_user_id' => self::resolve_author_user_id( $row['author_user_id'] ?? 0, $author_email ),
			'author_name'    => sanitize_text_field( (string) ( $row['author_name'] ?? '' ) ),
			'author_email'   => $author_email,
			'content'        => $content,
			'attachment_url' => esc_url_raw( (string) ( $row['attachment_url'] ?? '' ) ),
			'attachment_id'  => $attachment_id > 0 ? (string) $attachment_id : null,
			'screenshot_uri' => RA_Visual_Feedback_Widget_Plugin::sanitize_screenshot_uri(
				(string) ( $row['screenshot_uri'] ?? '' )
			),
			'created_at'     => $created_at,
			'updated_at'     => $updated_at,
		);
	}

	/**
	 * Import replies for one thread, remapping source parent IDs.
	 *
	 * @param int   $thread_id New thread ID.
	 * @param array $replies Raw reply rows.
	 * @param array $result Result accumulator (by reference) for errors.
	 * @param int   $row_number Thread row number, for error messages.
	 * @return int Number of replies imported.
	 */
	protected static function import_replies( int $thread_id, array $replies, array &$result, int $row_number ): int {
		$imported    = 0;
		$id_map      = array();
		$pending     = array();
		$reply_index = 0;

		foreach ( $replies as $raw_reply ) {
			++$reply_index;
			if ( $reply_index > self::MAX_REPLIES_PER_THREAD || ! is_array( $raw_reply ) ) {
				continue;
			}

			$reply = self::normalize_reply( $raw_reply );
			if ( is_wp_error( $reply ) ) {
				self::add_error(
					$result,
					$row_number,
					sprintf( 'Reply %d: %s', $reply_index, $reply->get_error_message() )
				);
				continue;
			}

			$parent_id = isset( $id_map[ $reply['source_parent'] ] )
				? $id_map[ $reply['source_parent'] ]
				: null;

			$new_id = self::insert_reply( $thread_id, $reply, $parent_id );
			if ( false === $new_id ) {
				self::add_error( $result, $row_number, sprintf( 'Reply %d could not be saved.', $reply_index ) );
				continue;
			}

			++$imported;
			if ( $reply['source_id'] > 0 ) {
				$id_map[ $reply['source_id'] ] = $new_id;
			}
			if ( null === $parent_id && $reply['source_parent'] > 0 ) {
				$pending[] = array( $new_id, $reply['source_parent'] );
			}
		}

		// Second pass: parents that appeared later in the source list.
		global $wpdb;
		$replies_table = RA_Visual_Feedback_Widget_Activator::get_replies_table_name();
		foreach ( $pending as $pending_parent ) {
			list( $new_id, $source_parent ) = $pending_parent;
			if ( isset( $id_map[ $source_parent ] ) ) {
				$wpdb->update(
					$replies_table,
					array( 'parent_reply_id' => $id_map[ $source_parent ] ),
					array( 'id' => $new_id ),
					array( '%d' ),
					array( '%d' )
				);
			}
		}

		return $imported;
	}

	/**
	 * Check whether an identical thread already exists.
	 *
	 * @param array $thread Normalized thread data.
	 * @return bool
	 */
	protected static function thread_exists( array $thread ): bool {
		global $wpdb;

		$table      = RA_Visual_Feedback_Widget_Activator::get_feedback_table_name();
		$candidates = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT content FROM %i WHERE page_hash = %s AND author_email = %s AND created_at = %s',
				$table,
				$thread['page_hash'],
				$thread['author_email'],
				$thread['created_at']
			)
		);
		if ( ! $candidates ) {
			return false;
		}

		$hash = md5( $thread['content'] );
		foreach ( $candidates as $candidate ) {
			if ( hash_equals( $hash, md5( (string) $candidate->content ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Insert one normalized thread.
	 *
	 * @param array $thread Normalized thread data.
	 * @return int|false New thread ID, or false on failure.
	 */
	protected static function insert_thread( array $thread ) {
		global $wpdb;

		$table = RA_Visual_Feedback_Widget_Activator::get_feedback_table_name();
		$ok    = $wpdb->insert(
			$table,
			$thread,
			array(
				'%s',
				'%s',
				'%s',
				'%s',
				'%s',
				'%f',
				'%f',
				'%f',
				'%f',
				'%d',
				'%s',
				'%s',
				'%s',
				'%s',
				'%s',
				'%s',
				'%s',
				'%s',
				'%s',
				'%s',
				'%s',
			)
		);

		return false === $ok ? false : (int) $wpdb->insert_id;
	}

	/**
	 * Insert one normalized reply.
	 *
	 * @param int      $thread_id New thread ID.
	 * @param array    $reply Normalized reply data.
	 * @param int|null $parent_id New parent reply ID, or null.
	 * @return int|false New reply ID, or false on failure.
	 */
	protected static function insert_reply( int $thread_id, array $reply, $parent_id ) {
		global $wpdb;

		$table = RA_Visual_Feedback_Widget_Activator::get_replies_table_name();
		$ok    = $wpdb->insert(
			$table,
			array(
				'feedback_id'     => $thread_id,
				'parent_reply_id' => $parent_id,
				'author_user_id'  => $reply['author_user_id'],
				'author_name'     => $reply['author_name'],
				'author_email'    => $reply['author_email'],
				'content'         => $reply['content'],
				'attachment_url'  => $reply['attachment_url'],
				'attachment_id'   => $reply['attachment_id'],
				'screenshot_uri'  => $reply['screenshot_uri'],
				'created_at'      => $reply['created_at'],
				'updated_at'      => $reply['updated_at'],
			),
			array(
				'%d',
				'%d',
				'%d',
				'%s',
				'%s',
				'%s',
				'%s',
				'%s',
				'%s',
				'%s',
				'%s',
			)
		);

		return false === $ok ? false : (int) $wpdb->insert_id;
	}

	/**
	 * Resolve an author user ID for import.
	 *
	 * Keeps the source ID when that user exists; otherwise falls back
	 * to a user with the same email; otherwise returns null (guest).
	 *
	 * @param mixed  $user_id Source author_user_id.
	 * @param string $email Sanitized author email.
	 * @return int|null
	 */
	protected static function resolve_author_user_id( $user_id, string $email ) {
		$user_id = absint( $user_id );
		if ( $user_id > 0 && get_userdata( $user_id ) ) {
			return $user_id;
		}
		if ( '' !== $email ) {
			$user = get_user_by( 'email', $email );
			if ( $user ) {
				return (int) $user->ID;
			}
		}
		return null;
	}

	/**
	 * Normalize a datetime value to MySQL format.
	 *
	 * Values already in 'Y-m-d H:i:s' form are kept as-is
	 * (treated as site-local time, matching how threads are stored);
	 * other parseable values are converted to UTC. Empty/invalid
	 * values fall back to $fallback or the current time.
	 *
	 * @param mixed       $value Raw datetime value.
	 * @param string|null $fallback Fallback datetime.
	 * @return string
	 */
	protected static function normalize_datetime( $value, $fallback = null ): string {
		$value = trim( (string) ( $value ?? '' ) );

		if ( '' !== $value && preg_match( '/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}(:\d{2})?$/', $value ) ) {
			$normalized = str_replace( 'T', ' ', $value );
			if ( 16 === strlen( $normalized ) ) {
				$normalized .= ':00';
			}
			$timestamp = strtotime( $normalized );
			if ( false !== $timestamp ) {
				return $normalized;
			}
		}

		if ( '' !== $value ) {
			$timestamp = strtotime( $value );
			if ( false !== $timestamp ) {
				return gmdate( 'Y-m-d H:i:s', $timestamp );
			}
		}

		if ( null !== $fallback ) {
			return $fallback;
		}

		return current_time( 'mysql' );
	}

	/**
	 * Append a row error to the result, up to MAX_ERRORS.
	 *
	 * @param array  $result Result accumulator (by reference).
	 * @param int    $row_number Row number (1-based, header not counted for CSV bodies).
	 * @param string $message Error message.
	 * @return void
	 */
	protected static function add_error( array &$result, int $row_number, string $message ): void {
		if ( count( $result['errors'] ) >= self::MAX_ERRORS ) {
			return;
		}
		$result['errors'][] = sprintf( 'Row %d: %s', $row_number, $message );
	}
}
