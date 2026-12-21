<?php
/**
 * Amazon S3 and S3-compatible storage provider.
 *
 * @package RAVisualFeedbackWidget
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

require_once __DIR__ . '/interface-ra-visual-feedback-widget-storage-provider.php';
require_once __DIR__ . '/../class-ra-visual-feedback-widget-plugin.php';

/**
 * S3/S3-compatible storage provider.
 */
class RA_Visual_Feedback_Widget_Storage_S3 implements RA_Visual_Feedback_Widget_Storage_Provider {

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
	 * Upload file to S3.
	 *
	 * @param array $file_data Single file from $_FILES.
	 * @return array{attachment_id: string, attachment_url: string}|WP_Error
	 */
	public function upload( array $file_data ) {
		if ( ! $this->is_configured() ) {
			return new WP_Error(
				'ra_visual_feedback_widget_s3_not_configured',
				esc_html__(
					'S3 storage is not configured.',
					'ra-visual-feedback-widget',
				),
				array( 'status' => 500 ),
			);
		}

		$key  = $this->build_key( $file_data['name'] );
		$url  = $this->build_object_url( $key );
		$body = file_get_contents( $file_data['tmp_name'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading local uploaded temp file, not a remote URL.

		if ( false === $body ) {
			return new WP_Error(
				'ra_visual_feedback_widget_s3_read_failed',
				esc_html__(
					'Could not read file for upload.',
					'ra-visual-feedback-widget',
				),
				array( 'status' => 500 ),
			);
		}

		$headers  = $this->sign_request( 'PUT', $url, $body, $file_data['type'] );
		$response = wp_remote_request(
			$url,
			array(
				'method'  => 'PUT',
				'headers' => $headers,
				'body'    => $body,
				'timeout' => 60,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$status = wp_remote_retrieve_response_code( $response );

		if ( $status < 200 || $status >= 300 ) {
			return new WP_Error(
				'ra_visual_feedback_widget_s3_upload_failed',
				esc_html__(
					'S3 upload failed.',
					'ra-visual-feedback-widget',
				) .
					' (' .
					$status .
					')',
				array( 'status' => 500 ),
			);
		}

		return array(
			'attachment_id'  => $key,
			'attachment_url' => $url,
		);
	}

	/**
	 * Get object URL.
	 *
	 * @param int|string $identifier Object key.
	 * @return string
	 */
	public function get_url( $identifier ): string {
		return $this->build_object_url( (string) $identifier );
	}

	/**
	 * Delete object.
	 *
	 * @param int|string $identifier Object key.
	 * @return bool|WP_Error
	 */
	public function delete( $identifier ) {
		$url      = $this->build_object_url( (string) $identifier );
		$headers  = $this->sign_request( 'DELETE', $url, '', '' );
		$response = wp_remote_request(
			$url,
			array(
				'method'  => 'DELETE',
				'headers' => $headers,
				'timeout' => 30,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$status = wp_remote_retrieve_response_code( $response );

		return $status >= 200 && $status < 300;
	}

	/**
	 * Provider label.
	 *
	 * @return string
	 */
	public function get_label(): string {
		return $this->settings['endpoint']
			? esc_html__( 'S3-Compatible', 'ra-visual-feedback-widget' )
			: esc_html__( 'Amazon S3', 'ra-visual-feedback-widget' );
	}

	/**
	 * Check required settings.
	 *
	 * @return bool
	 */
	public function is_configured(): bool {
		return ! empty( $this->settings['access_key'] ) &&
			! empty( $this->settings['secret_key'] ) &&
			! empty( $this->settings['bucket'] );
	}

	/**
	 * Build object URL.
	 *
	 * @param string $key Object key.
	 * @return string
	 */
	protected function build_object_url( string $key ): string {
		$bucket         = $this->settings['bucket'];
		$endpoint       = $this->settings['endpoint']
			? rtrim( $this->settings['endpoint'], '/' )
			: '';
		$region         = ! empty( $this->settings['region'] ) ? $this->settings['region'] : 'us-east-1';
		$use_path_style = ! empty( $this->settings['use_path_style'] );

		$encoded_key = implode(
			'/',
			array_map( 'rawurlencode', explode( '/', $key ) ),
		);

		if ( $endpoint ) {
			if ( $use_path_style ) {
				return "{$endpoint}/{$bucket}/{$encoded_key}";
			}

			return "{$endpoint}/{$encoded_key}";
		}

		if ( $use_path_style ) {
			// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- User-configured S3 bucket host, not offloaded plugin assets.
			return "https://s3.{$region}.amazonaws.com/{$bucket}/{$encoded_key}";
		}

		// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- User-configured S3 bucket host, not offloaded plugin assets.
		return "https://{$bucket}.s3.{$region}.amazonaws.com/{$encoded_key}";
	}

	/**
	 * Build a unique object key.
	 *
	 * @param string $filename Original filename.
	 * @return string
	 */
	protected function build_key( string $filename ): string {
		$prefix = 'ra-visual-feedback/' . gmdate( 'Y/m' ) . '/';
		$safe   = sanitize_file_name( $filename );
		$unique = wp_unique_id( 'feedback_' );

		return $prefix . $unique . '_' . $safe;
	}

	/**
	 * Sign request with AWS Signature Version 4.
	 *
	 * @param string $method HTTP method.
	 * @param string $url Request URL.
	 * @param string $body Request body.
	 * @param string $content_type Content type.
	 * @return array<string, string>
	 */
	protected function sign_request(
		string $method,
		string $url,
		string $body,
		string $content_type,
	): array {
		$access_key = $this->settings['access_key'];
		$secret_key = $this->settings['secret_key'];
		$region     = ! empty( $this->settings['region'] ) ? $this->settings['region'] : 'us-east-1';
		$service    = 's3';
		$now        = gmdate( 'Ymd\THis\Z' );
		$date       = gmdate( 'Ymd' );
		$host       = wp_parse_url( $url, PHP_URL_HOST );
		$host       = is_string( $host ) ? $host : '';

		$payload_hash = 'UNSIGNED-PAYLOAD';
		$headers      = array(
			'Host'                 => $host,
			'x-amz-content-sha256' => $payload_hash,
			'x-amz-date'           => $now,
		);

		if ( '' !== $content_type ) {
			$headers['Content-Type'] = $content_type;
		}

		if ( '' !== $body ) {
			$headers['Content-Length'] = (string) strlen( $body );
		}

		ksort( $headers );
		$canonical_headers   = '';
		$signed_header_names = array();

		foreach ( $headers as $name => $value ) {
			$canonical_headers    .= strtolower( $name ) . ':' . trim( $value ) . "\n";
			$signed_header_names[] = strtolower( $name );
		}

		$signed_headers      = implode( ';', $signed_header_names );
		$canonical_path      = wp_parse_url( $url, PHP_URL_PATH );
		$canonical_query_raw = wp_parse_url( $url, PHP_URL_QUERY );
		$canonical_uri       = is_string( $canonical_path ) && '' !== $canonical_path ? $canonical_path : '/';
		$canonical_query     = is_string( $canonical_query_raw ) ? $canonical_query_raw : '';
		$canonical_request   = implode(
			"\n",
			array(
				$method,
				$canonical_uri,
				$canonical_query,
				$canonical_headers,
				$signed_headers,
				$payload_hash,
			)
		);

		$credential_scope = implode(
			'/',
			array(
				$date,
				$region,
				$service,
				'aws4_request',
			)
		);
		$string_to_sign   = implode(
			"\n",
			array(
				'AWS4-HMAC-SHA256',
				$now,
				$credential_scope,
				hash( 'sha256', $canonical_request ),
			)
		);

		$date_key    = hash_hmac(
			'sha256',
			$date,
			'AWS4' . $secret_key,
			true,
		);
		$region_key  = hash_hmac( 'sha256', $region, $date_key, true );
		$service_key = hash_hmac( 'sha256', $service, $region_key, true );
		$signing_key = hash_hmac(
			'sha256',
			'aws4_request',
			$service_key,
			true,
		);
		$signature   = hash_hmac( 'sha256', $string_to_sign, $signing_key );

		$headers['Authorization'] =
			'AWS4-HMAC-SHA256 ' .
			'Credential=' .
			$access_key .
			'/' .
			$credential_scope .
			', ' .
			'SignedHeaders=' .
			$signed_headers .
			', ' .
			'Signature=' .
			$signature;

		return $headers;
	}
}
