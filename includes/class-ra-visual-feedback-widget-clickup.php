<?php
/**
 * ClickUp API client for feedback task integration.
 *
 * @package RA_Visual_Feedback_Widget
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

/**
 * Thin wrapper around the ClickUp REST API.
 */
class RA_Visual_Feedback_Widget_ClickUp {

	const API_BASE = 'https://api.clickup.com/api/v2';

	/**
	 * List workspaces available to a token.
	 *
	 * @param string $token ClickUp API token.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function get_workspaces( $token ) {
		return self::request( '/team', $token );
	}

	/**
	 * List spaces in a workspace.
	 *
	 * @param string $token        ClickUp API token.
	 * @param string $workspace_id Workspace ID.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function get_spaces( $token, $workspace_id ) {
		return self::request( "/team/{$workspace_id}/space", $token );
	}

	/**
	 * List folders in a space.
	 *
	 * @param string $token    ClickUp API token.
	 * @param string $space_id Space ID.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function get_folders( $token, $space_id ) {
		return self::request( "/space/{$space_id}/folder", $token );
	}

	/**
	 * List lists in a folder.
	 *
	 * @param string $token     ClickUp API token.
	 * @param string $folder_id Folder ID.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function get_lists( $token, $folder_id ) {
		return self::request( "/folder/{$folder_id}/list", $token );
	}

	/**
	 * List folderless lists in a space.
	 *
	 * @param string $token    ClickUp API token.
	 * @param string $space_id Space ID.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function get_folderless_lists( $token, $space_id ) {
		return self::request( "/space/{$space_id}/list", $token );
	}

	/**
	 * Fetch a single list.
	 *
	 * @param string $token   ClickUp API token.
	 * @param string $list_id List ID.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function get_list( $token, $list_id ) {
		return self::request( "/list/{$list_id}", $token );
	}

	/**
	 * Resolve the closed-type status name configured on a list, since
	 * ClickUp status names are custom per list (not a fixed "complete" value).
	 *
	 * @param string $token   ClickUp API token.
	 * @param string $list_id List ID.
	 * @return string|WP_Error Status name, or WP_Error if it can't be determined.
	 */
	public static function get_closed_status_name( $token, $list_id ) {
		$list = self::get_list( $token, $list_id );

		if ( is_wp_error( $list ) ) {
			return $list;
		}

		if ( empty( $list['statuses'] ) || ! is_array( $list['statuses'] ) ) {
			return new WP_Error(
				'clickup_no_statuses',
				'ClickUp list has no statuses configured.',
			);
		}

		foreach ( $list['statuses'] as $status ) {
			if ( isset( $status['type'] ) && 'closed' === $status['type'] ) {
				return $status['status'];
			}
		}

		$last_status = end( $list['statuses'] );

		if ( ! empty( $last_status['status'] ) ) {
			return $last_status['status'];
		}

		return new WP_Error(
			'clickup_no_closed_status',
			'ClickUp list has no closed status.',
		);
	}

	/**
	 * Check whether a token can access any workspace.
	 *
	 * @param string $token ClickUp API token.
	 * @return bool
	 */
	public static function validate_token( $token ) {
		$response = self::get_workspaces( $token );
		return ! is_wp_error( $response ) && isset( $response['teams'] );
	}

	/**
	 * Create a ClickUp task.
	 *
	 * @param string               $token   ClickUp API token.
	 * @param string               $list_id List ID.
	 * @param array<string, mixed> $data    Task data.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function create_task( $token, $list_id, $data ) {
		$url = self::API_BASE . "/list/{$list_id}/task";

		$body = array(
			'name'        => $data['name'],
			'description' => $data['description'],
		);

		if ( ! empty( $data['assignees'] ) ) {
			$body['assignees'] = $data['assignees'];
		}

		$response = wp_remote_post(
			$url,
			array(
				'headers' => array(
					'Authorization' => $token,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode( $body ),
				'timeout' => 15,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );

		if ( $code < 200 || $code >= 300 ) {
			$error_msg = isset( $data['err'] )
				? $data['err']
				: ( isset( $data['error'] ) ? $data['error'] : 'Unknown error' );

			return new WP_Error(
				'clickup_api_error',
				sprintf(
					'ClickUp API error (HTTP %d): %s',
					$code,
					$error_msg,
				),
			);
		}

		return $data;
	}

	/**
	 * Add a comment to a ClickUp task.
	 *
	 * @param string $token        ClickUp API token.
	 * @param string $task_id      Task ID.
	 * @param string $comment_text Comment body.
	 * @param bool   $notify_all   Whether to notify all assignees.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function create_task_comment( $token, $task_id, $comment_text, $notify_all = true ) {
		$url = self::API_BASE . "/task/{$task_id}/comment";

		$response = wp_remote_post(
			$url,
			array(
				'headers' => array(
					'Authorization' => $token,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'comment_text' => $comment_text,
						'notify_all'   => $notify_all,
					)
				),
				'timeout' => 15,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );

		if ( $code < 200 || $code >= 300 ) {
			$error_msg = isset( $data['err'] )
				? $data['err']
				: ( isset( $data['error'] ) ? $data['error'] : 'Unknown error' );

			return new WP_Error(
				'clickup_api_error',
				sprintf( 'ClickUp API error (HTTP %d): %s', $code, $error_msg ),
			);
		}

		return $data;
	}

	/**
	 * Update a ClickUp task.
	 *
	 * @param string               $token   ClickUp API token.
	 * @param string               $task_id Task ID.
	 * @param array<string, mixed> $data    Task data.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function update_task( $token, $task_id, $data ) {
		$url = self::API_BASE . "/task/{$task_id}";

		$response = wp_remote_post(
			$url,
			array(
				'method'  => 'PUT',
				'headers' => array(
					'Authorization' => $token,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode( $data ),
				'timeout' => 15,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );

		if ( $code < 200 || $code >= 300 ) {
			$error_msg = isset( $data['err'] )
				? $data['err']
				: ( isset( $data['error'] ) ? $data['error'] : 'Unknown error' );

			return new WP_Error(
				'clickup_api_error',
				sprintf( 'ClickUp API error (HTTP %d): %s', $code, $error_msg ),
			);
		}

		return $data;
	}

	/**
	 * Perform a GET request against the ClickUp API.
	 *
	 * @param string $endpoint API endpoint path.
	 * @param string $token    ClickUp API token.
	 * @return array<string, mixed>|WP_Error
	 */
	protected static function request( $endpoint, $token ) {
		$url = self::API_BASE . $endpoint;

		$response = wp_remote_get(
			$url,
			array(
				'headers' => array(
					'Authorization' => $token,
				),
				'timeout' => 15,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );

		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error(
				'clickup_api_error',
				sprintf(
					'ClickUp API error (HTTP %d): %s',
					$code,
					isset( $data['err'] ) ? $data['err'] : 'Unknown error',
				),
			);
		}

		return $data;
	}
}
