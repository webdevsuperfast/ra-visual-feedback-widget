<?php
/**
 * Custom REST API routes.
 *
 * @package RAVisualFeedbackWidget
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Custom visual-feedback tables require $wpdb; caching would serve stale feedback.

if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

require_once __DIR__ . '/class-ra-visual-feedback-widget-plugin.php';
require_once __DIR__ . '/class-ra-visual-feedback-widget-activator.php';
require_once __DIR__ . '/class-ra-visual-feedback-widget-notifier.php';
require_once __DIR__ . '/class-ra-visual-feedback-widget-clickup.php';
require_once __DIR__ . '/class-ra-visual-feedback-widget-spam-guard.php';

/**
 * REST controller for visual feedback data.
 */
class RA_Visual_Feedback_Widget_REST_Controller {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register plugin routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$namespaces = array( RA_Visual_Feedback_Widget_Plugin::REST_NAMESPACE );

		foreach ( $namespaces as $namespace ) {
			register_rest_route(
				$namespace,
				'/threads',
				array(
					array(
						'methods'             => WP_REST_Server::READABLE,
						'callback'            => array( $this, 'get_threads' ),
						'permission_callback' => array( $this, 'can_view_threads' ),
						'args'                => array(
							'url' => array(
								'required'          => true,
								'sanitize_callback' => 'esc_url_raw',
							),
						),
					),
					array(
						'methods'             => WP_REST_Server::CREATABLE,
						'callback'            => array( $this, 'create_thread' ),
						'permission_callback' => array( $this, 'can_create_thread' ),
					),
				)
			);

			register_rest_route(
				$namespace,
				'/threads/(?P<id>\d+)/replies',
				array(
					array(
						'methods'             => WP_REST_Server::CREATABLE,
						'callback'            => array( $this, 'create_reply' ),
						'permission_callback' => array( $this, 'can_create_reply' ),
					),
				)
			);

			register_rest_route(
				$namespace,
				'/threads/(?P<id>\d+)',
				array(
					array(
						'methods'             => WP_REST_Server::EDITABLE,
						'callback'            => array( $this, 'update_thread' ),
						'permission_callback' => array( $this, 'can_manage_thread' ),
					),
					array(
						'methods'             => WP_REST_Server::DELETABLE,
						'callback'            => array( $this, 'delete_thread' ),
						'permission_callback' => array( $this, 'can_delete_thread' ),
					),
				)
			);

			register_rest_route(
				$namespace,
				'/threads/(?P<id>\d+)/replies/(?P<reply_id>\d+)',
				array(
					array(
						'methods'             => WP_REST_Server::EDITABLE,
						'callback'            => array( $this, 'update_reply' ),
						'permission_callback' => array( $this, 'can_manage_reply' ),
					),
					array(
						'methods'             => WP_REST_Server::DELETABLE,
						'callback'            => array( $this, 'delete_reply' ),
						'permission_callback' => array( $this, 'can_delete_reply' ),
					),
				)
			);

			register_rest_route(
				$namespace,
				'/threads/(?P<id>\d+)/resolve',
				array(
					array(
						'methods'             => WP_REST_Server::CREATABLE,
						'callback'            => array( $this, 'resolve_thread' ),
						'permission_callback' => array( $this, 'can_resolve_thread' ),
					),
				)
			);

			register_rest_route(
				$namespace,
				'/upload',
				array(
					array(
						'methods'             => WP_REST_Server::CREATABLE,
						'callback'            => array( $this, 'upload_file' ),
						'permission_callback' => array( $this, 'can_create_thread' ),
					),
				)
			);
		}

		$this->register_clickup_routes();
	}

	/**
	 * Register ClickUp wizard routes.
	 *
	 * @return void
	 */
	protected function register_clickup_routes(): void {
		$can_admin = function () {
			if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
				return new WP_Error(
					'ra_visual_feedback_widget_forbidden',
					esc_html__(
						'You are not allowed to access this resource.',
						'ra-visual-feedback-widget',
					),
					array( 'status' => 403 ),
				);
			}

			return true;
		};

		register_rest_route(
			RA_Visual_Feedback_Widget_Plugin::REST_NAMESPACE,
			'/clickup/workspaces',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'clickup_workspaces' ),
				'permission_callback' => $can_admin,
				'args'                => array(
					'_wpnonce' => array(
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			),
		);

		register_rest_route(
			RA_Visual_Feedback_Widget_Plugin::REST_NAMESPACE,
			'/clickup/spaces',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'clickup_spaces' ),
				'permission_callback' => $can_admin,
				'args'                => array(
					'workspace_id' => array(
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'_wpnonce'     => array(
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			),
		);

		register_rest_route(
			RA_Visual_Feedback_Widget_Plugin::REST_NAMESPACE,
			'/clickup/folders',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'clickup_folders' ),
				'permission_callback' => $can_admin,
				'args'                => array(
					'space_id' => array(
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'_wpnonce' => array(
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			),
		);

		register_rest_route(
			RA_Visual_Feedback_Widget_Plugin::REST_NAMESPACE,
			'/clickup/lists',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'clickup_lists' ),
				'permission_callback' => $can_admin,
				'args'                => array(
					'folder_id' => array(
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'_wpnonce'  => array(
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			),
		);

		register_rest_route(
			RA_Visual_Feedback_Widget_Plugin::REST_NAMESPACE,
			'/clickup/folderless-lists',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'clickup_folderless_lists' ),
				'permission_callback' => $can_admin,
				'args'                => array(
					'space_id' => array(
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'_wpnonce' => array(
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			),
		);
	}

	/**
	 * Permission: read threads.
	 *
	 * @return true|WP_Error
	 */
	public function can_view_threads() {
		if ( ! RA_Visual_Feedback_Widget_Plugin::viewer_can_access() ) {
			return new WP_Error(
				'ra_visual_feedback_widget_forbidden',
				esc_html__(
					'You are not allowed to access feedback on this site.',
					'ra-visual-feedback-widget',
				),
				array( 'status' => 403 ),
			);
		}

		return true;
	}

	/**
	 * Permission: create thread.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function can_create_thread( WP_REST_Request $request ) {
		$nonce_check = RA_Visual_Feedback_Widget_Plugin::verify_request_nonce(
			$request,
		);

		if ( is_wp_error( $nonce_check ) ) {
			return $nonce_check;
		}

		$view_check = $this->can_view_threads();

		if ( is_wp_error( $view_check ) ) {
			return $view_check;
		}

		if ( ! RA_Visual_Feedback_Widget_Plugin::viewer_can_comment() ) {
			return new WP_Error(
				'ra_visual_feedback_widget_login_required',
				esc_html__(
					'You must be logged in to add comments.',
					'ra-visual-feedback-widget',
				),
				array( 'status' => 403 ),
			);
		}

		return true;
	}

	/**
	 * Permission: create reply.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function can_create_reply( WP_REST_Request $request ) {
		$nonce_check = RA_Visual_Feedback_Widget_Plugin::verify_request_nonce(
			$request,
		);

		if ( is_wp_error( $nonce_check ) ) {
			return $nonce_check;
		}

		$view_check = $this->can_view_threads();

		if ( is_wp_error( $view_check ) ) {
			return $view_check;
		}

		if ( ! RA_Visual_Feedback_Widget_Plugin::viewer_can_comment() ) {
			return new WP_Error(
				'ra_visual_feedback_widget_login_required',
				esc_html__(
					'You must be logged in to add comments.',
					'ra-visual-feedback-widget',
				),
				array( 'status' => 403 ),
			);
		}

		return true;
	}

	/**
	 * Permission: resolve thread.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function can_resolve_thread( WP_REST_Request $request ) {
		$nonce_check = RA_Visual_Feedback_Widget_Plugin::verify_request_nonce(
			$request,
		);

		if ( is_wp_error( $nonce_check ) ) {
			return $nonce_check;
		}

		$thread = $this->get_feedback_row( (int) $request['id'] );

		if ( empty( $thread ) ) {
			return new WP_Error(
				'ra_visual_feedback_widget_not_found',
				esc_html__(
					'Thread not found.',
					'ra-visual-feedback-widget',
				),
				array( 'status' => 404 ),
			);
		}

		if ( ! RA_Visual_Feedback_Widget_Plugin::viewer_can_resolve( $thread ) ) {
			return new WP_Error(
				'ra_visual_feedback_widget_cannot_resolve',
				esc_html__(
					'You are not allowed to resolve this thread.',
					'ra-visual-feedback-widget',
				),
				array( 'status' => 403 ),
			);
		}

		return true;
	}

	/**
	 * Check permission to edit or delete a thread comment.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function can_manage_thread( WP_REST_Request $request ) {
		$nonce_check = RA_Visual_Feedback_Widget_Plugin::verify_request_nonce(
			$request,
		);

		if ( is_wp_error( $nonce_check ) ) {
			return $nonce_check;
		}

		$thread = $this->get_feedback_row( (int) $request['id'] );

		if ( empty( $thread ) ) {
			return new WP_Error(
				'ra_visual_feedback_widget_not_found',
				esc_html__(
					'Thread not found.',
					'ra-visual-feedback-widget',
				),
				array( 'status' => 404 ),
			);
		}

		if ( ! RA_Visual_Feedback_Widget_Plugin::viewer_can_manage_comment( $thread ) ) {
			return $this->cannot_manage_error();
		}

		return true;
	}

	/**
	 * Check permission to edit or delete a reply comment.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function can_manage_reply( WP_REST_Request $request ) {
		$nonce_check = RA_Visual_Feedback_Widget_Plugin::verify_request_nonce(
			$request,
		);

		if ( is_wp_error( $nonce_check ) ) {
			return $nonce_check;
		}

		$reply = $this->get_reply_row( (int) $request['reply_id'] );

		if ( empty( $reply ) || (int) $reply['feedback_id'] !== (int) $request['id'] ) {
			return new WP_Error(
				'ra_visual_feedback_widget_reply_not_found',
				esc_html__(
					'Reply not found.',
					'ra-visual-feedback-widget',
				),
				array( 'status' => 404 ),
			);
		}

		if ( ! RA_Visual_Feedback_Widget_Plugin::viewer_can_manage_comment( $reply ) ) {
			return $this->cannot_manage_error();
		}

		return true;
	}

	/**
	 * Check permission to delete a thread comment.
	 *
	 * Deleting a thread also deletes all of its replies, so a thread
	 * author may only delete it when every reply is their own. Users
	 * who can manage any comment (`edit_posts`) may delete any thread.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function can_delete_thread( WP_REST_Request $request ) {
		$nonce_check = RA_Visual_Feedback_Widget_Plugin::verify_request_nonce(
			$request,
		);

		if ( is_wp_error( $nonce_check ) ) {
			return $nonce_check;
		}

		$thread = $this->get_feedback_row( (int) $request['id'] );

		if ( empty( $thread ) ) {
			return new WP_Error(
				'ra_visual_feedback_widget_not_found',
				esc_html__(
					'Thread not found.',
					'ra-visual-feedback-widget',
				),
				array( 'status' => 404 ),
			);
		}

		if ( ! $this->viewer_can_delete_thread( $thread ) ) {
			return $this->cannot_delete_error(
				esc_html__(
					'You cannot delete this thread because it contains replies from other users.',
					'ra-visual-feedback-widget',
				)
			);
		}

		return true;
	}

	/**
	 * Check permission to delete a reply comment.
	 *
	 * Deleting a reply also deletes its nested replies, so a reply
	 * author may only delete it when every nested reply is their own.
	 * Users who can manage any comment (`edit_posts`) may delete any
	 * reply.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function can_delete_reply( WP_REST_Request $request ) {
		$nonce_check = RA_Visual_Feedback_Widget_Plugin::verify_request_nonce(
			$request,
		);

		if ( is_wp_error( $nonce_check ) ) {
			return $nonce_check;
		}

		$reply = $this->get_reply_row( (int) $request['reply_id'] );

		if ( empty( $reply ) || (int) $reply['feedback_id'] !== (int) $request['id'] ) {
			return new WP_Error(
				'ra_visual_feedback_widget_reply_not_found',
				esc_html__(
					'Reply not found.',
					'ra-visual-feedback-widget',
				),
				array( 'status' => 404 ),
			);
		}

		if ( ! $this->viewer_can_delete_reply( $reply ) ) {
			return $this->cannot_delete_error(
				esc_html__(
					'You cannot delete this reply because it contains nested replies from other users.',
					'ra-visual-feedback-widget',
				)
			);
		}

		return true;
	}

	/**
	 * Check whether the current viewer may delete a thread and all of
	 * its replies.
	 *
	 * @param array<string, mixed>                  $thread Thread row.
	 * @param array<int, array<string, mixed>>|null $replies Replies for the thread, when already loaded.
	 * @return bool
	 */
	protected function viewer_can_delete_thread( array $thread, ?array $replies = null ): bool {
		if ( ! RA_Visual_Feedback_Widget_Plugin::viewer_can_manage_comment( $thread ) ) {
			return false;
		}

		if ( current_user_can( 'edit_posts' ) ) {
			return true;
		}

		$thread_author_id = isset( $thread['author_user_id'] ) ? (int) $thread['author_user_id'] : 0;

		if ( null !== $replies ) {
			foreach ( $replies as $reply ) {
				$reply_author_id = isset( $reply['author_user_id'] ) ? (int) $reply['author_user_id'] : 0;

				if ( $reply_author_id !== $thread_author_id ) {
					return false;
				}
			}

			return true;
		}

		global $wpdb;

		$foreign_replies = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE feedback_id = %d AND COALESCE(author_user_id, 0) <> %d',
				RA_Visual_Feedback_Widget_Activator::get_replies_table_name(),
				(int) $thread['id'],
				$thread_author_id,
			)
		);

		return 0 === $foreign_replies;
	}

	/**
	 * Check whether the current viewer may delete a reply and its
	 * nested replies.
	 *
	 * @param array<string, mixed>                  $reply Reply row.
	 * @param array<int, array<string, mixed>>|null $thread_replies All replies on the reply's thread, when already loaded.
	 * @return bool
	 */
	protected function viewer_can_delete_reply( array $reply, ?array $thread_replies = null ): bool {
		if ( ! RA_Visual_Feedback_Widget_Plugin::viewer_can_manage_comment( $reply ) ) {
			return false;
		}

		if ( current_user_can( 'edit_posts' ) ) {
			return true;
		}

		$feedback_id = isset( $reply['feedback_id'] ) ? (int) $reply['feedback_id'] : 0;

		if ( null === $thread_replies ) {
			$grouped        = $this->get_replies_for_threads( array( $feedback_id ) );
			$thread_replies = isset( $grouped[ $feedback_id ] ) ? $grouped[ $feedback_id ] : array();
		}

		$reply_author_id    = isset( $reply['author_user_id'] ) ? (int) $reply['author_user_id'] : 0;
		$children_by_parent = array();

		foreach ( $thread_replies as $thread_reply ) {
			$parent_id                          = isset( $thread_reply['parent_reply_id'] ) ? (int) $thread_reply['parent_reply_id'] : 0;
			$children_by_parent[ $parent_id ][] = $thread_reply;
		}

		$visited = array( (int) $reply['id'] => true );
		$queue   = array( (int) $reply['id'] );

		while ( ! empty( $queue ) ) {
			$parent_id = array_shift( $queue );

			if ( empty( $children_by_parent[ $parent_id ] ) ) {
				continue;
			}

			foreach ( $children_by_parent[ $parent_id ] as $child ) {
				$child_id = isset( $child['id'] ) ? (int) $child['id'] : 0;

				if ( isset( $visited[ $child_id ] ) ) {
					continue;
				}

				$visited[ $child_id ] = true;

				$child_author_id = isset( $child['author_user_id'] ) ? (int) $child['author_user_id'] : 0;

				if ( $child_author_id !== $reply_author_id ) {
					return false;
				}

				$queue[] = $child_id;
			}
		}

		return true;
	}

	/**
	 * Build the cannot-delete-comment error.
	 *
	 * @param string $message Translated error message.
	 * @return WP_Error
	 */
	protected function cannot_delete_error( string $message ): WP_Error {
		return new WP_Error(
			'ra_visual_feedback_widget_cannot_delete',
			$message,
			array( 'status' => 403 ),
		);
	}

	/**
	 * Build the cannot-manage-comment error.
	 *
	 * @return WP_Error
	 */
	protected function cannot_manage_error(): WP_Error {
		return new WP_Error(
			'ra_visual_feedback_widget_cannot_manage',
			esc_html__(
				'You are not allowed to edit or delete this comment.',
				'ra-visual-feedback-widget',
			),
			array( 'status' => 403 ),
		);
	}

	/**
	 * Fetch threads for current page.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_threads( WP_REST_Request $request ) {
		$url = RA_Visual_Feedback_Widget_Plugin::normalize_page_url(
			(string) $request->get_param( 'url' ),
		);

		if ( empty( $url ) ) {
			return new WP_Error(
				'ra_visual_feedback_widget_invalid_url',
				esc_html__(
					'A valid page URL is required.',
					'ra-visual-feedback-widget',
				),
				array( 'status' => 400 ),
			);
		}

		return rest_ensure_response( $this->get_threads_by_url( $url ) );
	}

	/**
	 * Create top-level thread.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_thread( WP_REST_Request $request ) {
		global $wpdb;

		$feedback_table = RA_Visual_Feedback_Widget_Activator::get_feedback_table_name();
		$page_url       = RA_Visual_Feedback_Widget_Plugin::normalize_page_url(
			(string) $request->get_param( 'page_url' ),
		);
		$page_title     = sanitize_text_field(
			(string) $request->get_param( 'page_title' ),
		);
		$selector       = RA_Visual_Feedback_Widget_Plugin::sanitize_selector(
			(string) $request->get_param( 'selector' ),
		);
		$content        = RA_Visual_Feedback_Widget_Plugin::sanitize_comment_content(
			(string) $request->get_param( 'content' ),
		);
		$actor          = $this->get_actor_data( $request );
		$anchor_x       = round( (float) $request->get_param( 'anchor_x' ), 2 );
		$anchor_y       = round( (float) $request->get_param( 'anchor_y' ), 2 );
		$offset_x       = round( (float) $request->get_param( 'offset_x' ), 4 );
		$offset_y       = round( (float) $request->get_param( 'offset_y' ), 4 );

		if ( empty( $page_url ) || empty( $selector ) ) {
			return new WP_Error(
				'ra_visual_feedback_widget_invalid_anchor',
				esc_html__(
					'A valid page URL and element selector are required.',
					'ra-visual-feedback-widget',
				),
				array( 'status' => 400 ),
			);
		}

		if ( empty( $content ) ) {
			return new WP_Error(
				'ra_visual_feedback_widget_empty_content',
				esc_html__(
					'Comment text is required.',
					'ra-visual-feedback-widget',
				),
				array( 'status' => 400 ),
			);
		}

		if ( empty( $actor['name'] ) ) {
			return new WP_Error(
				'ra_visual_feedback_widget_missing_name',
				esc_html__(
					'Guest name is required.',
					'ra-visual-feedback-widget',
				),
				array( 'status' => 400 ),
			);
		}

		$spam_check = RA_Visual_Feedback_Widget_Spam_Guard::check_submission(
			array(
				'content'      => $content,
				'author_name'  => $actor['name'],
				'author_email' => $actor['email'],
				'page_url'     => $page_url,
			)
		);

		if ( is_wp_error( $spam_check ) ) {
			return $spam_check;
		}

		$attachment_url = (string) $request->get_param( 'attachment_url' );
		$attachment_id  = (int) $request->get_param( 'attachment_id' );
		$device_context = sanitize_text_field(
			(string) $request->get_param( 'device_context' ),
		);
		$screenshot_uri = RA_Visual_Feedback_Widget_Plugin::sanitize_screenshot_uri(
			(string) $request->get_param( 'screenshot_uri' ),
		);

		$now = current_time( 'mysql' );
		$ok  = $wpdb->insert(
			$feedback_table,
			array(
				'page_url'       => $page_url,
				'page_hash'      => RA_Visual_Feedback_Widget_Plugin::get_page_hash(
					$page_url,
				),
				'page_title'     => $page_title,
				'locale'         => determine_locale(),
				'selector'       => $selector,
				'anchor_x'       => $anchor_x,
				'anchor_y'       => $anchor_y,
				'offset_x'       => $offset_x,
				'offset_y'       => $offset_y,
				'author_user_id' =>
					$actor['user_id'] > 0 ? $actor['user_id'] : null,
				'author_name'    => $actor['name'],
				'author_email'   => $actor['email'],
				'content'        => $content,
				'attachment_url' => $attachment_url,
				'attachment_id'  => ! empty( $attachment_id )
					? (string) $attachment_id
					: null,
				'screenshot_uri' => $screenshot_uri,
				'status'         => 'open',
				'device_context' => $device_context,
				'created_at'     => $now,
				'updated_at'     => $now,
			),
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
				'%d',
				'%s',
				'%s',
				'%s',
				'%s',
				'%s',
			),
		);

		if ( false === $ok ) {
			return new WP_Error(
				'ra_visual_feedback_widget_insert_failed',
				esc_html__(
					'Could not save thread.',
					'ra-visual-feedback-widget',
				),
				array( 'status' => 500 ),
			);
		}

		$thread_id = (int) $wpdb->insert_id;

		RA_Visual_Feedback_Widget_Notifier::notify_new_thread(
			array(
				'id'           => $thread_id,
				'page_url'     => $page_url,
				'page_title'   => $page_title,
				'author_name'  => $actor['name'],
				'author_email' => $actor['email'],
				'content'      => $content,
			)
		);

		$clickup_result = self::push_feedback_to_clickup(
			array(
				'thread_id'    => $thread_id,
				'page_url'     => $page_url,
				'page_title'   => $page_title,
				'author_name'  => $actor['name'],
				'author_email' => $actor['email'],
				'content'      => $content,
				'selector'     => $selector,
			)
		);

		$response = rest_ensure_response( $this->get_thread_by_id( $thread_id ) );
		$response->set_status( 201 );

		return $response;
	}

	/**
	 * Create reply inside thread.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_reply( WP_REST_Request $request ) {
		global $wpdb;

		$replies_table   = RA_Visual_Feedback_Widget_Activator::get_replies_table_name();
		$thread_id       = (int) $request['id'];
		$thread          = $this->get_feedback_row( $thread_id );
		$content         = RA_Visual_Feedback_Widget_Plugin::sanitize_comment_content(
			(string) $request->get_param( 'content' ),
		);
		$parent_reply_id = (int) $request->get_param( 'parent_reply_id' );
		$actor           = $this->get_actor_data( $request );

		if ( empty( $thread ) ) {
			return new WP_Error(
				'ra_visual_feedback_widget_thread_missing',
				esc_html__(
					'Thread not found.',
					'ra-visual-feedback-widget',
				),
				array( 'status' => 404 ),
			);
		}

		if ( 'resolved' === $thread['status'] ) {
			return new WP_Error(
				'ra_visual_feedback_widget_thread_resolved',
				esc_html__(
					'Resolved threads cannot accept new replies.',
					'ra-visual-feedback-widget',
				),
				array( 'status' => 409 ),
			);
		}

		if ( empty( $content ) ) {
			return new WP_Error(
				'ra_visual_feedback_widget_empty_reply',
				esc_html__(
					'Reply text is required.',
					'ra-visual-feedback-widget',
				),
				array( 'status' => 400 ),
			);
		}

		if ( empty( $actor['name'] ) ) {
			return new WP_Error(
				'ra_visual_feedback_widget_missing_name',
				esc_html__(
					'Guest name is required.',
					'ra-visual-feedback-widget',
				),
				array( 'status' => 400 ),
			);
		}

		if (
			$parent_reply_id > 0 &&
			! $this->reply_belongs_to_thread( $parent_reply_id, $thread_id )
		) {
			return new WP_Error(
				'ra_visual_feedback_widget_invalid_parent_reply',
				esc_html__(
					'Parent reply does not belong to this thread.',
					'ra-visual-feedback-widget',
				),
				array( 'status' => 400 ),
			);
		}

		$spam_check = RA_Visual_Feedback_Widget_Spam_Guard::check_submission(
			array(
				'content'      => $content,
				'author_name'  => $actor['name'],
				'author_email' => $actor['email'],
				'page_url'     => isset( $thread['page_url'] ) ? (string) $thread['page_url'] : '',
			)
		);

		if ( is_wp_error( $spam_check ) ) {
			return $spam_check;
		}

		$attachment_url = (string) $request->get_param( 'attachment_url' );
		$attachment_id  = (int) $request->get_param( 'attachment_id' );
		$screenshot_uri = RA_Visual_Feedback_Widget_Plugin::sanitize_screenshot_uri(
			(string) $request->get_param( 'screenshot_uri' ),
		);

		$now = current_time( 'mysql' );
		$ok  = $wpdb->insert(
			$replies_table,
			array(
				'feedback_id'     => $thread_id,
				'parent_reply_id' =>
					$parent_reply_id > 0 ? $parent_reply_id : null,
				'author_user_id'  =>
					$actor['user_id'] > 0 ? $actor['user_id'] : null,
				'author_name'     => $actor['name'],
				'author_email'    => $actor['email'],
				'content'         => $content,
				'attachment_url'  => $attachment_url,
				'attachment_id'   => ! empty( $attachment_id )
					? (string) $attachment_id
					: null,
				'screenshot_uri'  => empty( $screenshot_uri ) ? '' : $screenshot_uri,
				'created_at'      => $now,
				'updated_at'      => $now,
			),
			array( '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s' ),
		);

		if ( false === $ok ) {
			return new WP_Error(
				'ra_visual_feedback_widget_reply_failed',
				esc_html__(
					'Could not save reply.',
					'ra-visual-feedback-widget',
				),
				array( 'status' => 500 ),
			);
		}

		$wpdb->update(
			RA_Visual_Feedback_Widget_Activator::get_feedback_table_name(),
			array( 'updated_at' => $now ),
			array( 'id' => $thread_id ),
			array( '%s' ),
			array( '%d' ),
		);

		RA_Visual_Feedback_Widget_Notifier::notify_new_reply(
			array(
				'author_name'  => $actor['name'],
				'author_email' => $actor['email'],
				'content'      => $content,
			),
			$thread,
		);

		if ( ! empty( $thread['clickup_task_id'] ) ) {
			$settings = RA_Visual_Feedback_Widget_Plugin::get_settings();
			$token    = isset( $settings['clickup_token'] )
				? $settings['clickup_token']
				: '';

			if ( ! empty( $token ) ) {
				$clickup_comment = sprintf(
					"**%s** replied:\n\n%s",
					$actor['name'],
					$content,
				);

				$clickup_result = RA_Visual_Feedback_Widget_ClickUp::create_task_comment(
					$token,
					$thread['clickup_task_id'],
					$clickup_comment,
				);

			}
		}

		$response = rest_ensure_response( $this->get_thread_by_id( $thread_id ) );
		$response->set_status( 201 );

		return $response;
	}

	/**
	 * Resolve thread.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function resolve_thread( WP_REST_Request $request ) {
		global $wpdb;

		$thread_id = (int) $request['id'];
		$thread    = $this->get_feedback_row( $thread_id );

		if ( empty( $thread ) ) {
			return new WP_Error(
				'ra_visual_feedback_widget_thread_missing',
				esc_html__(
					'Thread not found.',
					'ra-visual-feedback-widget',
				),
				array( 'status' => 404 ),
			);
		}

		if ( 'resolved' !== $thread['status'] ) {
			$updated = $wpdb->update(
				RA_Visual_Feedback_Widget_Activator::get_feedback_table_name(),
				array(
					'status'     => 'resolved',
					'updated_at' => current_time( 'mysql' ),
				),
				array( 'id' => $thread_id ),
				array( '%s', '%s' ),
				array( '%d' ),
			);

			if ( false === $updated ) {
				return new WP_Error(
					'ra_visual_feedback_widget_resolve_failed',
					esc_html__(
						'Could not resolve thread.',
						'ra-visual-feedback-widget',
					),
					array( 'status' => 500 ),
				);
			}

			if ( ! empty( $thread['clickup_task_id'] ) ) {
				$settings = RA_Visual_Feedback_Widget_Plugin::get_settings();
				$token    = isset( $settings['clickup_token'] )
					? $settings['clickup_token']
					: '';

				if ( ! empty( $token ) ) {
					$list_id = isset( $settings['clickup_list_id'] )
						? $settings['clickup_list_id']
						: '';

					$closed_status = RA_Visual_Feedback_Widget_ClickUp::get_closed_status_name(
						$token,
						$list_id,
					);

					if ( ! is_wp_error( $closed_status ) ) {
						$clickup_result = RA_Visual_Feedback_Widget_ClickUp::update_task(
							$token,
							$thread['clickup_task_id'],
							array( 'status' => $closed_status ),
						);

					}
				}
			}
		}

		return rest_ensure_response( $this->get_thread_by_id( $thread_id ) );
	}

	/**
	 * Update thread comment content.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_thread( WP_REST_Request $request ) {
		global $wpdb;

		$thread_id = (int) $request['id'];
		$thread    = $this->get_feedback_row( $thread_id );

		if ( empty( $thread ) ) {
			return new WP_Error(
				'ra_visual_feedback_widget_not_found',
				esc_html__(
					'Thread not found.',
					'ra-visual-feedback-widget',
				),
				array( 'status' => 404 ),
			);
		}

		$content_param  = $request->get_param( 'content' );
		$priority_param = $request->get_param( 'priority' );

		$content = null;
		if ( null !== $content_param ) {
			$content = RA_Visual_Feedback_Widget_Plugin::sanitize_comment_content(
				(string) $content_param,
			);

			if ( '' === $content ) {
				return new WP_Error(
					'ra_visual_feedback_widget_empty_content',
					esc_html__(
						'Comment content is required.',
						'ra-visual-feedback-widget',
					),
					array( 'status' => 400 ),
				);
			}
		}

		$priority = null;
		if ( null !== $priority_param ) {
			$priority = RA_Visual_Feedback_Widget_Plugin::sanitize_priority( $priority_param );

			if ( null === $priority ) {
				return new WP_Error(
					'ra_visual_feedback_widget_invalid_priority',
					esc_html__(
						'Invalid priority. Use normal, important, or high.',
						'ra-visual-feedback-widget',
					),
					array( 'status' => 400 ),
				);
			}
		}

		if ( null === $content && null === $priority ) {
			return new WP_Error(
				'ra_visual_feedback_widget_empty_content',
				esc_html__(
					'Comment content is required.',
					'ra-visual-feedback-widget',
				),
				array( 'status' => 400 ),
			);
		}

		if ( null !== $content ) {
			$spam_check = RA_Visual_Feedback_Widget_Spam_Guard::check_submission(
				array(
					'content'      => $content,
					'author_name'  => $thread['author_name'],
					'author_email' => $thread['author_email'],
					'page_url'     => $thread['page_url'],
				)
			);

			if ( is_wp_error( $spam_check ) ) {
				return $spam_check;
			}
		}

		$data    = array( 'updated_at' => current_time( 'mysql' ) );
		$formats = array( '%s' );
		if ( null !== $content ) {
			$data['content'] = $content;
			$formats[]       = '%s';
		}
		if ( null !== $priority ) {
			$data['priority'] = $priority;
			$formats[]        = '%s';
		}

		$updated = $wpdb->update(
			RA_Visual_Feedback_Widget_Activator::get_feedback_table_name(),
			$data,
			array( 'id' => $thread_id ),
			$formats,
			array( '%d' ),
		);

		if ( false === $updated ) {
			return new WP_Error(
				'ra_visual_feedback_widget_update_failed',
				esc_html__(
					'Could not update comment.',
					'ra-visual-feedback-widget',
				),
				array( 'status' => 500 ),
			);
		}

		return rest_ensure_response( $this->get_thread_by_id( $thread_id ) );
	}

	/**
	 * Delete thread comment and its replies.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_thread( WP_REST_Request $request ) {
		global $wpdb;

		$thread_id = (int) $request['id'];
		$thread    = $this->get_feedback_row( $thread_id );

		if ( empty( $thread ) ) {
			return new WP_Error(
				'ra_visual_feedback_widget_not_found',
				esc_html__(
					'Thread not found.',
					'ra-visual-feedback-widget',
				),
				array( 'status' => 404 ),
			);
		}

		if ( ! $this->viewer_can_delete_thread( $thread ) ) {
			return $this->cannot_delete_error(
				esc_html__(
					'You cannot delete this thread because it contains replies from other users.',
					'ra-visual-feedback-widget',
				)
			);
		}

		$deleted_replies = $wpdb->delete(
			RA_Visual_Feedback_Widget_Activator::get_replies_table_name(),
			array( 'feedback_id' => $thread_id ),
			array( '%d' ),
		);

		if ( false === $deleted_replies ) {
			return new WP_Error(
				'ra_visual_feedback_widget_delete_failed',
				esc_html__(
					'Could not delete comment.',
					'ra-visual-feedback-widget',
				),
				array( 'status' => 500 ),
			);
		}

		$deleted_thread = $wpdb->delete(
			RA_Visual_Feedback_Widget_Activator::get_feedback_table_name(),
			array( 'id' => $thread_id ),
			array( '%d' ),
		);

		if ( false === $deleted_thread ) {
			return new WP_Error(
				'ra_visual_feedback_widget_delete_failed',
				esc_html__(
					'Could not delete comment.',
					'ra-visual-feedback-widget',
				),
				array( 'status' => 500 ),
			);
		}

		return rest_ensure_response(
			array(
				'id'      => $thread_id,
				'deleted' => true,
			)
		);
	}

	/**
	 * Update reply comment content.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_reply( WP_REST_Request $request ) {
		global $wpdb;

		$thread_id = (int) $request['id'];
		$reply_id  = (int) $request['reply_id'];
		$reply     = $this->get_reply_row( $reply_id );

		if ( empty( $reply ) || (int) $reply['feedback_id'] !== $thread_id ) {
			return new WP_Error(
				'ra_visual_feedback_widget_reply_not_found',
				esc_html__(
					'Reply not found.',
					'ra-visual-feedback-widget',
				),
				array( 'status' => 404 ),
			);
		}

		$content = RA_Visual_Feedback_Widget_Plugin::sanitize_comment_content(
			(string) $request->get_param( 'content' ),
		);

		if ( '' === $content ) {
			return new WP_Error(
				'ra_visual_feedback_widget_empty_content',
				esc_html__(
					'Comment content is required.',
					'ra-visual-feedback-widget',
				),
				array( 'status' => 400 ),
			);
		}

		$thread = $this->get_feedback_row( $thread_id );

		$spam_check = RA_Visual_Feedback_Widget_Spam_Guard::check_submission(
			array(
				'content'      => $content,
				'author_name'  => $reply['author_name'],
				'author_email' => $reply['author_email'],
				'page_url'     => isset( $thread['page_url'] ) ? (string) $thread['page_url'] : '',
			)
		);

		if ( is_wp_error( $spam_check ) ) {
			return $spam_check;
		}

		$updated = $wpdb->update(
			RA_Visual_Feedback_Widget_Activator::get_replies_table_name(),
			array(
				'content'    => $content,
				'updated_at' => current_time( 'mysql' ),
			),
			array( 'id' => $reply_id ),
			array( '%s', '%s' ),
			array( '%d' ),
		);

		if ( false === $updated ) {
			return new WP_Error(
				'ra_visual_feedback_widget_update_failed',
				esc_html__(
					'Could not update comment.',
					'ra-visual-feedback-widget',
				),
				array( 'status' => 500 ),
			);
		}

		return rest_ensure_response( $this->get_thread_by_id( $thread_id ) );
	}

	/**
	 * Delete reply comment and its nested replies.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_reply( WP_REST_Request $request ) {
		global $wpdb;

		$thread_id = (int) $request['id'];
		$reply_id  = (int) $request['reply_id'];
		$reply     = $this->get_reply_row( $reply_id );

		if ( empty( $reply ) || (int) $reply['feedback_id'] !== $thread_id ) {
			return new WP_Error(
				'ra_visual_feedback_widget_reply_not_found',
				esc_html__(
					'Reply not found.',
					'ra-visual-feedback-widget',
				),
				array( 'status' => 404 ),
			);
		}

		if ( ! $this->viewer_can_delete_reply( $reply ) ) {
			return $this->cannot_delete_error(
				esc_html__(
					'You cannot delete this reply because it contains nested replies from other users.',
					'ra-visual-feedback-widget',
				)
			);
		}

		$replies_table = RA_Visual_Feedback_Widget_Activator::get_replies_table_name();
		$ids_to_delete = array( $reply_id );
		$queue         = array( $reply_id );

		while ( ! empty( $queue ) ) {
			$parent_id = array_shift( $queue );
			$child_ids = $wpdb->get_col(
				$wpdb->prepare(
					'SELECT id FROM %i WHERE parent_reply_id = %d',
					$replies_table,
					$parent_id,
				)
			);

			foreach ( (array) $child_ids as $child_id ) {
				$ids_to_delete[] = (int) $child_id;
				$queue[]         = (int) $child_id;
			}
		}

		$ids_sql = implode( ',', array_map( 'intval', $ids_to_delete ) );
		$deleted = $wpdb->query(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $ids_sql only contains integers.
				"DELETE FROM %i WHERE id IN ({$ids_sql})",
				$replies_table,
			)
		);

		if ( false === $deleted ) {
			return new WP_Error(
				'ra_visual_feedback_widget_delete_failed',
				esc_html__(
					'Could not delete comment.',
					'ra-visual-feedback-widget',
				),
				array( 'status' => 500 ),
			);
		}

		return rest_ensure_response( $this->get_thread_by_id( $thread_id ) );
	}

	/**
	 * Handle file upload to WP media library.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function upload_file( WP_REST_Request $request ) {
		$files = $request->get_file_params();

		if ( empty( $files['file'] ) ) {
			return new WP_Error(
				'ra_visual_feedback_widget_upload_no_file',
				esc_html__(
					'No file provided.',
					'ra-visual-feedback-widget',
				),
				array( 'status' => 400 ),
			);
		}

		$max_size = RA_Visual_Feedback_Widget_Plugin::get_max_upload_size();

		if ( $files['file']['size'] > $max_size ) {
			return new WP_Error(
				'ra_visual_feedback_widget_upload_too_large',
				esc_html__(
					'File exceeds maximum upload size.',
					'ra-visual-feedback-widget',
				),
				array( 'status' => 400 ),
			);
		}

		$result = RA_Visual_Feedback_Widget_Plugin::handle_file_upload(
			$files['file'],
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response(
			array(
				'attachment_id'  => $result['attachment_id'],
				'attachment_url' => $result['attachment_url'],
			)
		);
	}

	/**
	 * Fetch threads by page URL.
	 *
	 * @param string $url Page URL.
	 * @return array<int, array<string, mixed>>
	 */
	protected function get_threads_by_url( $url ): array {
		global $wpdb;

		$feedback_table = RA_Visual_Feedback_Widget_Activator::get_feedback_table_name();
		$page_hash      = RA_Visual_Feedback_Widget_Plugin::get_page_hash( $url );
		$threads        = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE page_hash = %s ORDER BY created_at ASC',
				$feedback_table,
				$page_hash,
			),
			ARRAY_A,
		);

		if ( empty( $threads ) ) {
			return array();
		}

		$thread_ids = wp_list_pluck( $threads, 'id' );
		$replies    = $this->get_replies_for_threads( $thread_ids );

		$payload = array();
		foreach ( $threads as $thread ) {
			$payload[] = $this->format_thread_payload(
				$thread,
				isset( $replies[ $thread['id'] ] ) ? $replies[ $thread['id'] ] : array(),
			);
		}

		return $payload;
	}

	/**
	 * Get single thread payload.
	 *
	 * @param int $thread_id Thread ID.
	 * @return array<string, mixed>|WP_Error
	 */
	protected function get_thread_by_id( $thread_id ) {
		$thread = $this->get_feedback_row( $thread_id );

		if ( empty( $thread ) ) {
			return new WP_Error(
				'ra_visual_feedback_widget_thread_missing',
				esc_html__(
					'Thread not found.',
					'ra-visual-feedback-widget',
				),
				array( 'status' => 404 ),
			);
		}

		$replies = $this->get_replies_for_threads( array( $thread_id ) );

		return $this->format_thread_payload(
			$thread,
			isset( $replies[ $thread_id ] ) ? $replies[ $thread_id ] : array(),
		);
	}

	/**
	 * Get feedback row.
	 *
	 * @param int $thread_id Thread ID.
	 * @return array<string, mixed>|null
	 */
	protected function get_feedback_row( $thread_id ): ?array {
		global $wpdb;

		$feedback_table = RA_Visual_Feedback_Widget_Activator::get_feedback_table_name();
		$thread         = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE id = %d LIMIT 1',
				$feedback_table,
				$thread_id,
			),
			ARRAY_A,
		);

		return is_array( $thread ) ? $thread : null;
	}

	/**
	 * Get reply row.
	 *
	 * @param int $reply_id Reply ID.
	 * @return array<string, mixed>|null
	 */
	protected function get_reply_row( $reply_id ): ?array {
		global $wpdb;

		$replies_table = RA_Visual_Feedback_Widget_Activator::get_replies_table_name();
		$reply         = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE id = %d LIMIT 1',
				$replies_table,
				$reply_id,
			),
			ARRAY_A,
		);

		return is_array( $reply ) ? $reply : null;
	}

	/**
	 * Fetch replies grouped by thread.
	 *
	 * @param array<int, int|string> $thread_ids Thread IDs.
	 * @return array<int, array<int, array<string, mixed>>>
	 */
	protected function get_replies_for_threads( array $thread_ids ): array {
		global $wpdb;

		$thread_ids = array_filter( array_map( 'intval', $thread_ids ) );

		if ( empty( $thread_ids ) ) {
			return array();
		}

		$ids_sql       = implode( ',', array_map( 'intval', $thread_ids ) );
		$replies_table = RA_Visual_Feedback_Widget_Activator::get_replies_table_name();
		$rows          = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $ids_sql only contains integers.
				"SELECT * FROM %i WHERE feedback_id IN ({$ids_sql}) ORDER BY created_at ASC",
				$replies_table,
			),
			ARRAY_A,
		);
		$grouped = array();

		foreach ( $rows as $row ) {
			$thread_id = (int) $row['feedback_id'];

			if ( ! isset( $grouped[ $thread_id ] ) ) {
				$grouped[ $thread_id ] = array();
			}

			$grouped[ $thread_id ][] = $row;
		}

		return $grouped;
	}

	/**
	 * Check whether reply belongs to thread.
	 *
	 * @param int $reply_id Reply ID.
	 * @param int $thread_id Thread ID.
	 * @return bool
	 */
	protected function reply_belongs_to_thread( $reply_id, $thread_id ): bool {
		global $wpdb;

		$count = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(id) FROM %i WHERE id = %d AND feedback_id = %d',
				RA_Visual_Feedback_Widget_Activator::get_replies_table_name(),
				$reply_id,
				$thread_id,
			),
		);

		return $count > 0;
	}

	/**
	 * Build actor data from current user or guest payload.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array<string, mixed>
	 */
	protected function get_actor_data( WP_REST_Request $request ): array {
		if ( is_user_logged_in() ) {
			$current_user = wp_get_current_user();

			return array(
				'user_id' => get_current_user_id(),
				'name'    => $current_user->display_name,
				'email'   => $current_user->user_email,
			);
		}

		return array(
			'user_id' => 0,
			'name'    => sanitize_text_field(
				(string) $request->get_param( 'author_name' ),
			),
			'email'   => sanitize_email(
				(string) $request->get_param( 'author_email' ),
			),
		);
	}

	/**
	 * Format thread payload for frontend.
	 *
	 * @param array<string, mixed>             $thread Thread row.
	 * @param array<int, array<string, mixed>> $replies Flat replies.
	 * @return array<string, mixed>
	 */
	protected function format_thread_payload(
		array $thread,
		array $replies
	): array {
		$content = RA_Visual_Feedback_Widget_Plugin::sanitize_comment_content(
			$thread['content'],
		);

		return array(
			'id'            => (int) $thread['id'],
			'pageUrl'       => $thread['page_url'],
			'pageTitle'     => $thread['page_title'],
			'locale'        => $thread['locale'],
			'selector'      => $thread['selector'],
			'anchorX'       => (float) $thread['anchor_x'],
			'anchorY'       => (float) $thread['anchor_y'],
			'offsetX'       => (float) $thread['offset_x'],
			'offsetY'       => (float) $thread['offset_y'],
			'content'       => $content,
			'contentIsHtml' => RA_Visual_Feedback_Widget_Plugin::comment_content_contains_html(
				$content,
			),
			'attachmentUrl' => $thread['attachment_url'] ?? '',
			'attachmentId'  => ! empty( $thread['attachment_id'] )
				? (string) $thread['attachment_id']
				: '',
			'screenshotUri' => $thread['screenshot_uri'] ?? '',
			'status'        => $thread['status'],
			'priority'      => $thread['priority'] ?? 'normal',
			'deviceContext' => $thread['device_context'] ?? '',
			'createdAt'     => mysql_to_rfc3339( $thread['created_at'] ),
			'updatedAt'     => mysql_to_rfc3339( $thread['updated_at'] ),
			'author'        => array(
				'name'            => $thread['author_name'],
				'isAuthenticated' => ! empty( $thread['author_user_id'] ),
			),
			'canResolve'    => RA_Visual_Feedback_Widget_Plugin::viewer_can_resolve(
				$thread,
			),
			'canEdit'       => RA_Visual_Feedback_Widget_Plugin::viewer_can_manage_comment(
				$thread,
			),
			'canDelete'     => $this->viewer_can_delete_thread( $thread, $replies ),
			'canReply'      => RA_Visual_Feedback_Widget_Plugin::viewer_can_access(),
			'replies'       => $this->build_reply_tree( $replies ),
		);
	}

	/**
	 * Build nested reply tree.
	 *
	 * @param array<int, array<string, mixed>> $replies Flat replies.
	 * @return array<int, array<string, mixed>>
	 */
	protected function build_reply_tree( array $replies ): array {
		$items = array();
		$tree  = array();

		foreach ( $replies as $reply ) {
			$reply_id           = (int) $reply['id'];
			$content            = RA_Visual_Feedback_Widget_Plugin::sanitize_comment_content(
				$reply['content'],
			);
			$items[ $reply_id ] = array(
				'id'            => $reply_id,
				'feedbackId'    => (int) $reply['feedback_id'],
				'parentId'      => empty( $reply['parent_reply_id'] )
					? 0
					: (int) $reply['parent_reply_id'],
				'content'       => $content,
				'contentIsHtml' => RA_Visual_Feedback_Widget_Plugin::comment_content_contains_html(
					$content,
				),
				'attachmentUrl' => $reply['attachment_url'] ?? '',
				'attachmentId'  => ! empty( $reply['attachment_id'] )
					? (string) $reply['attachment_id']
					: '',
				'screenshotUri' => $reply['screenshot_uri'] ?? '',
				'createdAt'     => mysql_to_rfc3339( $reply['created_at'] ),
				'updatedAt'     => mysql_to_rfc3339( $reply['updated_at'] ),
				'author'        => array(
					'name'            => $reply['author_name'],
					'isAuthenticated' => ! empty( $reply['author_user_id'] ),
				),
				'canEdit'       => RA_Visual_Feedback_Widget_Plugin::viewer_can_manage_comment(
					$reply,
				),
				'canDelete'     => $this->viewer_can_delete_reply( $reply, $replies ),
				'children'      => array(),
			);
		}

		foreach ( $items as $reply_id => $item ) {
			$parent_id = $item['parentId'];

			if ( $parent_id > 0 && isset( $items[ $parent_id ] ) ) {
				$items[ $parent_id ]['children'][] = &$items[ $reply_id ];
			} else {
				$tree[] = &$items[ $reply_id ];
			}
		}

		return $tree;
	}

	/**
	 * GET /clickup/workspaces
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function clickup_workspaces( WP_REST_Request $request ) {
		$token = $this->get_clickup_token( $request );

		if ( is_wp_error( $token ) ) {
			return $token;
		}

		$result = RA_Visual_Feedback_Widget_ClickUp::get_workspaces( $token );

		if ( is_wp_error( $result ) ) {
			return new WP_Error(
				'clickup_api_error',
				$result->get_error_message(),
				array( 'status' => 502 ),
			);
		}

		return rest_ensure_response( $result );
	}

	/**
	 * GET /clickup/spaces
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function clickup_spaces( WP_REST_Request $request ) {
		$token = $this->get_clickup_token( $request );

		if ( is_wp_error( $token ) ) {
			return $token;
		}

		$workspace_id = sanitize_text_field(
			(string) $request->get_param( 'workspace_id' ),
		);

		$result = RA_Visual_Feedback_Widget_ClickUp::get_spaces(
			$token,
			$workspace_id,
		);

		if ( is_wp_error( $result ) ) {
			return new WP_Error(
				'clickup_api_error',
				$result->get_error_message(),
				array( 'status' => 502 ),
			);
		}

		return rest_ensure_response( $result );
	}

	/**
	 * GET /clickup/folders
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function clickup_folders( WP_REST_Request $request ) {
		$token = $this->get_clickup_token( $request );

		if ( is_wp_error( $token ) ) {
			return $token;
		}

		$space_id = sanitize_text_field(
			(string) $request->get_param( 'space_id' ),
		);

		$result = RA_Visual_Feedback_Widget_ClickUp::get_folders(
			$token,
			$space_id,
		);

		if ( is_wp_error( $result ) ) {
			return new WP_Error(
				'clickup_api_error',
				$result->get_error_message(),
				array( 'status' => 502 ),
			);
		}

		return rest_ensure_response( $result );
	}

	/**
	 * GET /clickup/lists
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function clickup_lists( WP_REST_Request $request ) {
		$token = $this->get_clickup_token( $request );

		if ( is_wp_error( $token ) ) {
			return $token;
		}

		$folder_id = sanitize_text_field(
			(string) $request->get_param( 'folder_id' ),
		);

		$result = RA_Visual_Feedback_Widget_ClickUp::get_lists(
			$token,
			$folder_id,
		);

		if ( is_wp_error( $result ) ) {
			return new WP_Error(
				'clickup_api_error',
				$result->get_error_message(),
				array( 'status' => 502 ),
			);
		}

		return rest_ensure_response( $result );
	}

	/**
	 * GET /clickup/folderless-lists
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function clickup_folderless_lists( WP_REST_Request $request ) {
		$token = $this->get_clickup_token( $request );

		if ( is_wp_error( $token ) ) {
			return $token;
		}

		$space_id = sanitize_text_field(
			(string) $request->get_param( 'space_id' ),
		);

		$result = RA_Visual_Feedback_Widget_ClickUp::get_folderless_lists(
			$token,
			$space_id,
		);

		if ( is_wp_error( $result ) ) {
			return new WP_Error(
				'clickup_api_error',
				$result->get_error_message(),
				array( 'status' => 502 ),
			);
		}

		return rest_ensure_response( $result );
	}

	/**
	 * Extract ClickUp token from request or saved settings.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return string|WP_Error
	 */
	protected function get_clickup_token( WP_REST_Request $request ) {
		$settings    = RA_Visual_Feedback_Widget_Plugin::get_settings();
		$saved_token = isset( $settings['clickup_token'] )
			? $settings['clickup_token']
			: '';

		$token_param = $request->get_param( 'token' );
		$token       =
			is_string( $token_param ) && '' !== $token_param
				? sanitize_text_field( $token_param )
				: $saved_token;

		if ( empty( $token ) ) {
			return new WP_Error(
				'clickup_no_token',
				esc_html__(
					'ClickUp token not configured.',
					'ra-visual-feedback-widget',
				),
				array( 'status' => 400 ),
			);
		}

		return $token;
	}

	/**
	 * Push feedback data to ClickUp task.
	 *
	 * @param array<string, mixed> $feedback_data Feedback data.
	 * @return array<string, mixed>|WP_Error|null
	 */
	public static function push_feedback_to_clickup( array $feedback_data ) {
		$settings = RA_Visual_Feedback_Widget_Plugin::get_settings();
		$token    = isset( $settings['clickup_token'] )
			? $settings['clickup_token']
			: '';
		$list_id  = isset( $settings['clickup_list_id'] )
			? $settings['clickup_list_id']
			: '';

		if ( empty( $token ) || empty( $list_id ) ) {
			return null;
		}

		$page_title = ! empty( $feedback_data['page_title'] )
			? $feedback_data['page_title']
			: $feedback_data['page_url'];

		$name = sprintf(
			'[%s] %s',
			$page_title,
			wp_trim_words(
				wp_strip_all_tags( $feedback_data['content'] ),
				10,
				'…',
			),
		);

		$browser = isset( $_SERVER['HTTP_USER_AGENT'] )
			? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) )
			: '';

		$description = sprintf(
			"**Author:** %s\n**Page:** %s\n**URL:** %s\n**Selector:** %s\n**Browser:** %s\n\n---\n\n%s",
			$feedback_data['author_name'],
			$page_title,
			$feedback_data['page_url'],
			isset( $feedback_data['selector'] ) ? $feedback_data['selector'] : '',
			$browser,
			$feedback_data['content'],
		);

		$result = RA_Visual_Feedback_Widget_ClickUp::create_task(
			$token,
			$list_id,
			array(
				'name'        => $name,
				'description' => $description,
			),
		);

		if (
			! is_wp_error( $result ) &&
			isset( $result['id'] ) &&
			! empty( $feedback_data['thread_id'] )
		) {
			global $wpdb;

			$wpdb->update(
				RA_Visual_Feedback_Widget_Activator::get_feedback_table_name(),
				array( 'clickup_task_id' => $result['id'] ),
				array( 'id' => $feedback_data['thread_id'] ),
				array( '%s' ),
				array( '%d' ),
			);
		}

		return $result;
	}
}
