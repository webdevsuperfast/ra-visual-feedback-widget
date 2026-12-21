<?php
/**
 * Core plugin bootstrap and shared helpers.
 *
 * @package RAVisualFeedbackWidget
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

/**
 * Main plugin class.
 */
class RA_Visual_Feedback_Widget_Plugin {

	/**
	 * Plugin text domain.
	 *
	 * @var string
	 */
	const TEXT_DOMAIN = 'ra-visual-feedback-widget';

	/**
	 * Option name.
	 *
	 * @var string
	 */
	const OPTION_NAME = 'ra_visual_feedback_widget_settings';


	/**
	 * DB version option name.
	 *
	 * @var string
	 */
	const DB_VERSION_OPTION = 'ra_visual_feedback_widget_db_version';


	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	const REST_NAMESPACE = 'ra-visual-feedback-widget/v1';


	/**
	 * Primary shortcode.
	 *
	 * @var string
	 */
	const SHORTCODE = 'ra_visual_feedback_widget';


	/**
	 * Current custom nonce action.
	 *
	 * @var string
	 */
	const NONCE_ACTION = 'ra_visual_feedback_widget_feedback_action';
	/**
	 * Guest access cookie name.
	 *
	 * @var string
	 */
	const GUEST_ACCESS_COOKIE = 'ra_visual_feedback_guest_access';


	/**
	 * Current DB schema version.
	 *
	 * @var string
	 */
	const DB_VERSION = '1.4.1';

	/**
	 * Init guard.
	 *
	 * @var bool
	 */
	protected static $initialized = false;

	/**
	 * Boot plugin.
	 *
	 * @return void
	 */
	public static function init(): void {
		if ( self::$initialized ) {
			return;
		}

		self::$initialized = true;

		RA_Visual_Feedback_Widget_Activator::maybe_upgrade();

		new RA_Visual_Feedback_Widget_REST_Controller();
		new RA_Visual_Feedback_Widget_Frontend();
		RA_Visual_Feedback_Widget_Asset_Loader::init();

		if ( is_admin() ) {
			// Threads admin first so the Feedback parent menu exists before
			// the settings page registers itself as its submenu.
			new RA_Visual_Feedback_Widget_Threads_Admin();
			new RA_Visual_Feedback_Widget_Admin();

			add_action( 'admin_init', array( 'RA_Visual_Feedback_Widget_Plugin', 'register_privacy_policy_content' ) );
			add_filter( 'wp_privacy_personal_data_exporters', array( 'RA_Visual_Feedback_Widget_Plugin', 'register_privacy_data_exporter' ) );
			add_filter( 'wp_privacy_personal_data_erasers', array( 'RA_Visual_Feedback_Widget_Plugin', 'register_privacy_data_eraser' ) );
		}
	}

	/**
	 * Register suggested privacy policy content.
	 *
	 * @return void
	 */
	public static function register_privacy_policy_content(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$content = '<p>' . esc_html__( 'Collaborative Visual Feedback Widget stores feedback threads and replies in custom database tables. Each thread or reply stores the author name and email address, the comment content, the page URL and on-page anchor position, the device context, timestamps, and any attachments or screenshots the author uploaded.', 'ra-visual-feedback-widget' ) . '</p>'
			. '<p>' . esc_html__( 'When guest access is enabled, a cookie named ra_visual_feedback_guest_access records that a visitor arrived through the guest access link. Its duration is configurable in the plugin settings (30 days by default).', 'ra-visual-feedback-widget' ) . '</p>'
			. '<p>' . esc_html__( 'This plugin connects to external services only when the site owner configures and enables them: Akismet (comment content and author details are sent for spam checking when the Akismet plugin is active), ClickUp (new threads are pushed to the configured list), and S3 storage (attachments are sent to the configured bucket).', 'ra-visual-feedback-widget' ) . '</p>'
			. '<p>' . esc_html__( 'Feedback data is retained until it is deleted from the Feedback admin screens, erased through WordPress privacy tools (Tools > Export Personal Data / Erase Personal Data), or the plugin is uninstalled, which removes its tables and settings.', 'ra-visual-feedback-widget' ) . '</p>';

		wp_add_privacy_policy_content(
			'Collaborative Visual Feedback Widget',
			wp_kses_post( $content )
		);
	}

	/**
	 * Register the personal data exporter.
	 *
	 * @param array<string, array<string, mixed>> $exporters Exporter registrations.
	 * @return array<string, array<string, mixed>>
	 */
	public static function register_privacy_data_exporter( array $exporters ): array {
		$exporters['ra-visual-feedback-widget-feedback'] = array(
			'exporter_friendly_name' => __( 'Visual Feedback Threads', 'ra-visual-feedback-widget' ),
			'callback'               => array( 'RA_Visual_Feedback_Widget_Plugin', 'export_privacy_feedback_data' ),
		);

		return $exporters;
	}

	/**
	 * Register the personal data eraser.
	 *
	 * @param array<string, array<string, mixed>> $erasers Eraser registrations.
	 * @return array<string, array<string, mixed>>
	 */
	public static function register_privacy_data_eraser( array $erasers ): array {
		$erasers['ra-visual-feedback-widget-feedback'] = array(
			'eraser_friendly_name' => __( 'Visual Feedback Threads', 'ra-visual-feedback-widget' ),
			'callback'             => array( 'RA_Visual_Feedback_Widget_Plugin', 'erase_privacy_feedback_data' ),
		);

		return $erasers;
	}

	/**
	 * Resolve the user ID for a privacy request email, if any.
	 *
	 * @param string $email_address Email address from the privacy request.
	 * @return int User ID or 0.
	 */
	protected static function privacy_request_user_id( string $email_address ): int {
		$user = get_user_by( 'email', $email_address );

		return $user ? (int) $user->ID : 0;
	}

	/**
	 * Export feedback threads and replies for one email address.
	 *
	 * @param string $email_address Email address from the privacy request.
	 * @param int    $page          Page of results to export.
	 * @return array<string, mixed> Export data and completion flag.
	 */
	public static function export_privacy_feedback_data( string $email_address, int $page = 1 ): array {
		global $wpdb;

		$email_address = sanitize_email( $email_address );
		$page          = max( 1, $page );
		$per_page      = 100;
		$offset        = ( $page - 1 ) * $per_page;
		$user_id       = self::privacy_request_user_id( $email_address );

		$feedback_table = RA_Visual_Feedback_Widget_Activator::get_feedback_table_name();
		$replies_table  = RA_Visual_Feedback_Widget_Activator::get_replies_table_name();

		if ( $user_id > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Privacy export reads custom feedback tables.
			$threads = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE author_email = %s OR author_user_id = %d ORDER BY created_at ASC LIMIT %d OFFSET %d',
					$feedback_table,
					$email_address,
					$user_id,
					$per_page,
					$offset
				),
				ARRAY_A
			);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Privacy export reads custom feedback tables.
			$replies = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE author_email = %s OR author_user_id = %d ORDER BY created_at ASC LIMIT %d OFFSET %d',
					$replies_table,
					$email_address,
					$user_id,
					$per_page,
					$offset
				),
				ARRAY_A
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Privacy export reads custom feedback tables.
			$threads = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE author_email = %s ORDER BY created_at ASC LIMIT %d OFFSET %d',
					$feedback_table,
					$email_address,
					$per_page,
					$offset
				),
				ARRAY_A
			);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Privacy export reads custom feedback tables.
			$replies = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE author_email = %s ORDER BY created_at ASC LIMIT %d OFFSET %d',
					$replies_table,
					$email_address,
					$per_page,
					$offset
				),
				ARRAY_A
			);
		}

		$threads = is_array( $threads ) ? $threads : array();
		$replies = is_array( $replies ) ? $replies : array();

		$data        = array();
		$group_label = __( 'Visual Feedback Threads', 'ra-visual-feedback-widget' );

		foreach ( $threads as $thread ) {
			$data[] = array(
				'group_id'    => 'ra-visual-feedback-widget-feedback',
				'group_label' => $group_label,
				'item_id'     => 'thread-' . (int) $thread['id'],
				'data'        => array(
					array(
						'name'  => __( 'Page URL', 'ra-visual-feedback-widget' ),
						'value' => (string) $thread['page_url'],
					),
					array(
						'name'  => __( 'Page title', 'ra-visual-feedback-widget' ),
						'value' => (string) $thread['page_title'],
					),
					array(
						'name'  => __( 'Comment', 'ra-visual-feedback-widget' ),
						'value' => wp_strip_all_tags( (string) $thread['content'] ),
					),
					array(
						'name'  => __( 'Status', 'ra-visual-feedback-widget' ),
						'value' => (string) $thread['status'],
					),
					array(
						'name'  => __( 'Attachment URL', 'ra-visual-feedback-widget' ),
						'value' => (string) $thread['attachment_url'],
					),
					array(
						'name'  => __( 'Created', 'ra-visual-feedback-widget' ),
						'value' => (string) $thread['created_at'],
					),
				),
			);
		}

		foreach ( $replies as $reply ) {
			$data[] = array(
				'group_id'    => 'ra-visual-feedback-widget-feedback',
				'group_label' => $group_label,
				'item_id'     => 'reply-' . (int) $reply['id'],
				'data'        => array(
					array(
						'name'  => __( 'Thread ID', 'ra-visual-feedback-widget' ),
						'value' => (string) (int) $reply['feedback_id'],
					),
					array(
						'name'  => __( 'Reply', 'ra-visual-feedback-widget' ),
						'value' => wp_strip_all_tags( (string) $reply['content'] ),
					),
					array(
						'name'  => __( 'Attachment URL', 'ra-visual-feedback-widget' ),
						'value' => (string) $reply['attachment_url'],
					),
					array(
						'name'  => __( 'Created', 'ra-visual-feedback-widget' ),
						'value' => (string) $reply['created_at'],
					),
				),
			);
		}

		return array(
			'data' => $data,
			'done' => count( $threads ) < $per_page && count( $replies ) < $per_page,
		);
	}

	/**
	 * Erase feedback threads and replies for one email address.
	 *
	 * @param string $email_address Email address from the privacy request.
	 * @param int    $page          Page of results (single pass; unused beyond API compatibility).
	 * @return array<string, mixed> Removal report.
	 */
	public static function erase_privacy_feedback_data( string $email_address, int $page = 1 ): array {
		global $wpdb;

		unset( $page );

		$email_address = sanitize_email( $email_address );

		if ( '' === $email_address ) {
			return array(
				'items_removed'  => 0,
				'items_retained' => false,
				'messages'       => array(),
			);
		}

		$user_id        = self::privacy_request_user_id( $email_address );
		$feedback_table = RA_Visual_Feedback_Widget_Activator::get_feedback_table_name();
		$replies_table  = RA_Visual_Feedback_Widget_Activator::get_replies_table_name();

		if ( $user_id > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Privacy erasure must delete from custom feedback tables.
			$deleted_replies = $wpdb->query(
				$wpdb->prepare(
					'DELETE FROM %i WHERE author_email = %s OR author_user_id = %d OR feedback_id IN (SELECT id FROM %i WHERE author_email = %s OR author_user_id = %d)',
					$replies_table,
					$email_address,
					$user_id,
					$feedback_table,
					$email_address,
					$user_id
				)
			);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Privacy erasure must delete from custom feedback tables.
			$deleted_threads = $wpdb->query(
				$wpdb->prepare(
					'DELETE FROM %i WHERE author_email = %s OR author_user_id = %d',
					$feedback_table,
					$email_address,
					$user_id
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Privacy erasure must delete from custom feedback tables.
			$deleted_replies = $wpdb->query(
				$wpdb->prepare(
					'DELETE FROM %i WHERE author_email = %s OR feedback_id IN (SELECT id FROM %i WHERE author_email = %s)',
					$replies_table,
					$email_address,
					$feedback_table,
					$email_address
				)
			);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Privacy erasure must delete from custom feedback tables.
			$deleted_threads = $wpdb->query(
				$wpdb->prepare(
					'DELETE FROM %i WHERE author_email = %s',
					$feedback_table,
					$email_address
				)
			);
		}

		return array(
			'items_removed'  => (int) $deleted_replies + (int) $deleted_threads,
			'items_retained' => false,
			'messages'       => array(),
		);
	}

	/**
	 * Get default settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_default_settings(): array {
		return array(
			'auto_inject'                => 1,
			'auth_rule'                  => 'authenticated',
			'theme'                      => 'system',
			'max_upload_size'            => 2,
			'allowed_file_types'         => 'jpg,jpeg,png,gif,webp',
			'storage_provider'           => 'wp_media_library',
			'storage_providers'          => array(),
			'notification_enabled'       => 0,
			'notification_on_new_thread' => 1,
			'notification_on_new_reply'  => 1,
			'notification_recipients'    => '',
			'clickup_token'              => '',
			'clickup_list_id'            => '',
			'clickup_workspace_id'       => '',
			'clickup_workspace_name'     => '',
			'clickup_space_id'           => '',
			'clickup_space_name'         => '',
			'clickup_folder_id'          => '',
			'clickup_folder_name'        => '',
			'clickup_list_name'          => '',
			'akismet_enabled'            => 1,
			'banned_phrases'             => '',

			'guest_url_param'            => '',
			'guest_cookie_days'          => 30,
		);
	}

	/**
	 * Get saved settings merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_settings(): array {
		$settings = get_option( self::OPTION_NAME, null );

		$settings = is_array( $settings ) ? $settings : array();

		$settings = wp_parse_args( $settings, self::get_default_settings() );

		$settings['auto_inject']                = empty( $settings['auto_inject'] ) ? 0 : 1;
		$settings['auth_rule']                  = in_array(
			$settings['auth_rule'],
			array( 'authenticated', 'guests', 'guests_view' ),
			true,
		)
			? $settings['auth_rule']
			: 'authenticated';
		$settings['theme']                      = in_array(
			$settings['theme'],
			array( 'light', 'dark', 'system' ),
			true,
		)
			? $settings['theme']
			: 'system';
		$settings['max_upload_size']            = isset( $settings['max_upload_size'] )
			? max( 1, min( 64, (int) $settings['max_upload_size'] ) )
			: 2;
		$settings['allowed_file_types']         = isset(
			$settings['allowed_file_types'],
		)
			? (string) $settings['allowed_file_types']
			: 'jpg,jpeg,png,gif,webp';
		$settings['storage_provider']           = in_array(
			$settings['storage_provider'],
			array( 'wp_media_library', 's3' ),
			true,
		)
			? $settings['storage_provider']
			: 'wp_media_library';
		$settings['storage_providers']          = is_array(
			$settings['storage_providers'],
		)
			? $settings['storage_providers']
			: array();
		$settings['notification_enabled']       = empty( $settings['notification_enabled'] ) ? 0 : 1;
		$settings['notification_on_new_thread'] = empty( $settings['notification_on_new_thread'] ) ? 0 : 1;
		$settings['notification_on_new_reply']  = empty( $settings['notification_on_new_reply'] ) ? 0 : 1;
		$settings['notification_recipients']    = isset( $settings['notification_recipients'] )
			? (string) $settings['notification_recipients']
			: '';

		$clickup_keys = array(
			'clickup_token',
			'clickup_list_id',
			'clickup_workspace_id',
			'clickup_workspace_name',
			'clickup_space_id',
			'clickup_space_name',
			'clickup_folder_id',
			'clickup_folder_name',
			'clickup_list_name',
		);

		foreach ( $clickup_keys as $key ) {
			$settings[ $key ] = isset( $settings[ $key ] ) ? (string) $settings[ $key ] : '';
		}

		$settings['guest_url_param'] = isset( $settings['guest_url_param'] )
			? sanitize_text_field( (string) $settings['guest_url_param'] )
			: '';

		$settings['guest_cookie_days'] = isset( $settings['guest_cookie_days'] )
			? max( 0, min( 3650, (int) $settings['guest_cookie_days'] ) )
			: 30;

		$settings['akismet_enabled'] = empty( $settings['akismet_enabled'] ) ? 0 : 1;
		$settings['banned_phrases']  = isset( $settings['banned_phrases'] )
			? sanitize_textarea_field( (string) $settings['banned_phrases'] )
			: '';

		return $settings;
	}

	/**
	 * Get single setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed|null
	 */
	public static function get_setting( $key ) {
		$settings = self::get_settings();

		return isset( $settings[ $key ] ) ? $settings[ $key ] : null;
	}

	/**
	 * Parse the configured guest URL parameter.
	 *
	 * Accepts a full query fragment ("?ravfw=testing" or "ravfw=testing") or a
	 * bare token ("testing"), which keeps the legacy "rafvw" parameter name.
	 *
	 * @return array{0: string, 1: string}|null Parameter name and value, or null when unrestricted.
	 */
	public static function get_guest_access_param(): ?array {
		$configured = self::get_setting( 'guest_url_param' );
		$configured = is_string( $configured ) ? trim( $configured ) : '';

		if ( '' === $configured ) {
			return null;
		}

		$query = ltrim( $configured, '?' );

		if ( false === strpos( $query, '=' ) ) {
			return array( 'rafvw', $query );
		}

		parse_str( $query, $params );

		foreach ( $params as $name => $value ) {
			if ( is_string( $value ) && '' !== $value ) {
				return array( (string) $name, $value );
			}
		}

		return null;
	}

	/**
	 * Check query parameters for the configured guest access token.
	 *
	 * @param array<string, mixed> $params Query parameters.
	 * @return bool
	 */
	public static function has_guest_access_token( $params ): bool {
		$gate = self::get_guest_access_param();

		if ( null === $gate ) {
			return false;
		}

		list( $name, $expected ) = $gate;

		return isset( $params[ $name ] )
			&& is_string( $params[ $name ] )
			&& hash_equals( $expected, $params[ $name ] );
	}

	/**
	 * Check whether current viewer can post feedback.
	 *
	 * Guests may post only in the "guests" auth rule. In the
	 * "authenticated" and "guests_view" rules posting requires a login,
	 * while "guests_view" still allows guests to view threads.
	 *
	 * @return bool
	 */
	public static function viewer_can_comment(): bool {
		$settings = self::get_settings();

		if ( 'guests' === $settings['auth_rule'] ) {
			return self::viewer_can_access();
		}

		return is_user_logged_in();
	}

	/**
	 * Get the expected guest access cookie value for the current gate.
	 *
	 * @return string Empty when no guest gate is configured.
	 */
	public static function get_guest_access_cookie_value(): string {
		$gate = self::get_guest_access_param();

		if ( null === $gate ) {
			return '';
		}

		list( $name, $expected ) = $gate;

		return hash_hmac( 'sha256', $name . '=' . $expected, wp_salt() );
	}

	/**
	 * Check whether the current request carries a valid guest access cookie.
	 *
	 * @return bool
	 */
	public static function has_guest_access_cookie(): bool {
		$expected = self::get_guest_access_cookie_value();

		if ( '' === $expected ) {
			return false;
		}

		if ( ! isset( $_COOKIE[ self::GUEST_ACCESS_COOKIE ] ) ) {
			return false;
		}

		$cookie = sanitize_text_field(
			wp_unslash( $_COOKIE[ self::GUEST_ACCESS_COOKIE ] ),
		);

		return hash_equals( $expected, $cookie );
	}

	/**
	 * Persist a valid guest token visit in a cookie.
	 *
	 * @return void
	 */
	public static function maybe_set_guest_access_cookie(): void {
		$days = (int) self::get_setting( 'guest_cookie_days' );

		if ( $days <= 0 ) {
			return;
		}

		$value = self::get_guest_access_cookie_value();

		if ( '' === $value || headers_sent() ) {
			return;
		}

		setcookie(
			self::GUEST_ACCESS_COOKIE,
			$value,
			array(
				'expires'  => time() + ( $days * DAY_IN_SECONDS ),
				'path'     => defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => defined( 'COOKIE_DOMAIN' ) ? COOKIE_DOMAIN : '',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}

	/**
	 * Check whether current viewer can access plugin UI.
	 *
	 * @return bool
	 */
	public static function viewer_can_access(): bool {
		$settings = self::get_settings();

		if ( 'authenticated' === $settings['auth_rule'] ) {
			return is_user_logged_in();
		}

		$gate = self::get_guest_access_param();

		if ( null === $gate ) {
			return true;
		}

		if ( is_user_logged_in() ) {
			return true;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only guest access token, no state change.
		if ( self::has_guest_access_token( wp_unslash( $_GET ) ) ) {
			self::maybe_set_guest_access_cookie();

			return true;
		}

		if ( self::has_guest_access_cookie() ) {
			return true;
		}

		if ( ! empty( $_SERVER['HTTP_REFERER'] ) ) {
			$referer_query = wp_parse_url(
				esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ),
				PHP_URL_QUERY,
			);

			if ( is_string( $referer_query ) && '' !== $referer_query ) {
				parse_str( $referer_query, $referer_params );

				if ( self::has_guest_access_token( $referer_params ) ) {
					self::maybe_set_guest_access_cookie();

					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Check whether current viewer can edit or delete a comment row.
	 *
	 * The comment author (when logged in) or a user with `edit_posts`
	 * may manage the comment. Guest comments have no verified owner,
	 * so guests can never manage comments.
	 *
	 * @param array<string, mixed>|object $comment Comment row.
	 * @return bool
	 */
	public static function viewer_can_manage_comment( $comment ): bool {
		if ( ! is_user_logged_in() ) {
			return false;
		}

		if ( current_user_can( 'edit_posts' ) ) {
			return true;
		}

		$author_user_id = 0;

		if ( is_array( $comment ) && isset( $comment['author_user_id'] ) ) {
			$author_user_id = (int) $comment['author_user_id'];
		} elseif ( is_object( $comment ) && isset( $comment->author_user_id ) ) {
			$author_user_id = (int) $comment->author_user_id;
		}

		return $author_user_id > 0 && get_current_user_id() === $author_user_id;
	}

	/**
	 * Check whether current viewer can resolve a thread.
	 *
	 * @param array<string, mixed>|object $feedback Feedback row.
	 * @return bool
	 */
	public static function viewer_can_resolve( $feedback ): bool {
		if ( ! is_user_logged_in() ) {
			return false;
		}

		if ( current_user_can( 'edit_posts' ) ) {
			return true;
		}

		$author_user_id = 0;

		if ( is_array( $feedback ) && isset( $feedback['author_user_id'] ) ) {
			$author_user_id = (int) $feedback['author_user_id'];
		} elseif ( is_object( $feedback ) && isset( $feedback->author_user_id ) ) {
			$author_user_id = (int) $feedback->author_user_id;
		}

		return $author_user_id > 0 && get_current_user_id() === $author_user_id;
	}

	/**
	 * Normalize page URL for storage and queries.
	 *
	 * @param string $url Raw URL.
	 * @return string
	 */
	public static function normalize_page_url( $url ): string {
		$url = esc_url_raw( $url );

		if ( empty( $url ) ) {
			return '';
		}

		$hash_position = strpos( $url, '#' );

		if ( false !== $hash_position ) {
			$url = substr( $url, 0, $hash_position );
		}

		$parts = wp_parse_url( $url );

		if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return '';
		}

		$normalized = $parts['scheme'] . '://' . $parts['host'];

		if ( ! empty( $parts['port'] ) ) {
			$normalized .= ':' . (int) $parts['port'];
		}

		$normalized .= ! empty( $parts['path'] ) ? $parts['path'] : '/';

		if ( isset( $parts['query'] ) && '' !== $parts['query'] ) {
			parse_str( $parts['query'], $query_params );
			$gate = self::get_guest_access_param();
			unset( $query_params['rafvw'], $query_params['ravfw'] );

			// Access tokens must not change a thread's page identity.
			if ( null !== $gate ) {
				unset( $query_params[ $gate[0] ] );
			}
			$query_string = http_build_query( $query_params, '', '&' );
			if ( '' !== $query_string ) {
				$normalized .= '?' . $query_string;
			}
		}

		return $normalized;
	}

	/**
	 * Hash normalized page URL.
	 *
	 * @param string $url Page URL.
	 * @return string
	 */
	public static function get_page_hash( $url ): string {
		$normalized = self::normalize_page_url( $url );

		return '' === $normalized ? '' : md5( $normalized );
	}

	/**
	 * Sanitize a thread priority value.
	 *
	 * @param mixed $priority Raw priority value.
	 * @return string|null One of 'normal', 'important', 'high', or null when invalid.
	 */
	public static function sanitize_priority( $priority ) {
		if ( ! is_string( $priority ) ) {
			return null;
		}

		$priority = sanitize_key( $priority );

		return in_array( $priority, array( 'normal', 'important', 'high' ), true )
			? $priority
			: null;
	}

	/**
	 * Verify custom REST write nonce.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public static function verify_request_nonce( WP_REST_Request $request ) {
		$nonce = $request->get_header( 'X-WP-Nonce' );

		if ( empty( $nonce ) ) {
			$nonce = $request->get_header( 'X-RA-Visual-Feedback-Widget-Nonce' );
		}

		if ( empty( $nonce ) ) {
			$nonce = $request->get_param( '_wpnonce' );
		}

		if ( empty( $nonce ) ) {
			$nonce = $request->get_param( '_ra_visual_feedback_widget_nonce' );
		}

		$nonce = is_string( $nonce ) ? sanitize_text_field( $nonce ) : '';

		if ( empty( $nonce ) ) {
			return new WP_Error(
				'ra_visual_feedback_widget_invalid_nonce',
				esc_html__( 'Security check failed. Refresh page and try again.', 'ra-visual-feedback-widget' ),
				array( 'status' => 403 ),
			);
		}

		if ( wp_verify_nonce( $nonce, 'wp_rest' ) || wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			return true;
		}

		return new WP_Error(
			'ra_visual_feedback_widget_invalid_nonce',
			esc_html__( 'Security check failed. Refresh page and try again.', 'ra-visual-feedback-widget' ),
			array( 'status' => 403 ),
		);
	}

	/**
	 * Sanitize selector string.
	 *
	 * @param string $selector Selector.
	 * @return string
	 */
	public static function sanitize_selector( $selector ): string {
		$selector = sanitize_text_field( $selector );

		return substr( $selector, 0, 1500 );
	}

	/**
	 * Sanitize comment text.
	 *
	 * @param string $content Raw content.
	 * @return string
	 */
	public static function sanitize_comment_content( $content ): string {
		$content = trim( wp_kses_post( (string) $content ) );

		if ( ! self::comment_content_has_text( $content ) ) {
			return '';
		}

		return $content;
	}

	/**
	 * Sanitize and validate base64 screenshot Data URI.
	 *
	 * @param string $uri Raw screenshot URI.
	 * @return string Empty string on invalid input.
	 */
	public static function sanitize_screenshot_uri( $uri ): string {
		$uri = trim( (string) $uri );

		if ( empty( $uri ) ) {
			return '';
		}

		if ( ! preg_match( '/^data:image\/(png|jpeg|gif|webp);base64,[A-Za-z0-9+\/=]+$/', $uri ) ) {
			return '';
		}

		$max_bytes = 2 * 1024 * 1024;
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Validating screenshot data URI; decoded bytes are discarded.
		$decoded = base64_decode( explode( ',', $uri, 2 )[1] ?? '', true );

		if ( false === $decoded || strlen( $decoded ) > $max_bytes ) {
			return '';
		}

		return $uri;
	}

	/**
	 * Determine whether comment content has readable text.
	 *
	 * @param string $content Content.
	 * @return bool
	 */
	public static function comment_content_has_text( $content ): bool {
		$text = html_entity_decode(
			wp_strip_all_tags( (string) $content, true ),
			ENT_QUOTES,
			'UTF-8',
		);
		$text = str_replace( "\xc2\xa0", ' ', $text );
		$text = preg_replace( '/\s+/u', ' ', $text );

		return is_string( $text ) && '' !== trim( $text );
	}

	/**
	 * Determine whether comment content contains HTML markup.
	 *
	 * @param string $content Content.
	 * @return bool
	 */
	public static function comment_content_contains_html( $content ): bool {
		return wp_strip_all_tags( (string) $content, false ) !==
			(string) $content;
	}

	/**
	 * Get list of allowed MIME types from settings.
	 *
	 * @return array<string, string>
	 */
	public static function get_allowed_mime_types(): array {
		$extensions = self::get_setting( 'allowed_file_types' );
		$extensions = is_string( $extensions ) ? $extensions : '';
		$list       = array_map( 'trim', explode( ',', $extensions ) );
		$mime_map   = array();

		foreach ( $list as $ext ) {
			$mime = self::get_extension_mime( $ext );

			if ( ! $mime ) {
				$filetype = wp_check_filetype( "file.{$ext}" );
				$mime     = $filetype['type'] ?? false;
			}

			if ( $mime ) {
				$mime_map[ $ext ] = $mime;
			}
		}

		return $mime_map;
	}

	/**
	 * Map common extensions to MIME types.
	 *
	 * @param string $ext Extension.
	 * @return string|false
	 */
	protected static function get_extension_mime( $ext ) {
		$map = array(
			'jpg'  => 'image/jpeg',
			'jpeg' => 'image/jpeg',
			'png'  => 'image/png',
			'gif'  => 'image/gif',
			'webp' => 'image/webp',
			'pdf'  => 'application/pdf',
			'doc'  => 'application/msword',
			'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
		);

		return isset( $map[ $ext ] ) ? $map[ $ext ] : false;
	}

	/**
	 * Get max upload size in bytes.
	 *
	 * @return int
	 */
	public static function get_max_upload_size(): int {
		$mb = (int) self::get_setting( 'max_upload_size' );

		return $mb > 0 ? $mb * MB_IN_BYTES : 2 * MB_IN_BYTES;
	}

	/**
	 * Handle file upload using active storage provider.
	 *
	 * @param array $file_data Single file from $_FILES.
	 * @return array{attachment_id: int|string, attachment_url: string}|WP_Error
	 */
	public static function handle_file_upload( array $file_data ) {
		require_once __DIR__ . '/class-ra-visual-feedback-widget-storage-manager.php';

		return RA_Visual_Feedback_Widget_Storage_Manager::upload( $file_data );
	}
}
