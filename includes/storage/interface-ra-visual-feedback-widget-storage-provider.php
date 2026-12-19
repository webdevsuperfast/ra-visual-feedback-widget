<?php
/**
 * Storage provider interface.
 *
 * @package RAVisualFeedbackWidget
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

/**
 * Contract for attachment storage backends.
 */
interface RA_Visual_Feedback_Widget_Storage_Provider {

	/**
	 * Upload a file.
	 *
	 * @param array $file_data Single element from $_FILES.
	 * @return array{attachment_id: int|string, attachment_url: string}|WP_Error
	 */
	public function upload( array $file_data );

	/**
	 * Get public URL for an identifier.
	 *
	 * @param int|string $identifier Provider-specific identifier.
	 * @return string
	 */
	public function get_url( $identifier ): string;

	/**
	 * Delete a stored file.
	 *
	 * @param int|string $identifier Provider-specific identifier.
	 * @return bool|WP_Error
	 */
	public function delete( $identifier );

	/**
	 * Human-readable provider name.
	 *
	 * @return string
	 */
	public function get_label(): string;

	/**
	 * Whether the provider is configured and ready.
	 *
	 * @return bool
	 */
	public function is_configured(): bool;
}
