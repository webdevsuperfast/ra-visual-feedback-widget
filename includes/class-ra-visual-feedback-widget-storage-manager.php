<?php
/**
 * Storage manager for attachment providers.
 *
 * @package RAVisualFeedbackWidget
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

require_once __DIR__ . '/class-ra-visual-feedback-widget-plugin.php';
require_once __DIR__ . '/storage/interface-ra-visual-feedback-widget-storage-provider.php';
require_once __DIR__ . '/storage/class-ra-visual-feedback-widget-storage-wp-media.php';
require_once __DIR__ . '/storage/class-ra-visual-feedback-widget-storage-s3.php';
require_once __DIR__ . '/storage/class-ra-visual-feedback-widget-storage-ftp.php';
require_once __DIR__ . '/storage/class-ra-visual-feedback-widget-storage-webdav.php';

/**
 * Manages attachment storage providers.
 */
class RA_Visual_Feedback_Widget_Storage_Manager {

	/**
	 * Registered provider classes.
	 *
	 * @var array<string, class-string<RA_Visual_Feedback_Widget_Storage_Provider>>
	 */
	protected static $providers = array(
		'wp_media_library' => 'RA_Visual_Feedback_Widget_Storage_WP_Media',
		's3'               => 'RA_Visual_Feedback_Widget_Storage_S3',
		'ftp'              => 'RA_Visual_Feedback_Widget_Storage_FTP',
		'webdav'           => 'RA_Visual_Feedback_Widget_Storage_WebDAV',
	);

	/**
	 * Get active provider instance.
	 *
	 * @return RA_Visual_Feedback_Widget_Storage_Provider
	 */
	public static function get_provider(): RA_Visual_Feedback_Widget_Storage_Provider {
		$settings     = RA_Visual_Feedback_Widget_Plugin::get_settings();
		$provider_key = isset( $settings['storage_provider'] )
			? (string) $settings['storage_provider']
			: 'wp_media_library';
		$providers    = self::get_providers();

		if ( ! isset( $providers[ $provider_key ] ) ) {
			$provider_key = 'wp_media_library';
		}

		$class             = $providers[ $provider_key ];
		$provider_settings = self::get_provider_settings( $provider_key );

		return new $class( $provider_settings );
	}

	/**
	 * Get list of available providers.
	 *
	 * @return array<string, class-string<RA_Visual_Feedback_Widget_Storage_Provider>>
	 */
	public static function get_providers(): array {
		return (array) apply_filters(
			'ra_visual_feedback_widget_storage_providers',
			self::$providers,
		);
	}

	/**
	 * Get provider settings from options.
	 *
	 * @param string $provider_key Provider key.
	 * @return array<string, mixed>
	 */
	public static function get_provider_settings( string $provider_key ): array {
		$settings = RA_Visual_Feedback_Widget_Plugin::get_settings();
		$defaults = self::get_provider_defaults( $provider_key );
		$stored   = isset( $settings['storage_providers'][ $provider_key ] )
			? (array) $settings['storage_providers'][ $provider_key ]
			: array();

		return wp_parse_args( $stored, $defaults );
	}

	/**
	 * Default settings for each provider.
	 *
	 * @param string $provider_key Provider key.
	 * @return array<string, mixed>
	 */
	protected static function get_provider_defaults( string $provider_key ): array {
		$defaults = array(
			'wp_media_library' => array(),
			's3'               => array(
				'access_key'     => '',
				'secret_key'     => '',
				'bucket'         => '',
				'region'         => 'us-east-1',
				'endpoint'       => '',
				'use_path_style' => 0,
			),
			'ftp'              => array(
				'host'     => '',
				'port'     => 21,
				'username' => '',
				'password' => '',
				'path'     => 'ra-visual-feedback',
				'base_url' => '',
				'passive'  => 1,
				'ssl'      => 0,
			),
			'webdav'           => array(
				'url'      => '',
				'username' => '',
				'password' => '',
				'path'     => 'ra-visual-feedback',
				'base_url' => '',
			),
		);

		return $defaults[ $provider_key ] ?? array();
	}

	/**
	 * Upload a file using active provider.
	 *
	 * @param array $file_data Single file from $_FILES.
	 * @return array{attachment_id: int|string, attachment_url: string}|WP_Error
	 */
	public static function upload( array $file_data ) {
		return self::get_provider()->upload( $file_data );
	}

	/**
	 * Get provider labels.
	 *
	 * @return array<string, string>
	 */
	public static function get_provider_labels(): array {
		$labels   = array();
		$settings = RA_Visual_Feedback_Widget_Plugin::get_settings();

		foreach ( self::get_providers() as $key => $class ) {
			$instance       = new $class( self::get_provider_settings( $key ) );
			$labels[ $key ] = $instance->get_label();
		}

		return $labels;
	}
}
