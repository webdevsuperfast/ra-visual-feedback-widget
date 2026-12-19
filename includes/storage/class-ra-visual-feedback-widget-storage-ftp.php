<?php
/**
 * FTP storage provider.
 *
 * @package RAVisualFeedbackWidget
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

require_once __DIR__ . '/interface-ra-visual-feedback-widget-storage-provider.php';
require_once __DIR__ . '/../class-ra-visual-feedback-widget-plugin.php';

/**
 * FTP storage provider.
 */
class RA_Visual_Feedback_Widget_Storage_FTP implements RA_Visual_Feedback_Widget_Storage_Provider {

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
	 * Upload file via FTP.
	 *
	 * @param array $file_data Single file from $_FILES.
	 * @return array{attachment_id: string, attachment_url: string}|WP_Error
	 */
	public function upload( array $file_data ) {
		if ( ! $this->is_configured() ) {
			return new WP_Error(
				'ra_visual_feedback_widget_ftp_not_configured',
				esc_html__(
					'FTP storage is not configured.',
					'ra-visual-feedback-widget',
				),
				array( 'status' => 500 ),
			);
		}

		$connection = $this->connect();

		if ( is_wp_error( $connection ) ) {
			return $connection;
		}

		$remote_dir  = trailingslashit( $this->settings['path'] );
		$remote_name = $this->build_remote_name( $file_data['name'] );
		$remote_path = $remote_dir . $remote_name;

		if ( ! empty( $this->settings['passive'] ) ) {
			ftp_pasv( $connection, true );
		}

		if ( ! empty( $remote_dir ) && ! @ftp_chdir( $connection, $remote_dir ) ) {
			$this->mkdir_recursive( $connection, $remote_dir );
			ftp_chdir( $connection, $remote_dir );
		}

		$uploaded = ftp_put(
			$connection,
			$remote_name,
			$file_data['tmp_name'],
			FTP_BINARY,
		);

		ftp_close( $connection );

		if ( ! $uploaded ) {
			return new WP_Error(
				'ra_visual_feedback_widget_ftp_upload_failed',
				esc_html__(
					'FTP upload failed.',
					'ra-visual-feedback-widget',
				),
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
		$connection = $this->connect();

		if ( is_wp_error( $connection ) ) {
			return $connection;
		}

		$result = ftp_delete( $connection, (string) $identifier );
		ftp_close( $connection );

		return $result;
	}

	/**
	 * Provider label.
	 *
	 * @return string
	 */
	public function get_label(): string {
		return esc_html__( 'FTP', 'ra-visual-feedback-widget' );
	}

	/**
	 * Check required settings.
	 *
	 * @return bool
	 */
	public function is_configured(): bool {
		return ! empty( $this->settings['host'] ) &&
			! empty( $this->settings['username'] ) &&
			! empty( $this->settings['base_url'] );
	}

	/**
	 * Connect to FTP server.
	 *
	 * @return resource|WP_Error
	 */
	protected function connect() {
		$host = $this->settings['host'];
		$port = (int) ( ! empty( $this->settings['port'] ) ? $this->settings['port'] : 21 );
		$ssl  = ! empty( $this->settings['ssl'] );

		if ( $ssl && function_exists( 'ftp_ssl_connect' ) ) {
			$connection = @ftp_ssl_connect( $host, $port, 30 );
		} else {
			$connection = @ftp_connect( $host, $port, 30 );
		}

		if ( ! $connection ) {
			return new WP_Error(
				'ra_visual_feedback_widget_ftp_connect_failed',
				esc_html__(
					'Could not connect to FTP server.',
					'ra-visual-feedback-widget',
				),
				array( 'status' => 500 ),
			);
		}

		$login = @ftp_login(
			$connection,
			$this->settings['username'],
			$this->settings['password'],
		);

		if ( ! $login ) {
			ftp_close( $connection );

			return new WP_Error(
				'ra_visual_feedback_widget_ftp_login_failed',
				esc_html__(
					'FTP login failed.',
					'ra-visual-feedback-widget',
				),
				array( 'status' => 500 ),
			);
		}

		return $connection;
	}

	/**
	 * Build unique remote filename.
	 *
	 * @param string $filename Original filename.
	 * @return string
	 */
	protected function build_remote_name( string $filename ): string {
		$safe   = sanitize_file_name( $filename );
		$unique = wp_unique_id( 'feedback_' );

		return $unique . '_' . $safe;
	}

	/**
	 * Recursively create remote directories.
	 *
	 * @param resource $connection FTP connection.
	 * @param string   $path Remote path.
	 * @return void
	 */
	protected function mkdir_recursive( $connection, string $path ): void {
		$parts   = explode( '/', trim( $path, '/' ) );
		$current = '';

		foreach ( $parts as $part ) {
			if ( '' === $part ) {
				continue;
			}

			$current .= '/' . $part;

			if ( ! @ftp_chdir( $connection, $current ) ) {
				@ftp_mkdir( $connection, $current );
			}
		}
	}
}
