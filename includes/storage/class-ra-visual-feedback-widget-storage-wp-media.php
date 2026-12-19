<?php
/**
 * WordPress media library storage provider.
 *
 * @package RAVisualFeedbackWidget
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

require_once __DIR__ . '/interface-ra-visual-feedback-widget-storage-provider.php';
require_once __DIR__ . '/../class-ra-visual-feedback-widget-plugin.php';

/**
 * Default provider using WP media library.
 */
class RA_Visual_Feedback_Widget_Storage_WP_Media implements RA_Visual_Feedback_Widget_Storage_Provider {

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
	 * Upload file to media library.
	 *
	 * @param array $file_data Single file from $_FILES.
	 * @return array{attachment_id: int, attachment_url: string}|WP_Error
	 */
	public function upload( array $file_data ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';

		$movefile = wp_handle_sideload(
			$file_data,
			array(
				'test_form' => false,
				'mimes'     => RA_Visual_Feedback_Widget_Plugin::get_allowed_mime_types(),
			)
		);

		if ( isset( $movefile['error'] ) ) {
			return new WP_Error(
				'ra_visual_feedback_widget_upload_failed',
				$movefile['error'],
				array( 'status' => 400 ),
			);
		}

		$filepath = $movefile['file'];
		$filename = $movefile['url'];
		$filetype = $movefile['type'];

		$attachment = array(
			'guid'           => $filename,
			'post_mime_type' => $filetype,
			'post_title'     => sanitize_file_name(
				pathinfo( $filepath, PATHINFO_FILENAME ),
			),
			'post_content'   => '',
			'post_status'    => 'inherit',
		);

		$attachment_id = wp_insert_attachment( $attachment, $filepath );
		$attach_data   = wp_generate_attachment_metadata( $attachment_id, $filepath );
		wp_update_attachment_metadata( $attachment_id, $attach_data );

		return array(
			'attachment_id'  => $attachment_id,
			'attachment_url' => wp_get_attachment_url( $attachment_id ),
		);
	}

	/**
	 * Get attachment URL.
	 *
	 * @param int|string $identifier Attachment ID.
	 * @return string
	 */
	public function get_url( $identifier ): string {
		$url = wp_get_attachment_url( (int) $identifier );

		return is_string( $url ) ? $url : '';
	}

	/**
	 * Delete attachment.
	 *
	 * @param int|string $identifier Attachment ID.
	 * @return bool|WP_Error
	 */
	public function delete( $identifier ) {
		$result = wp_delete_attachment( (int) $identifier, true );

		return false !== $result;
	}

	/**
	 * Provider label.
	 *
	 * @return string
	 */
	public function get_label(): string {
		return esc_html__(
			'WordPress Media Library',
			'ra-visual-feedback-widget',
		);
	}

	/**
	 * Always configured.
	 *
	 * @return bool
	 */
	public function is_configured(): bool {
		return true;
	}
}
