<?php
/**
 * WebDAV storage provider.
 *
 * @package RAVisualFeedbackWidget
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

require_once __DIR__ . '/interface-ra-visual-feedback-widget-storage-provider.php';
require_once __DIR__ . '/../class-ra-visual-feedback-widget-plugin.php';

/**
 * WebDAV storage provider.
 */
class RA_Visual_Feedback_Widget_Storage_WebDAV implements RA_Visual_Feedback_Widget_Storage_Provider {

	/**
	 * Provider settings.
	 *
	 * @var array<string, mixed>
	 */
	protected $settings;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $settings Provider settings.
	 */
	public function __construct( array $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Upload file via WebDAV.
	 *
	 * @param array $file_data Single file from $_FILES.
	 * @return array{attachment_id: string, attachment_url: string}|WP_Error
	 */
	public function upload( array $file_data ) {
		if ( ! $this->is_configured() ) {
			return new WP_Error(
				'ra_visual_feedback_widget_webdav_not_configured',
				esc_html__(
					'WebDAV storage is not configured.',
					'ra-visual-feedback-widget',
				),
				array( 'status' => 500 ),
			);
		}

		$remote_path = $this->build_remote_path( $file_data['name'] );
		$upload_url  = trailingslashit( $this->settings['url'] ) . $remote_path;
		$body        = file_get_contents( $file_data['tmp_name'] );

		if ( false === $body ) {
			return new WP_Error(
				'ra_visual_feedback_widget_webdav_read_failed',
				esc_html__(
					'Could not read file for upload.',
					'ra-visual-feedback-widget',
				),
				array( 'status' => 500 ),
			);
		}

		$response = $this->request( 'PUT', $upload_url, $body, $file_data['type'] );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$status = (int) $response['status'];

		if ( $status < 200 || $status >= 300 ) {
			return new WP_Error(
				'ra_visual_feedback_widget_webdav_upload_failed',
				esc_html__(
					'WebDAV upload failed.',
					'ra-visual-feedback-widget',
				) .
					' (' .
					$status .
					')',
				array( 'status' => 500 ),
			);
		}

		$url = trailingslashit( $this->settings['base_url'] ) . $remote_path;

		return array(
			'attachment_id'  => $remote_path,
			'attachment_url' => $url,
		);
	}

	/**
	 * Get public URL.
	 *
	 * @param int|string $identifier Remote path.
	 * @return string
	 */
	public function get_url( $identifier ): string {
		return trailingslashit( $this->settings['base_url'] ) . (string) $identifier;
	}

	/**
	 * Delete remote file.
	 *
	 * @param int|string $identifier Remote path.
	 * @return bool|WP_Error
	 */
	public function delete( $identifier ) {
		$url      = trailingslashit( $this->settings['url'] ) . (string) $identifier;
		$response = $this->request( 'DELETE', $url, '', '' );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$status = (int) $response['status'];

		return $status >= 200 && $status < 300;
	}

	/**
	 * Provider label.
	 *
	 * @return string
	 */
	public function get_label(): string {
		return esc_html__( 'WebDAV', 'ra-visual-feedback-widget' );
	}

	/**
	 * Check required settings.
	 *
	 * @return bool
	 */
	public function is_configured(): bool {
		return ! empty( $this->settings['url'] ) &&
			! empty( $this->settings['base_url'] );
	}

	/**
	 * Build unique remote path.
	 *
	 * @param string $filename Original filename.
	 * @return string
	 */
	protected function build_remote_path( string $filename ): string {
		$dir    = trailingslashit( $this->settings['path'] );
		$safe   = sanitize_file_name( $filename );
		$unique = wp_unique_id( 'feedback_' );

		return $dir . $unique . '_' . $safe;
	}

	/**
	 * Execute WebDAV request.
	 *
	 * @param string $method HTTP method.
	 * @param string $url Request URL.
	 * @param string $body Request body.
	 * @param string $content_type Content type.
	 * @return array{status: int, body: string}|WP_Error
	 */
	protected function request(
		string $method,
		string $url,
		string $body,
		string $content_type,
	) {
		$headers = array();

		if ( '' !== $content_type ) {
			$headers['Content-Type'] = $content_type;
		}

		if ( ! empty( $this->settings['username'] ) ) {
			$password = ! empty( $this->settings['password'] ) ? $this->settings['password'] : '';

			$headers['Authorization'] =
				'Basic ' .
				base64_encode(
					$this->settings['username'] .
					':' .
					$password
				);
		}

		$args = array(
			'method'      => $method,
			'timeout'     => 60,
			'redirection' => 5,
			'headers'     => $headers,
		);

		if ( '' !== $body ) {
			$args['body'] = $body;
		}

		$response = wp_remote_request( $url, $args );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		return array(
			'status' => (int) wp_remote_retrieve_response_code( $response ),
			'body'   => wp_remote_retrieve_body( $response ),
		);
	}
}
